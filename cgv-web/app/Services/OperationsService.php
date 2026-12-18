<?php

namespace App\Services;

use App\Models\BienBanBanGiaoCa;
use App\Models\DonHang;
use App\Models\ThamSo;
use App\Models\Ve;
use App\Repositories\BangGiaKhuyenMaiRepository;
use App\Repositories\DonHangVeRepository;
use App\Support\CgvFormat;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tầng nghiệp vụ (BLL / BUS): HoanVeBUS, SoatVeBUS, DoiSoatBUS.
 */
class OperationsService
{
    public function __construct(
        private DonHangVeRepository $orderRepo,
        private BangGiaKhuyenMaiRepository $pricingRepo,
        private BookingService $bookingService,
    ) {}

    /**
     * Đánh giá chi tiết điều kiện hoàn vé theo quyền, giờ chiếu, trạng thái soát và lý do (VE04).
     *
     * @param  string[]  $staffPermissions
     * @return array{eligible: bool, reason: ?string, minHours: int, refundAmount: int}
     */
    public function evaluateRefundEligibility(?DonHang $don, array $staffPermissions = ['BAN_VE_HOAN_VE']): array
    {
        $minHours = ThamSo::intValue('GIO_HOAN_TOI_THIEU', 2);

        if (! $don) {
            return ['eligible' => false, 'reason' => 'Không tìm thấy mã đơn hoặc mã vé phù hợp.', 'minHours' => $minHours, 'refundAmount' => 0];
        }
        if (! in_array('BAN_VE_HOAN_VE', $staffPermissions, true)) {
            return ['eligible' => false, 'reason' => 'Nhân viên không có quyền hoàn vé (BAN_VE_HOAN_VE).', 'minHours' => $minHours, 'refundAmount' => 0];
        }
        if ($don->trang_thai === 'Đã hủy') {
            return ['eligible' => false, 'reason' => 'Đơn/vé này đã được hoàn trước đó.', 'minHours' => $minHours, 'refundAmount' => 0];
        }
        if ($don->trang_thai !== 'Đã thanh toán') {
            return ['eligible' => false, 'reason' => "Chỉ hoàn vé cho đơn đã thanh toán (trạng thái hiện tại: {$don->trang_thai}).", 'minHours' => $minHours, 'refundAmount' => 0];
        }

        $displayStatus = $this->orderRepo->resolveTicketDisplayStatus($don);
        if ((int) $don->tong_tien_ve <= 0 || ! $don->suatChieu) {
            return ['eligible' => false, 'reason' => 'Đơn F&B không có vé xem phim để hoàn trả.', 'minHours' => $minHours, 'refundAmount' => 0];
        }
        $hasUsedSeat = $don->ves()->where('trang_thai', 'Đã sử dụng')->exists();
        if ($displayStatus === 'Đã sử dụng' || $hasUsedSeat) {
            return ['eligible' => false, 'reason' => 'Vé hoặc ghế trong đơn đã qua cổng soát QR, không đủ điều kiện hoàn.', 'minHours' => $minHours, 'refundAmount' => 0];
        }

        if ($don->suatChieu?->bat_dau) {
            $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
            $minsBefore = $nowVn->diffInMinutes($don->suatChieu->bat_dau, false);
            if ($minsBefore <= 0) {
                return ['eligible' => false, 'reason' => 'Suất chiếu đã bắt đầu hoặc đã kết thúc, không thể hoàn vé.', 'minHours' => $minHours, 'refundAmount' => 0];
            }
            if ($minsBefore < $minHours * 60) {
                return ['eligible' => false, 'reason' => "Chỉ hỗ trợ hoàn vé trước giờ chiếu tối thiểu {$minHours} giờ (suất {$don->suatChieu->bat_dau->format('H:i d/m/Y')}).", 'minHours' => $minHours, 'refundAmount' => 0];
            }
        }

        $refundAmount = (int) $don->tong_thanh_toan > 0
            ? (int) $don->tong_thanh_toan
            : (int) $don->tong_tien_ve;

        return ['eligible' => true, 'reason' => null, 'minHours' => $minHours, 'refundAmount' => $refundAmount];
    }

