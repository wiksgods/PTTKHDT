<?php

namespace App\Services;

use App\Models\DonHang;
use App\Repositories\DonHangVeRepository;
use App\Repositories\KhachHangRepository;
use App\Repositories\SuatChieuRepository;
use App\Support\CgvFormat;
use Composer\CaBundle\CaBundle;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Tầng nghiệp vụ (BLL): Tích hợp cổng thanh toán VietQR qua payOS API v2.
 */
class PayosService
{
    public function __construct(
        private BookingService $bookingService,
        private DonHangVeRepository $orderRepo,
        private SuatChieuRepository $showtimeRepo,
        private KhachHangRepository $customerRepo,
    ) {}

    /**
     * @return array{configured: bool, reason: ?string}
     */
    public function configStatus(): array
    {
        $clientId = trim((string) config('services.payos.client_id', ''));
        $apiKey = trim((string) config('services.payos.api_key', ''));
        $checksumKey = trim((string) config('services.payos.checksum_key', ''));

        if ($clientId === '' || $apiKey === '' || $checksumKey === '') {
            return [
                'configured' => false,
                'reason' => 'Chưa cấu hình đủ PAYOS_CLIENT_ID, PAYOS_API_KEY và PAYOS_CHECKSUM_KEY trong .env.',
            ];
        }

        if (strlen($checksumKey) < 60) {
            return [
                'configured' => false,
                'reason' => 'PAYOS_CHECKSUM_KEY trong .env chưa đủ 64 ký tự (hãy bấm nút Sao chép Checksum Key trên my.payos.vn).',
            ];
        }

        return ['configured' => true, 'reason' => null];
    }

    public function buildCreateSignature(
        int $amount,
        string $cancelUrl,
        string $description,
        int $orderCode,
        string $returnUrl
    ): string {
        $checksumKey = trim((string) config('services.payos.checksum_key', ''));
        $dataString = "amount={$amount}&cancelUrl={$cancelUrl}&description={$description}&orderCode={$orderCode}&returnUrl={$returnUrl}";

        return hash_hmac('sha256', $dataString, $checksumKey);
    }

