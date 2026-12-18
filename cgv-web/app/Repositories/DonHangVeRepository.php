<?php

namespace App\Repositories;

use App\Models\ChiTietCombo;
use App\Models\DonHang;
use App\Models\GiaoDichThanhToan;
use App\Models\NhatKySoatVe;
use App\Models\Ve;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tầng truy cập dữ liệu (DAL / DB): Vé, Đơn hàng, Chi tiết combo, Giao dịch thanh toán & Soát vé.
 */
class DonHangVeRepository
{
    public function ticketsForShowtime(string $maSuat): Collection
    {
        return Ve::with('ghe')->where('ma_suat', $maSuat)->get();
    }

    public function ordersForMemberOrAll(?string $maKh = null, ?string $query = null, ?string $status = null): Collection
    {
        return DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'chiTietCombos.combo', 'ves.ghe', 'giaoDichs'])
            ->when($maKh, fn ($q) => $q->where('ma_kh', $maKh))
            ->orderByDesc('thoi_gian_tao')
            ->get()
            ->filter(function (DonHang $don) use ($query, $status) {
                $displayStatus = $this->resolveTicketDisplayStatus($don);
                $don->setAttribute('display_status', $displayStatus);

                $okQ = true;
                if ($query) {
                    $needle = mb_strtolower(trim($query));
                    $title = $don->suatChieu?->phim?->ten_phim ?? 'Đơn F&B';
                    $cinemaName = $don->suatChieu?->phongChieu?->rapChieu?->ten_rap ?? '';
                    $hay = mb_strtolower(
                        $don->ma_don.' '
                        .($don->ma_ve_hien_thi ?? '').' '
                        .($don->ma_tra_cuu_cong ?? '').' '
                        .($don->ma_yeu_cau ?? '').' '
                        .($don->yeu_cau_ho_tro ?? '').' '
                        .$cinemaName.' '
                        .$title
                    );
                    $okQ = str_contains($hay, $needle);
                }
                $okSt = true;
                if ($status && $status !== 'ALL') {
                    $okSt = match ($status) {
                        'UPCOMING' => $displayStatus === 'Sắp chiếu',
                        'PENDING' => in_array($displayStatus, ['Chờ thanh toán', 'Chờ xác nhận cổng'], true),
                        'HISTORY' => in_array($displayStatus, ['Đã sử dụng', 'Đã hoàn vé', 'Đã hủy', 'Hết hạn'], true),
                        'Đã hủy' => in_array($displayStatus, ['Đã hoàn vé', 'Đã hủy'], true),
                        default => $displayStatus === $status,
                    };
                }

                return $okQ && $okSt;
            })
            ->values();
    }

    public function findOrderByTicketOrOrderCode(string $code): ?DonHang
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return null;
        }

        $order = DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'chiTietCombos.combo', 'khachHang.theHoiVien', 'ves.ghe', 'giaoDichs'])
            ->whereRaw('UPPER(ma_don) = ?', [$clean])
            ->orWhereRaw('UPPER(ma_ve_hien_thi) = ?', [$clean])
            ->orWhereRaw('UPPER(ma_fb_hien_thi) = ?', [$clean])
            ->orWhereRaw('UPPER(ma_yeu_cau) = ?', [$clean])
            ->first();

        if ($order) {
            return $order;
        }

        // Hỗ trợ tra cứu theo QR riêng từng ghế (VE-xxxxx-D4)
        $ve = Ve::whereRaw('UPPER(ma_qr) = ?', [$clean])->first();
        if ($ve && $ve->ma_don) {
            return DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'chiTietCombos.combo', 'khachHang.theHoiVien', 'ves.ghe', 'giaoDichs'])
                ->find($ve->ma_don);
        }

        return null;
    }

    public function findTicketByQrCode(string $code): ?Ve
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return null;
        }

        return Ve::with(['ghe', 'suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'donHang.khachHang'])
            ->whereRaw('UPPER(ma_qr) = ?', [$clean])
            ->first();
    }

    public function findCanceledOrderForScannedQr(string $code): ?DonHang
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return null;
        }

        $baseCode = preg_match('/^(VE-\d+)-[A-Z]\d+$/', $clean, $m) ? $m[1] : $clean;

        return DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu'])
            ->whereIn('trang_thai', ['Đã hủy', 'Hết hạn'])
            ->where(function ($q) use ($clean, $baseCode) {
                $q->whereRaw('UPPER(ma_don) = ?', [$clean])
                    ->orWhereRaw('UPPER(ma_ve_hien_thi) = ?', [$clean])
                    ->orWhereRaw('UPPER(ma_ve_hien_thi) = ?', [$baseCode]);
            })
            ->latest('updated_at')
            ->first();
    }

    public function resolveTicketDisplayStatus(DonHang $don): string
    {
        if ($don->trang_thai === 'Đã hủy') {
            return 'Đã hoàn vé';
        }
        if ($don->trang_thai === 'Hết hạn') {
            return 'Hết hạn';
        }
        if ($don->trang_thai === 'Chờ cổng thanh toán') {
            return 'Chờ xác nhận cổng';
        }
        if ($don->trang_thai === 'Chờ thanh toán') {
            return 'Chờ thanh toán';
        }

        $ves = $don->relationLoaded('ves') ? $don->ves : $don->ves()->get();
        if ($ves->isNotEmpty()) {
            $activeSeats = $ves->whereNotIn('trang_thai', ['Đã hủy']);
            $hasRemaining = $activeSeats->where('trang_thai', 'Đã bán')->isNotEmpty();
            $hasUsed = $activeSeats->where('trang_thai', 'Đã sử dụng')->isNotEmpty();

            if ($hasUsed && ! $hasRemaining) {
                return 'Đã sử dụng';
            }
            if ($hasRemaining) {
                return 'Sắp chiếu';
            }
        }

        if ($don->gio_checkin_cuoi) {
            return 'Đã sử dụng';
        }

        return 'Sắp chiếu';
    }

    public function recentCheckInLogs(?string $statusFilter = null): Collection
    {
        return NhatKySoatVe::latest('id')
            ->get()
            ->filter(function (NhatKySoatVe $log) use ($statusFilter) {
                if ($statusFilter === 'Đã vào phòng') {
                    return $log->cho_phep;
                }
                if ($statusFilter === 'Từ chối') {
                    return ! $log->cho_phep;
                }

                return true;
            })
            ->values();
    }

    public function createOrderRecord(array $orderData, array $comboLines = []): DonHang
    {
        $don = DonHang::create($orderData);
        foreach ($comboLines as $line) {
            ChiTietCombo::create([
                'ma_don' => $don->ma_don,
                'ma_combo' => $line['ma_combo'],
                'so_luong' => $line['so_luong'],
                'don_gia' => $line['don_gia'],
                'thanh_tien' => $line['thanh_tien'],
            ]);
        }

        return $don;
    }

    public function recordPaymentTransaction(array $txData): GiaoDichThanhToan
    {
        return GiaoDichThanhToan::create($txData);
    }

    public function paymentHistoryForCustomer(string $maKh, ?string $query = null): Collection
    {
        $needle = mb_strtolower(trim((string) $query));

        return GiaoDichThanhToan::with(['donHang.suatChieu.phim', 'donHang.suatChieu.phongChieu.rapChieu'])
            ->whereHas('donHang', fn ($q) => $q->where('ma_kh', $maKh))
            ->orderByDesc('thoi_gian')
            ->orderByDesc('ma_giao_dich')
            ->get()
            ->when($needle !== '', function (Collection $items) use ($needle) {
                return $items->filter(function (GiaoDichThanhToan $tx) use ($needle) {
                    $order = $tx->donHang;
                    $title = $order?->suatChieu?->phim?->ten_phim ?? 'Đơn F&B';
                    $cinema = $order?->suatChieu?->phongChieu?->rapChieu?->ten_rap ?? '';
                    $hay = mb_strtolower(implode(' ', [
                        $tx->ma_giao_dich,
                        $tx->ma_don,
                        $tx->ma_tham_chieu ?? '',
                        $tx->phuong_thuc,
                        $tx->loai_giao_dich,
                        $tx->trang_thai,
                        $tx->ly_do ?? '',
                        $title,
                        $cinema,
                    ]));

                    return str_contains($hay, $needle);
                })->values();
            });
    }

    public function findOrderByPaymentReference(string $reference): ?DonHang
    {
        $maDon = GiaoDichThanhToan::where('ma_tham_chieu', $reference)->value('ma_don');

        return $maDon ? DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu'])->find($maDon) : null;
    }

    public function appendCheckInLog(array $logData): NhatKySoatVe
    {
        return NhatKySoatVe::create($logData);
    }
}