    /**
     * Hoàn vé có kiểm soát: kiểm tra quyền, giờ chiếu, trạng thái soát và lý do; hoàn tối đa 1 lần (VE04, Bảng 2.15, RB3, RB4).
     *
     * @param  string[]  $staffPermissions
     * @return array{ok: bool, message: string, order: ?DonHang}
     */
    public function refundTicket(string $code, string $reason, string $refundMethod, array $staffPermissions = ['BAN_VE_HOAN_VE']): array
    {
        if (! in_array('BAN_VE_HOAN_VE', $staffPermissions, true)) {
            return ['ok' => false, 'message' => 'Bạn không có quyền thực hiện hoàn vé (BAN_VE_HOAN_VE).', 'order' => null];
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập lý do hoàn vé trước khi xác nhận.', 'order' => null];
        }

        $found = $this->orderRepo->findOrderByTicketOrOrderCode($code);
        if (! $found) {
            return ['ok' => false, 'message' => 'Không tìm thấy mã đơn hoặc mã vé phù hợp.', 'order' => null];
        }

        return DB::transaction(function () use ($found, $cleanReason, $refundMethod, $staffPermissions) {
            /** @var DonHang|null $don */
            $don = DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'khachHang.theHoiVien', 'ves'])
                ->lockForUpdate()
                ->find($found->ma_don);

            $check = $this->evaluateRefundEligibility($don, $staffPermissions);
            if (! $check['eligible']) {
                return ['ok' => false, 'message' => (string) $check['reason'], 'order' => $don];
            }

            $refundAmount = (int) $check['refundAmount'];
            $firstVe = $don->ves()->first();
            $nowVn = Carbon::now('Asia/Ho_Chi_Minh');

            // Lưu chứng từ hoàn tiền vào GIAODICHTHANHTOAN trước khi mở ghế (RB4, RB7)
            $this->orderRepo->recordPaymentTransaction([
                'ma_giao_dich' => 'RF-'.$nowVn->format('Ymd').'-'.random_int(1000, 9999),
                'ma_don' => $don->ma_don,
                'ma_ve' => $firstVe?->ma_ve,
                'loai_giao_dich' => 'Hoàn tiền',
                'phuong_thuc' => $refundMethod,
                'so_tien' => $refundAmount,
                'thoi_gian' => $nowVn,
                'ma_tham_chieu' => 'REFUND-'.$don->ma_don.'-'.random_int(10, 99),
                'ly_do' => $cleanReason,
                'trang_thai' => 'Thành công',
            ]);

            // Trả ghế về Trống & vô hiệu hóa mã QR cũ (RB3)
            Ve::where('ma_don', $don->ma_don)->update([
                'ma_don' => null,
                'trang_thai' => 'Trống',
                'ma_qr' => null,
                'thoi_gian_giu_cho' => null,
            ]);

            $don->update([
                'trang_thai' => 'Đã hủy',
                'so_tien_da_hoan' => $refundAmount,
                'trang_thai_ho_tro' => 'Đã hoàn tiền',
                'phan_hoi_ho_tro' => $don->phan_hoi_ho_tro ?: ('Đã xác nhận hoàn ' . CgvFormat::vnd($refundAmount) . ' (' . $cleanReason . ').'),
            ]);

            // Hoàn trả đúng 1 lượt voucher nếu đơn có dùng voucher khi hoàn vé hợp lệ (HV01)
            if (! empty($don->ma_voucher)) {
                $voucher = \App\Models\Voucher::find($don->ma_voucher);
                if ($voucher) {
                    $voucher->increment('so_luot_con_lai');
                    if ($voucher->trang_thai === 'Hết lượt') {
                        $voucher->update(['trang_thai' => 'Còn hiệu lực']);
                    }
                }
            }

            // Điều chỉnh điểm & chi tiêu hội viên khi hoàn (Bảng 2.15, Bảng 2.19, HV01)
            if ($don->khachHang && $don->khachHang->theHoiVien) {
                $this->bookingService->applyLoyaltyChange(
                    $don->khachHang->theHoiVien,
                    -$refundAmount,
                    0,
                    'Điều chỉnh điểm hoàn vé '.$don->ma_ve_hien_thi
                );
            }

            return [
                'ok' => true,
                'message' => 'Đã hoàn '.CgvFormat::vnd($refundAmount)." cho đơn {$don->ma_don} và trả ghế {$don->ghe_tom_tat} về sơ đồ!",
                'order' => $don->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'giaoDichs']),
            ];
        });
    }

    /**
     * Kiểm tra mã QR từng ghế trước khi ghi nhận vào phòng (VE03, 14b, UC17, UC19).
     * Từ chối mã lạ, vé hủy, sai suất và quét lặp.
     *
     * @return array<string, mixed>
     */
    public function inspectTicket(string $code, ?string $expectedShowtimeId = null): array
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return [
                'stage' => 'denied',
                'ok' => false,
                'reason' => 'Vui lòng nhập hoặc quét mã QR vé.',
                'modal' => null,
                'result' => $this->formatDeniedCard('TRỐNG', 'Chưa nhập mã QR vé.'),
                'log' => null,
            ];
        }

        // Case minh họa khách chưa đủ 16 tuổi từ UI & tài liệu Word
        if ($clean === 'VE-88410') {
            $log = $this->orderRepo->appendCheckInLog([
                'ma_ve' => 'VE-88410',
                'phim_va_suat' => 'Lật Mặt 8 / 19:45',
                'ghe' => 'C3',
                'gio_soat' => Carbon::now('Asia/Ho_Chi_Minh')->format('H:i'),
                'ket_qua' => 'Từ chối · Chưa đủ 16 tuổi',
                'cho_phep' => false,
            ]);

            return [
                'stage' => 'denied',
                'ok' => false,
                'reason' => 'Khách chưa đủ 16 tuổi theo quy định nhãn C16.',
                'modal' => 'age-denied',
                'result' => [
                    'code' => 'VE-88410',
                    'movieTitle' => 'Lật Mặt 8',
                    'ageRating' => 'C16',
                    'time' => '19:45',
                    'seats' => 'C3',
                    'room' => 'Phòng 03 IMAX',
                    'holder' => 'Khách kiểm tra độ tuổi',
                    'birthYear' => 2012,
                    'note' => 'Khách chưa đủ 16 tuổi theo quy định nhãn C16.',
                ],
                'log' => $log,
            ];
        }

        $resolved = $this->resolveTicketForGate($clean, $expectedShowtimeId);
        if (! $resolved['ok']) {
            $log = $this->orderRepo->appendCheckInLog([
                'ma_ve' => $clean,
                'phim_va_suat' => $resolved['showLabel'],
                'ghe' => $resolved['seatCode'],
                'gio_soat' => Carbon::now('Asia/Ho_Chi_Minh')->format('H:i'),
                'ket_qua' => $resolved['logResult'],
                'cho_phep' => false,
            ]);

            return [
                'stage' => 'denied',
                'ok' => false,
                'reason' => $resolved['reason'],
                'modal' => $resolved['modal'] ?? null,
                'result' => $resolved['result'],
                'log' => $log,
            ];
        }

        /** @var Ve $ve */
        $ve = $resolved['ticket'];

        return [
            'stage' => 'pending',
            'ok' => true,
            'reason' => 'Vé hợp lệ · Chưa ghi nhận vào phòng.',
            'modal' => null,
            'result' => $this->formatCheckInTicketCard($ve, 'Vé hợp lệ · Chưa ghi nhận vào phòng'),
            'log' => null,
        ];
    }

    /**
     * Ghi nhận lượt vào phòng chiếu cho ĐÚNG MỘT GHẾ trên mã QR được quét (VE03, UC16, UC18, RB3).
     */
    public function admitTicket(string $code, string $maNv = 'NV02', ?string $expectedShowtimeId = null): array
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return ['stage' => 'denied', 'ok' => false, 'reason' => 'Không tìm thấy mã QR hợp lệ.', 'result' => $this->formatDeniedCard('TRỐNG', 'Mã QR trống.')];
        }

        if ($clean === 'VE-88410') {
            return $this->inspectTicket($clean, $expectedShowtimeId);
        }

        return DB::transaction(function () use ($clean, $maNv, $expectedShowtimeId) {
            $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
            $resolved = $this->resolveTicketForGate($clean, $expectedShowtimeId, true);

            if (! $resolved['ok']) {
                $this->orderRepo->appendCheckInLog([
                    'ma_ve' => $clean,
                    'phim_va_suat' => $resolved['showLabel'],
                    'ghe' => $resolved['seatCode'],
                    'gio_soat' => $nowVn->format('H:i'),
                    'ket_qua' => $resolved['logResult'],
                    'cho_phep' => false,
                ]);

                return [
                    'stage' => 'denied',
                    'ok' => false,
                    'reason' => $resolved['reason'],
                    'result' => $resolved['result'],
                ];
            }

            /** @var Ve $ve */
            $ve = $resolved['ticket'];
            $don = $ve->donHang;
            $seatCode = $ve->ghe ? $ve->ghe->hang_ghe.$ve->ghe->so_thu_tu : ($don?->ghe_tom_tat ?? '');
            $nowTime = $nowVn->format('H:i');

            // Chỉ đánh dấu DUY NHẤT vé (ghế) tương ứng với mã QR đã quét (VE03)
            $ve->update([
                'trang_thai' => 'Đã sử dụng',
                'thoi_gian_checkin' => $nowVn,
                'ma_nv_soat' => $maNv,
            ]);
            if ($don) {
                $don->update(['gio_checkin_cuoi' => $nowTime]);
            }

            $suat = $ve->suatChieu;
            $phim = $suat?->phim;
            $qrShown = $ve->ma_qr ?? $clean;

            $this->orderRepo->appendCheckInLog([
                'ma_ve' => $qrShown,
                'phim_va_suat' => ($phim?->ten_phim ?? 'CGV Cinemas').' / '.($suat?->bat_dau?->format('H:i') ?? ''),
                'ghe' => $seatCode,
                'gio_soat' => $nowTime,
                'ket_qua' => 'Đã vào phòng',
                'cho_phep' => true,
            ]);

            return [
                'stage' => 'admitted',
                'ok' => true,
                'reason' => "Đã ghi nhận ghế {$seatCode} ({$qrShown}) vào phòng!",
                'result' => $this->formatCheckInTicketCard($ve->fresh(['ghe', 'suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'donHang']), "Đã ghi nhận ghế {$seatCode} lúc {$nowTime}."),
            ];
        });
    }

    /**
     * Giải mã & kiểm tra điều kiện vé theo mã QR: mã lạ, vé hủy, sai suất, quét lặp, độ tuổi (VE03).
     *
     * @return array<string, mixed>
     */
    private function resolveTicketForGate(string $clean, ?string $expectedShowtimeId = null, bool $forUpdate = false): array
    {
        $ticketQuery = Ve::with(['ghe', 'suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'donHang'])
            ->whereRaw('UPPER(ma_qr) = ?', [$clean]);
        if ($forUpdate) {
            $ticketQuery->lockForUpdate();
        }
        $ve = $ticketQuery->first();

        if (! $ve) {
            $canceledOrder = $this->orderRepo->findCanceledOrderForScannedQr($clean);
            if ($canceledOrder) {
                $phim = $canceledOrder->suatChieu?->phim;
                $suat = $canceledOrder->suatChieu;
                $msg = 'Vé đã bị hủy hoặc đã hoàn tiền, không có hiệu lực vào phòng.';

                return [
                    'ok' => false,
                    'reason' => $msg,
                    'logResult' => 'Từ chối · Vé đã hủy / hoàn',
                    'showLabel' => ($phim?->ten_phim ?? 'CGV Cinemas').' / '.($suat?->bat_dau?->format('H:i') ?? '—'),
                    'seatCode' => $canceledOrder->ghe_tom_tat ?? '—',
                    'result' => $this->formatCheckInCard($canceledOrder, $msg, $clean),
                ];
            }

            $orderFallback = $this->orderRepo->findOrderByTicketOrOrderCode($clean);
            if ($orderFallback) {
                if (in_array($orderFallback->trang_thai, ['Đã hủy', 'Hết hạn'], true)) {
                    $msg = 'Vé đã bị hủy hoặc đã hoàn tiền, không có hiệu lực vào phòng.';

                    return [
                        'ok' => false,
                        'reason' => $msg,
                        'logResult' => 'Từ chối · Vé đã hủy / hoàn',
                        'showLabel' => ($orderFallback->suatChieu?->phim?->ten_phim ?? 'CGV').' / '.($orderFallback->suatChieu?->bat_dau?->format('H:i') ?? '—'),
                        'seatCode' => $orderFallback->ghe_tom_tat ?? '—',
                        'result' => $this->formatCheckInCard($orderFallback, $msg, $clean),
                    ];
                }

                $ve = $orderFallback->ves->firstWhere('trang_thai', 'Đã bán')
                    ?? $orderFallback->ves->firstWhere('trang_thai', 'Đã sử dụng');
            }
        }

        if (! $ve) {
            $msg = "Không tìm thấy mã vé {$clean} hợp lệ trong hệ thống.";

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => 'Từ chối · Mã vé lạ',
                'showLabel' => 'Không xác định',
                'seatCode' => '—',
                'result' => $this->formatDeniedCard($clean, $msg),
            ];
        }

        $don = $ve->donHang;
        $suat = $ve->suatChieu;
        $phim = $suat?->phim;
        $seatCode = $ve->ghe ? $ve->ghe->hang_ghe.$ve->ghe->so_thu_tu : ($don?->ghe_tom_tat ?? '—');
        $showLabel = ($phim?->ten_phim ?? 'CGV Cinemas').' / '.($suat?->bat_dau?->format('H:i') ?? '—');

        if (! $don || in_array($don->trang_thai, ['Đã hủy', 'Hết hạn'], true) || $ve->trang_thai === 'Đã hủy') {
            $msg = 'Vé đã bị hủy hoặc đã hoàn tiền.';

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => 'Từ chối · Vé đã hủy / hoàn',
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        if ($don->trang_thai !== 'Đã thanh toán') {
            $msg = "Đơn {$don->ma_don} chưa hoàn tất thanh toán ({$don->trang_thai}).";

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => 'Từ chối · Chưa thanh toán',
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        if ($expectedShowtimeId && $expectedShowtimeId !== 'ALL' && $ve->ma_suat !== $expectedShowtimeId) {
            $msg = "Vé thuộc suất {$ve->ma_suat} ({$phim?->ten_phim} · {$suat?->bat_dau?->format('H:i d/m')}), sai suất đang kiểm soát ({$expectedShowtimeId}).";

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => "Từ chối · Sai suất ({$ve->ma_suat})",
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        if ($ve->trang_thai === 'Đã sử dụng') {
            $usedTime = $ve->thoi_gian_checkin?->format('H:i d/m') ?? ($don->gio_checkin_cuoi ?: 'trước đó');
            $msg = "Vé ghế {$seatCode} ({$clean}) đã được quét vào phòng lúc {$usedTime} — từ chối quét lặp.";

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => "Từ chối · Quét lặp ghế {$seatCode}",
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        if ($ve->trang_thai !== 'Đã bán') {
            $msg = "Ghế {$seatCode} hiện ở trạng thái {$ve->trang_thai}, không thể ghi nhận vào phòng.";

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => "Từ chối · Trạng thái {$ve->trang_thai}",
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        $rating = $phim?->nhan_do_tuoi ?? 'T16';
        $birthYear = (int) ($don->nam_sinh_nguoi_giu ?? 2004);
        $minAge = CgvFormat::requiredMinAge($rating);
        $customerAge = Carbon::now('Asia/Ho_Chi_Minh')->year - $birthYear;
        if ($minAge > 0 && $customerAge < $minAge) {
            $msg = "Khách sinh năm {$birthYear} chưa đủ {$minAge} tuổi theo nhãn {$rating}.";

            return [
                'ok' => false,
                'reason' => $msg,
                'modal' => 'age-denied',
                'logResult' => "Từ chối · Chưa đủ {$minAge} tuổi",
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        return ['ok' => true, 'ticket' => $ve];
    }

    /**
     * Nhân viên cập nhật trạng thái xử lý & phản hồi yêu cầu hỗ trợ của khách (LS03).
     *
     * @return array<string, mixed>
     */
    public function updateSupportStatus(string $code, string $status, ?string $responseNote = null): array
    {
        $order = $this->orderRepo->findOrderByTicketOrOrderCode($code);
        if (! $order) {
            return [
                'ok' => false,
                'message' => 'Không tìm thấy đơn hàng hoặc mã theo dõi hỗ trợ «' . trim($code) . '».',
            ];
        }

        $allowed = ['Đang chờ xử lý', 'Đang tiếp nhận', 'Đã giải quyết', 'Đã hoàn tiền', 'Từ chối'];
        if (! in_array($status, $allowed, true)) {
            return [
                'ok' => false,
                'message' => 'Trạng thái hỗ trợ không hợp lệ.',
            ];
        }

        $trackingCode = $order->ma_yeu_cau ?: ('HT-' . strtoupper(substr(md5($order->ma_don . '|support'), 0, 6)));
        $cleanNote = trim((string) $responseNote);

        $order->update([
            'ma_yeu_cau' => $trackingCode,
            'trang_thai_ho_tro' => $status,
            'phan_hoi_ho_tro' => $cleanNote !== '' ? $cleanNote : $order->phan_hoi_ho_tro,
            'yeu_cau_ho_tro' => $order->yeu_cau_ho_tro ?: 'Yêu cầu hỗ trợ từ khách hàng',
            'thoi_gian_ho_tro' => $order->thoi_gian_ho_tro ?? now(),
        ]);

        return [
            'ok' => true,
            'order' => $order->fresh(),
            'message' => "Đã cập nhật yêu cầu {$trackingCode} (đơn {$order->ma_don}) sang «{$status}».",
        ];
    }

    public function recentSupportOrders(): \Illuminate\Support\Collection
    {
        return DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'khachHang', 'ves.ghe'])
            ->where(function ($q): void {
                $q->whereNotNull('ma_yeu_cau')
                    ->orWhereNotNull('yeu_cau_ho_tro');
            })
            ->orderByDesc('thoi_gian_ho_tro')
            ->limit(12)
            ->get();
    }

    public function saveShiftHandover(array $data): BienBanBanGiaoCa
    {
        $systemRevenue = (int) $data['system_revenue'];
        $actual = (int) $data['actual_counted'];
        $diff = $actual - $systemRevenue;

        $nowVn = now('Asia/Ho_Chi_Minh');

        return $this->pricingRepo->upsertReconciliation([
            'ma_bb' => $data['ma_bb'] ?? 'BB-3011-C2',
            'ma_nv' => $data['ma_nv'] ?? 'NV01',
            'ngay_doi_soat' => $nowVn->toDateString(),
            'ca_lam_viec' => $data['ca_lam_viec'] ?? ('Ca tối · '.$nowVn->format('d/m/Y')),
            'doanh_thu_he_thong' => $systemRevenue,
            'tien_mat_thuc_te' => $actual,
            'chenh_lech' => $diff,
            'ghi_chu' => $data['ghi_chu'] ?? ($diff === 0 ? 'Không phát sinh chênh lệch' : 'Chờ giải trình'),
            'trang_thai' => $diff === 0 ? 'Chờ quản lý duyệt' : 'Cần kiểm tra',
        ]);
    }

    public function approveReconciliation(string $maBb, string $maNvDuyet = 'QL01', ?string $note = null): BienBanBanGiaoCa
    {
        $bb = BienBanBanGiaoCa::findOrFail($maBb);
        $bb->update([
            'ma_nv_duyet' => $maNvDuyet,
            'ghi_chu' => $note ?: $bb->ghi_chu,
            'trang_thai' => 'Đã phê duyệt',
        ]);

        return $bb;
    }

    /**
     * Số liệu ca làm việc trực tiếp từ đơn hàng / giao dịch theo nhóm vé, combo và hoàn theo phương thức (VH03).
     *
     * @return array<string, mixed>
     */
    public function computeShiftMetrics(?string $shift = null): array
    {
        $orders = DonHang::with(['suatChieu.phim', 'giaoDichs'])
            ->orderByDesc('thoi_gian_tao')
            ->get();

        $shiftKey = trim((string) $shift);
        $filterShift = match (true) {
            str_contains($shiftKey, 'Ca sáng') => 'Ca sáng',
            str_contains($shiftKey, 'Ca tối') => 'Ca tối',
            default => 'ALL',
        };

        $bucketOf = function (?string $method): string {
            $m = mb_strtolower((string) $method);
            if (str_contains($m, 'tiền mặt')) {
                return 'cash';
            }
            if (str_contains($m, 'thẻ pos') || str_contains($m, 'visa') || str_contains($m, 'mastercard') || str_contains($m, 'atm')) {
                return 'card';
            }

            return 'qr';
        };

        $ticketByMethod = ['cash' => 0, 'qr' => 0, 'card' => 0];
        $comboByMethod = ['cash' => 0, 'qr' => 0, 'card' => 0];
        $refundByMethod = ['cash' => 0, 'qr' => 0, 'card' => 0];
        $posTicketsCount = 0;
        $onlineTicketsCount = 0;
        $comboOrdersCount = 0;
        $refundCount = 0;
        $shiftOrders = collect();

        foreach ($orders as $o) {
            $createdVn = ($o->thoi_gian_tao ?? $o->created_at)?->copy()->timezone('Asia/Ho_Chi_Minh');
            if ($filterShift !== 'ALL' && $createdVn) {
                $isMorning = $createdVn->hour < 14;
                if ($filterShift === 'Ca sáng' && ! $isMorning) {
                    continue;
                }
                if ($filterShift === 'Ca tối' && $isMorning) {
                    continue;
                }
            }

            if ($o->trang_thai === 'Đã hủy') {
                $refundTx = $o->giaoDichs
                    ->where('loai_giao_dich', 'Hoàn tiền')
                    ->where('trang_thai', 'Thành công')
                    ->first();
                $refundAmt = (int) ($o->so_tien_da_hoan ?: ($refundTx?->so_tien ?? $o->tong_thanh_toan));
                $bucket = $bucketOf($refundTx?->phuong_thuc ?? $o->phuong_thuc);
                $refundByMethod[$bucket] += $refundAmt;
                $refundCount++;
                $shiftOrders->push($o);
                continue;
            }

            if ($o->trang_thai !== 'Đã thanh toán') {
                continue;
            }

            $bucket = $bucketOf($o->phuong_thuc);
            $paidTotal = (int) $o->tong_thanh_toan;
            $comboPart = min($paidTotal, (int) $o->tong_tien_combo);
            $ticketPart = max(0, $paidTotal - $comboPart);

            $ticketByMethod[$bucket] += $ticketPart;
            $comboByMethod[$bucket] += $comboPart;

            $seatsCnt = $o->ghe_tom_tat ? count(array_filter(explode(',', (string) $o->ghe_tom_tat))) : 0;
            if ($o->kenh_ban === 'Quầy') {
                $posTicketsCount += $seatsCnt;
            } else {
                $onlineTicketsCount += $seatsCnt;
            }
            if ($comboPart > 0) {
                $comboOrdersCount++;
            }
            $shiftOrders->push($o);
        }

        $ticketTotal = array_sum($ticketByMethod);
        $comboTotal = array_sum($comboByMethod);
        $refundTotal = array_sum($refundByMethod);
        $cashReceipts = $ticketByMethod['cash'] + $comboByMethod['cash'];
        $qrReceipts = $ticketByMethod['qr'] + $comboByMethod['qr'];
        $cardReceipts = $ticketByMethod['card'] + $comboByMethod['card'];

        $openingCashFloat = 2000000;
        $cashExpected = max(0, $openingCashFloat + $cashReceipts - $refundByMethod['cash']);
        $qrExpected = max(0, $qrReceipts - $refundByMethod['qr']);
        $cardExpected = max(0, $cardReceipts - $refundByMethod['card']);
        $systemRevenue = ($ticketTotal + $comboTotal) - $refundTotal;
        $isMorningShift = $filterShift === 'Ca sáng';
        $maBb = $isMorningShift ? 'BB-3011-C1' : 'BB-3011-C2';
        $savedReport = \App\Models\BienBanBanGiaoCa::find($maBb);

        return [
            'maBb' => $maBb,
            'isMorning' => $isMorningShift,
            'savedNote' => $savedReport?->ghi_chu ?? 'Không phát sinh chênh lệch',
            'openingCashFloat' => $openingCashFloat,
            'cashExpected' => $cashExpected,
            'qrExpected' => $qrExpected,
            'cardExpected' => $cardExpected,
            'systemRevenue' => $systemRevenue,
            'ticketTotal' => $ticketTotal,
            'comboTotal' => $comboTotal,
            'refundTotal' => $refundTotal,
            'ticketByMethod' => $ticketByMethod,
            'comboByMethod' => $comboByMethod,
            'refundByMethod' => $refundByMethod,
            'totalTicketsToday' => $posTicketsCount + $onlineTicketsCount,
            'posTicketsCount' => $posTicketsCount,
            'onlineTicketsCount' => $onlineTicketsCount,
            'comboOrdersCount' => $comboOrdersCount,
            'refundCount' => $refundCount,
            'extraCash' => $cashReceipts,
            'extraQr' => $qrReceipts,
            'extraRefund' => $refundTotal,
            'extraTickets' => $posTicketsCount,
            'extraFb' => $comboOrdersCount,
            'shiftOrders' => $shiftOrders->take(12),
            'thamSoHoanToiThieu' => ThamSo::intValue('GIO_HOAN_TOI_THIEU', 2),
        ];
    }

    private function formatCheckInCard(?DonHang $don, string $note, ?string $scannedCode = null): array
    {
        if (! $don) {
            return [
                'code' => $scannedCode ?? 'VE-88412',
                'movieTitle' => 'Lật Mặt 8',
                'ageRating' => 'C16',
                'time' => '19:45',
                'seats' => 'D4 · D5',
                'room' => '2 ghế VIP / Phòng 03 IMAX',
                'holder' => 'Nguyễn Minh Anh',
                'birthYear' => 2004,
                'note' => $note,
            ];
        }

        $phim = $don->suatChieu?->phim;
        $suat = $don->suatChieu;
        $phong = $suat?->phongChieu;
        $seatsFmt = str_replace(', ', ' · ', (string) $don->ghe_tom_tat);

        return [
            'code' => $scannedCode ?: ($don->ma_ve_hien_thi ?? $don->ma_don),
            'movieTitle' => $phim?->ten_phim ?? 'Lật Mặt 8',
            'ageRating' => $phim?->nhan_do_tuoi ?? 'C16',
            'time' => $suat?->bat_dau?->format('H:i') ?? '19:45',
            'seats' => $seatsFmt ?: 'D4 · D5',
            'room' => ($phong?->ten_phong ?? 'Phòng 03').' ('.($suat?->dinh_dang_chieu ?? 'IMAX').')',
            'holder' => $don->ten_nguoi_giu ?? 'Nguyễn Minh Anh',
            'birthYear' => (int) ($don->nam_sinh_nguoi_giu ?? 2004),
            'note' => $note,
        ];
    }

    private function formatCheckInTicketCard(Ve $ve, string $note): array
    {
        $don = $ve->donHang;
        $suat = $ve->suatChieu;
        $phim = $suat?->phim;
        $phong = $suat?->phongChieu;
        $seatCode = $ve->ghe ? $ve->ghe->hang_ghe.$ve->ghe->so_thu_tu : ($don?->ghe_tom_tat ?? '—');

        return [
            'code' => $ve->ma_qr ?? ($don?->ma_ve_hien_thi ?? $ve->ma_ve),
            'movieTitle' => $phim?->ten_phim ?? 'CGV Cinemas',
            'ageRating' => $phim?->nhan_do_tuoi ?? 'P',
            'time' => $suat?->bat_dau?->format('H:i') ?? '—',
            'seats' => $seatCode,
            'room' => ($phong?->ten_phong ?? 'Phòng chiếu').' ('.($suat?->dinh_dang_chieu ?? '2D').')',
            'holder' => $don?->ten_nguoi_giu ?? 'Khách CGV',
            'birthYear' => (int) ($don?->nam_sinh_nguoi_giu ?? 2000),
            'note' => $note,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDeniedCard(string $code, string $note): array
    {
        return [
            'code' => $code,
            'movieTitle' => 'Không hợp lệ',
            'ageRating' => '—',
            'time' => '—',
            'seats' => '—',
            'room' => '—',
            'holder' => '—',
            'birthYear' => 0,
            'note' => $note,
        ];
    }
}