    private function resolveCaBundlePath(): ?string
    {
        $candidates = [
            trim((string) config('services.payos.ca_bundle', '')),
            trim((string) ini_get('curl.cainfo')),
            trim((string) ini_get('openssl.cafile')),
        ];

        if (class_exists(CaBundle::class)) {
            try {
                $candidates[] = (string) CaBundle::getSystemCaRootBundlePath();
                $candidates[] = (string) CaBundle::getBundledCaBundlePath();
            } catch (Throwable) {
            }
        }

        $candidates[] = 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt';
        $candidates[] = '/etc/ssl/certs/ca-certificates.crt';
        $candidates[] = '/etc/pki/tls/certs/ca-bundle.crt';

        foreach ($candidates as $path) {
            if ($path !== '' && is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    private function httpClient(?int $timeoutSeconds = null, int $retries = 2): PendingRequest
    {
        $connectTimeout = max(3, (int) config('services.payos.connect_timeout', 8));
        $timeout = max(5, $timeoutSeconds ?? (int) config('services.payos.timeout', 25));
        $caBundle = $this->resolveCaBundlePath();

        $client = $caBundle
            ? Http::withOptions(['verify' => $caBundle])
            : Http::withOptions([]);

        $request = $client
            ->connectTimeout($connectTimeout)
            ->timeout($timeout)
            ->acceptJson()
            ->withHeaders([
                'x-client-id' => trim((string) config('services.payos.client_id', '')),
                'x-api-key' => trim((string) config('services.payos.api_key', '')),
            ]);

        if ($retries > 0) {
            // Laravel Http::retry() nhận tổng số lần thử (1 lần đầu + $retries lần thử lại)
            $sleepMs = app()->runningUnitTests() ? 10 : 400;
            $request = $request->retry(1 + $retries, $sleepMs, function (Throwable $e): bool {
                if ($e instanceof ConnectionException) {
                    return true;
                }
                if ($e instanceof RequestException) {
                    return in_array($e->response->status(), [408, 429, 500, 502, 503, 504], true);
                }

                return false;
            }, throw: false);
        }

        return $request;
    }

    private function formatConnectionErrorMessage(Throwable $e, string $prefix): string
    {
        $raw = $e->getMessage();
        $lower = strtolower($raw);
        if (str_contains($lower, 'timed out') || str_contains($lower, 'curl error 28')) {
            return 'Máy chủ payOS đang phản hồi chậm quá thời gian chờ. Vui lòng bấm "Tạo lại mã QR" để thử lại.';
        }

        return $prefix.': '.$raw;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createPaymentLink(array $params): array
    {
        $cfg = $this->configStatus();
        if (! $cfg['configured']) {
            return [
                'ok' => false,
                'configured' => false,
                'message' => $cfg['reason'],
            ];
        }

        $amount = (int) ($params['amount'] ?? 0);
        if ($amount <= 0) {
            return [
                'ok' => false,
                'configured' => true,
                'message' => 'Số tiền thanh toán bằng 0 đ, không cần tạo mã VietQR.',
            ];
        }

        $hasExplicitOrderCode = isset($params['order_code']);
        $returnUrl = (string) ($params['return_url'] ?? (config('services.payos.return_url') ?: route('payos.return')));
        $cancelUrl = (string) ($params['cancel_url'] ?? (config('services.payos.cancel_url') ?: route('payos.cancel')));
        $timeout = isset($params['timeout']) ? (int) $params['timeout'] : null;
        $retries = isset($params['retries']) ? max(0, (int) $params['retries']) : 2;
        $baseUrl = rtrim((string) config('services.payos.base_url', 'https://api-merchant.payos.vn'), '/');

        try {
            $maxOrderAttempts = $hasExplicitOrderCode ? 1 : 2;
            $response = null;
            $json = null;

            for ($attempt = 0; $attempt < $maxOrderAttempts; $attempt++) {
                $orderCode = $hasExplicitOrderCode
                    ? (int) $params['order_code']
                    : (int) (now()->format('ymdHis').str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT));
                $rawDesc = strtoupper((string) ($params['description'] ?? ('CGV'.substr((string) $orderCode, -6))));
                $cleanDesc = trim((string) preg_replace('/[^A-Z0-9 ]/', '', $rawDesc));
                // Giới hạn tối đa 9 ký tự cho mọi loại tài khoản ngân hàng liên kết payOS
                $description = substr($cleanDesc !== '' ? $cleanDesc : ('CGV'.substr((string) $orderCode, -6)), 0, 9);

                $signature = $this->buildCreateSignature($amount, $cancelUrl, $description, $orderCode, $returnUrl);

                $payload = [
                    'orderCode' => $orderCode,
                    'amount' => $amount,
                    'description' => $description,
                    'cancelUrl' => $cancelUrl,
                    'returnUrl' => $returnUrl,
                    'expiredAt' => now()->addMinutes(10)->timestamp,
                    'signature' => $signature,
                ];

                if (! empty($params['items']) && is_array($params['items'])) {
                    $payload['items'] = $params['items'];
                }

                $response = $this->httpClient($timeout, $retries)
                    ->post("{$baseUrl}/v2/payment-requests", $payload);
                $json = $response->json();

                // Nếu trùng mã orderCode ngẫu nhiên (code 231), tự sinh orderCode mới và gọi lại 1 lần
                if (! $hasExplicitOrderCode && is_array($json) && (string) ($json['code'] ?? '') === '231' && $attempt + 1 < $maxOrderAttempts) {
                    continue;
                }

                break;
            }

            if (! $response || $response->failed() || ! is_array($json) || ($json['code'] ?? '') !== '00' || empty($json['data'])) {
                $desc = is_array($json) ? ($json['desc'] ?? 'Lỗi tạo link payOS') : 'HTTP '.($response?->status() ?? 0);
                Log::warning('payOS createPaymentLink rejected', [
                    'status' => $response?->status(),
                    'code' => is_array($json) ? ($json['code'] ?? null) : null,
                    'desc' => $desc,
                ]);

                return [
                    'ok' => false,
                    'configured' => true,
                    'message' => "payOS từ chối tạo QR ({$desc}).",
                ];
            }

            $data = $json['data'];
            $bin = (string) ($data['bin'] ?? '');
            $qrCode = (string) ($data['qrCode'] ?? '');

            $data['bankName'] = self::bankNameFromBin($bin);
            $data['qrSvg'] = $qrCode !== '' ? CgvFormat::qrSvg($qrCode, 156, 1) : null;

            return [
                'ok' => true,
                'configured' => true,
                'data' => $data,
            ];
        } catch (Throwable $e) {
            Log::warning('payOS createPaymentLink exception', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'configured' => true,
                'message' => $this->formatConnectionErrorMessage($e, 'Không kết nối được tới payOS'),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getPaymentStatus(int|string $orderCode, ?int $timeoutSeconds = null): array
    {
        $cfg = $this->configStatus();
        if (! $cfg['configured']) {
            return ['ok' => false, 'configured' => false, 'message' => $cfg['reason']];
        }

        try {
            $baseUrl = rtrim((string) config('services.payos.base_url', 'https://api-merchant.payos.vn'), '/');
            $response = $this->httpClient($timeoutSeconds ?? 12, 1)
                ->get("{$baseUrl}/v2/payment-requests/{$orderCode}");

            $json = $response->json();
            if ($response->failed() || ! is_array($json) || ($json['code'] ?? '') !== '00' || empty($json['data'])) {
                $desc = is_array($json) ? ($json['desc'] ?? 'Không kiểm tra được trạng thái payOS') : 'HTTP '.$response->status();
                Log::warning('payOS getPaymentStatus failed', [
                    'orderCode' => $orderCode,
                    'status' => $response->status(),
                    'desc' => $desc,
                ]);

                return [
                    'ok' => false,
                    'configured' => true,
                    'message' => $desc,
                ];
            }

            return [
                'ok' => true,
                'configured' => true,
                'data' => $json['data'],
            ];
        } catch (Throwable $e) {
            Log::warning('payOS getPaymentStatus exception', [
                'orderCode' => $orderCode,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'configured' => true,
                'message' => $this->formatConnectionErrorMessage($e, 'Không thể truy vấn payOS'),
            ];
        }
    }

    /**
     * Xác thực chữ ký Webhook payOS theo chuẩn ksort + HMAC_SHA256.
     *
     * @param  array<string, mixed>  $webhookBody
     */
    public function verifyWebhookSignature(array $webhookBody): bool
    {
        $checksumKey = trim((string) config('services.payos.checksum_key', ''));
        if ($checksumKey === '' || empty($webhookBody['data']) || ! is_array($webhookBody['data']) || empty($webhookBody['signature'])) {
            return false;
        }

        $data = $webhookBody['data'];
        ksort($data);

        $parts = [];
        foreach ($data as $key => $value) {
            if ($value === null || $value === 'null' || $value === 'undefined') {
                $strVal = '';
            } elseif (is_array($value)) {
                $sorted = array_map(fn ($item) => is_array($item) ? self::sortRecursive($item) : $item, $value);
                $strVal = json_encode($sorted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
            } elseif (is_bool($value)) {
                $strVal = $value ? 'true' : 'false';
            } else {
                $strVal = (string) $value;
            }
            $parts[] = $key.'='.$strVal;
        }

        $expected = hash_hmac('sha256', implode('&', $parts), $checksumKey);

        return hash_equals($expected, (string) $webhookBody['signature']);
    }

    /**
     * Nhận diện payload kiểm thử xác minh Webhook URL từ trang quản trị my.payos.vn
     * (payOS gửi mẫu orderCode=123 / description=VQRIO123 và yêu cầu HTTP 200).
     *
     * @param  array<string, mixed>  $webhookBody
     */
    public function isVerificationWebhook(array $webhookBody): bool
    {
        $data = is_array($webhookBody['data'] ?? null) ? $webhookBody['data'] : [];
        $orderCode = (int) ($data['orderCode'] ?? 0);
        $description = trim((string) ($data['description'] ?? ''));
        $paymentLinkId = trim((string) ($data['paymentLinkId'] ?? ''));

        return $orderCode === 123
            || in_array($description, ['VQRIO123', 'Ma giao dich thu nghiem'], true)
            || $paymentLinkId === '124c33293c43417ab7879e14c8d9eb18';
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function rememberPendingContext(int|string $orderCode, array $context): void
    {
        $context['orderCode'] = (int) $orderCode;
        $context['expiresAt'] = $context['expiresAt'] ?? now()->addMinutes(10)->timestamp;
        Cache::put("payos_pending:{$orderCode}", $context, now()->addHours(3));
        session(['payos_pending_order' => $context]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPendingContext(int|string $orderCode): ?array
    {
        $cached = Cache::get("payos_pending:{$orderCode}");
        if (is_array($cached)) {
            return $cached;
        }

        $sess = session('payos_pending_order');
        if (is_array($sess) && (string) ($sess['orderCode'] ?? '') === (string) $orderCode) {
            return $sess;
        }

        return null;
    }

    /**
     * Tạo hoặc tái sử dụng mã VietQR payOS cho bản nháp đặt vé trực tuyến hiện tại.
     *
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function getOrCreateForBookingDraft(string $showtimeId, array $draft, array $summary, ?string $customerId = null, bool $forceNew = false, array $options = []): array
    {
        $amount = (int) ($summary['totalPayable'] ?? 0);
        if ($amount <= 0) {
            session()->forget('payos_pending_order');

            return [
                'ok' => false,
                'configured' => true,
                'zero_amount' => true,
                'message' => 'Đơn hàng 0 đ không cần thanh toán qua VietQR.',
            ];
        }

        $seats = array_values($summary['seats'] ?? []);
        sort($seats);
        $combos = $draft['comboQuantities'] ?? [];
        ksort($combos);
        $voucher = strtoupper(trim((string) ($draft['voucherCode'] ?? '')));
        $redeem = ! empty($draft['redeemPoints']);
        $holdOrderId = (string) ($draft['holdOrderId'] ?? session('active_hold_order_id') ?? '');

        $fingerprint = md5(json_encode([
            'showtime' => $showtimeId,
            'holdOrderId' => $holdOrderId,
            'seats' => $seats,
            'combos' => $combos,
            'voucher' => $voucher,
            'redeem' => $redeem,
            'amount' => $amount,
        ]));

        $existing = session('payos_pending_order');
        $notExpired = empty($existing['expiresAt']) || time() < ((int) $existing['expiresAt'] - 60);
        if (
            ! $forceNew
            && $notExpired
            && is_array($existing)
            && ($existing['flow'] ?? '') === 'booking'
            && ($existing['fingerprint'] ?? '') === $fingerprint
            && ! empty($existing['payos']['qrCode'])
        ) {
            $cachedPayos = $existing['payos'];
            $cachedPayos['qrSvg'] = CgvFormat::qrSvg((string) $cachedPayos['qrCode'], 156, 1);

            return [
                'ok' => true,
                'configured' => true,
                'data' => $cachedPayos,
            ];
        }

        $items = [
            [
                'name' => 'Ve '.$showtimeId.' ('.implode(',', $seats).')',
                'quantity' => max(1, count($seats)),
                'price' => (int) ($summary['ticketSubtotal'] ?? $amount),
            ],
        ];

        $createParams = [
            'amount' => $amount,
            'items' => $items,
        ];
        if (isset($options['timeout'])) {
            $createParams['timeout'] = (int) $options['timeout'];
        }
        if (isset($options['retries'])) {
            $createParams['retries'] = (int) $options['retries'];
        }

        $res = $this->createPaymentLink($createParams);

        if (! empty($res['ok']) && ! empty($res['data'])) {
            $orderCode = $res['data']['orderCode'];
            $this->rememberPendingContext($orderCode, [
                'flow' => 'booking',
                'fingerprint' => $fingerprint,
                'ma_suat' => $showtimeId,
                'ma_kh' => $customerId ?? 'KH01',
                'seats' => $seats,
                'combo_quantities' => $combos,
                'voucher_code' => $voucher,
                'redeem_points' => $redeem,
                'payment_method' => $draft['paymentMethod'] ?? 'VietQR / Ngân hàng (payOS)',
                'hold_order_id' => $holdOrderId !== '' ? $holdOrderId : null,
                'is_pos' => false,
                'amount' => $amount,
                'payos' => collect($res['data'])->except('qrSvg')->all(),
            ]);
        }

        return $res;
    }

    /**
     * Xuất vé / lưu hóa đơn F&B idempotent sau khi payOS xác nhận PAID (webhook, polling hoặc returnUrl).
     */
    public function finalizePaidOrder(int|string $orderCode): ?DonHang
    {
        $reference = 'PAYOS-'.$orderCode;
        $existing = $this->orderRepo->findOrderByPaymentReference($reference);
        if ($existing) {
            return $existing;
        }

        $lock = Cache::lock("payos_finalize:{$orderCode}", 10);

        return $lock->block(5, function () use ($orderCode, $reference) {
            $recheck = $this->orderRepo->findOrderByPaymentReference($reference);
            if ($recheck) {
                return $recheck;
            }

            $context = $this->getPendingContext($orderCode);
            if (! $context) {
                throw new RuntimeException("Không tìm thấy thông tin đơn chờ cho mã payOS #{$orderCode}.");
            }

            $flow = $context['flow'] ?? 'booking';
            if ($flow === 'concessions') {
                $don = $this->bookingService->createConcessionOrder(
                    $context['combo_quantities'] ?? [],
                    $context['payment_method'] ?? 'QR / Ví điện tử (payOS)',
                    $context['ma_nv'] ?? 'NV01',
                    $reference
                );
            } else {
                $don = $this->bookingService->completeOrder([
                    'ma_suat' => $context['ma_suat'],
                    'ma_kh' => $context['ma_kh'] ?? null,
                    'ma_nv' => $context['ma_nv'] ?? null,
                    'member_phone' => $context['member_phone'] ?? null,
                    'seats' => $context['seats'] ?? [],
                    'combo_quantities' => $context['combo_quantities'] ?? [],
                    'voucher_code' => $context['voucher_code'] ?? '',
                    'redeem_points' => (bool) ($context['redeem_points'] ?? false),
                    'payment_method' => $context['payment_method'] ?? 'VietQR / Ngân hàng (payOS)',
                    'hold_order_id' => $context['hold_order_id'] ?? null,
                    'is_pos' => (bool) ($context['is_pos'] ?? false),
                    'payment_reference' => $reference,
                ]);
            }

            Cache::put("payos_done:{$orderCode}", $don->ma_don, now()->addHours(3));
            if ($flow === 'booking') {
                session()->forget(['booking_draft', 'active_hold_order_id']);
            }
            if ((string) session('payos_pending_order.orderCode') === (string) $orderCode) {
                session()->forget('payos_pending_order');
            }

            return $don;
        });
    }

    public static function bankNameFromBin(string $bin): string
    {
        return match (trim($bin)) {
            '970422' => 'MB Bank',
            '970436' => 'Vietcombank',
            '970415' => 'VietinBank',
            '970418' => 'BIDV',
            '970407' => 'Techcombank',
            '970416' => 'ACB',
            '970432' => 'VPBank',
            '970423' => 'TPBank',
            '970405' => 'Agribank',
            '970441' => 'VIB',
            '970403' => 'Sacombank',
            '970437' => 'HDBank',
            '970448' => 'OCB',
            '970426' => 'MSB',
            '970454' => 'BVBank',
            '970443' => 'SHB',
            '970431' => 'Eximbank',
            '970428' => 'Nam A Bank',
            '970449' => 'LPBank',
            default => $bin !== '' ? "Ngân hàng (BIN {$bin})" : 'Ngân hàng liên kết payOS',
        };
    }

    /**
     * @param  array<string, mixed>  $arr
     * @return array<string, mixed>
     */
    private static function sortRecursive(array $arr): array
    {
        ksort($arr);
        foreach ($arr as $k => $v) {
            if (is_array($v)) {
                $arr[$k] = self::sortRecursive($v);
            }
        }

        return $arr;
    }
}
