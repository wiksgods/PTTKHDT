@extends('layouts.workspace', ['mode' => 'ops'])

@section('title', 'Hoàn vé có kiểm soát — CGV Workspace')

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Hoàn vé có kiểm soát</h1>
        <p class="text-xs text-slate-500 mt-0.5">Kiểm tra điều kiện, xác nhận số tiền và giải phóng ghế.</p>
    </div>

    {{-- Lookup Bar --}}
    <form method="GET" action="{{ route('ops.refund') }}" class="flex flex-col sm:flex-row gap-3">
        <div class="relative flex-1">
            <input name="q" value="{{ $query }}" placeholder="Nhập mã đơn hoặc mã vé cần hoàn..." class="w-full h-10 px-3.5 pr-9 bg-white rounded-xl text-xs shadow-xs outline-none" />
            <x-icon name="search" class="size-3.5 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2" />
        </div>
        <button type="submit" class="h-10 px-6 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs cursor-pointer">
            Tra cứu vé
        </button>
    </form>

    @if ($ticket)
    <div class="grid grid-cols-1 lg:grid-cols-[1.5fr_0.95fr] gap-5 items-start">
        <div class="space-y-4">
            <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-[11px] font-bold {{ $eligible ? 'bg-[#EAF5EE] text-[#1F7A47]' : 'bg-[#FFF1F3] text-[#C6283B]' }}">
                        {{ $eligible ? '✓ Đủ điều kiện hoàn' : '✕ Không đủ điều kiện hoàn' }}
                    </span>
                    @if (! empty($ticket->yeu_cau_ho_tro) || ! empty($ticket->ma_yeu_cau))
                        <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-[11px] font-bold text-amber-800">
                            {{ $ticket->ma_yeu_cau ? $ticket->ma_yeu_cau.' · ' : '' }}{{ $ticket->trang_thai_ho_tro ?? 'Đang chờ xử lý' }}: {{ $ticket->yeu_cau_ho_tro }}
                        </span>
                    @endif
                </div>
                @if (! $eligible && ! empty($ineligibleReason))
                    <p class="text-xs font-semibold text-[#C6283B]">Lý do: {{ $ineligibleReason }}</p>
                @endif

                <div class="space-y-1">
                    <h2 class="text-xl font-extrabold text-[#141620]">{{ $ticket->suatChieu?->phim?->ten_phim ?? 'Vé xem phim' }}</h2>
                    <p class="text-xs font-medium text-slate-500">{{ $ticket->ma_don }} · {{ $ticket->ma_ve_hien_thi }}</p>
                    <p class="text-xs font-medium text-slate-700 pt-1">
                        {{ $ticket->suatChieu?->phongChieu?->rapChieu?->ten_rap ?? 'CGV Hùng Vương Plaza' }} · {{ $ticket->suatChieu?->ma_phong ?? 'P03' }} · {{ $ticket->suatChieu?->dinh_dang_chieu ?? 'IMAX' }}
                    </p>
                    <p class="text-xs text-slate-500">
                        {{ $ticket->suatChieu?->bat_dau?->format('H:i') }}, ngày {{ $ticket->suatChieu?->ngay_chieu?->format('d/m/Y') }} / Ghế {{ $ticket->ghe_tom_tat }}
                    </p>
                </div>

                <div class="pt-3 flex items-center justify-between text-xs">
                    <div>
                        <p class="text-slate-500">Trạng thái soát vé</p>
                        <p class="text-[11px] text-slate-400 mt-1">Trước giờ chiếu từ {{ $minRefundHours ?? 2 }} giờ · Phí hoàn 0 đ</p>
                    </div>
                    <span class="font-bold {{ $eligible ? 'text-[#1F7A47]' : 'text-[#C6283B]' }}">
                        {{ $ticketStatus === 'Sắp chiếu' ? 'Chưa sử dụng' : $ticketStatus }}
                    </span>
                </div>
            </div>

            <div class="rounded-2xl bg-[#FAF7F2] p-5 space-y-3">
                <h3 class="text-sm font-bold text-[#141620]">Trước khi xác nhận</h3>
                <div class="space-y-2 text-xs text-slate-600">
                    <p class="flex items-center gap-2"><x-icon name="check" class="size-3.5 text-[#1F7A47]" />Ghế {{ $ticket->ghe_tom_tat }} sẽ được mở bán lại.</p>
                    <p class="flex items-center gap-2"><x-icon name="check" class="size-3.5 text-[#1F7A47]" />Mã QR {{ $ticket->ma_ve_hien_thi }} sẽ bị vô hiệu hóa.</p>
                    <p class="flex items-center gap-2"><x-icon name="check" class="size-3.5 text-[#1F7A47]" />Khách nhận phiếu hoàn sau khi xử lý thành công.</p>
                </div>
                <p class="pt-2 text-[11px] text-slate-400">Chỉ xác nhận sau khi đã đối chiếu thông tin với khách.</p>
            </div>

            <form method="POST" action="{{ route('ops.refund.support') }}" class="rounded-2xl bg-white p-5 space-y-3 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                @csrf
                <input type="hidden" name="code" value="{{ $ticket->ma_don }}" />
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-bold text-[#141620]">Cập nhật tiến độ yêu cầu hỗ trợ</h3>
                    @if ($ticket->ma_yeu_cau)
                        <span class="text-xs font-bold text-[#D92D43]">{{ $ticket->ma_yeu_cau }}</span>
                    @endif
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-[0.9fr_1.4fr_auto] gap-2.5">
                    <select name="trang_thai_ho_tro" class="h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        @foreach (['Đang chờ xử lý', 'Đang tiếp nhận', 'Đã giải quyết', 'Đã hoàn tiền', 'Từ chối'] as $stOpt)
                            <option value="{{ $stOpt }}" @selected(($ticket->trang_thai_ho_tro ?? 'Đang chờ xử lý') === $stOpt)>{{ $stOpt }}</option>
                        @endforeach
                    </select>
                    <input name="phan_hoi_ho_tro" value="{{ $ticket->phan_hoi_ho_tro ?? '' }}" placeholder="Ghi chú phản hồi gửi khách..." class="h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    <button type="submit" class="h-9 px-4 rounded-lg bg-[#141620] hover:bg-slate-800 text-white text-xs font-semibold cursor-pointer">
                        Cập nhật hỗ trợ
                    </button>
                </div>
            </form>
        </div>

        <form method="POST" action="{{ route('ops.refund.post') }}" class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            @csrf
            <input type="hidden" name="ticket_code" value="{{ $ticket->ma_ve_hien_thi ?? $ticket->ma_don }}" />
            <h2 class="text-base font-bold text-[#141620]">Chi tiết hoàn tiền</h2>

            <div class="space-y-1.5">
                <span class="text-[11px] font-medium text-slate-500">Lý do hoàn vé</span>
                <select name="reason" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                    <option value="Khách đổi lịch / sai suất">Khách đổi lịch / sai suất</option>
                    <option value="Lỗi thanh toán trùng đơn">Lỗi thanh toán trùng đơn</option>
                    <option value="Sự cố phòng chiếu">Sự cố phòng chiếu</option>
                </select>
            </div>

            <div class="space-y-1.5">
                <span class="text-[11px] font-medium text-slate-500">Hình thức hoàn</span>
                <select name="refund_method" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                    <option value="Tiền mặt tại quầy">Tiền mặt tại quầy</option>
                    <option value="Hoàn về ví MoMo / ZaloPay">Hoàn về ví MoMo / ZaloPay</option>
                </select>
            </div>

            <div class="space-y-2 py-3 text-xs">
                <div class="flex justify-between">
                    <span class="text-slate-500">Tổng đã thanh toán</span>
                    <span class="font-bold text-[#141620]">{{ \App\Support\CgvFormat::vnd($ticket->tong_thanh_toan ?: $ticket->tong_tien_ve) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Phí hoàn vé</span>
                    <span class="font-bold text-[#141620]">0 đ</span>
                </div>
                @if ((int) $ticket->so_tien_da_hoan > 0)
                    <div class="flex justify-between text-[#1F7A47]">
                        <span>Đã hoàn trước đó</span>
                        <span class="font-bold">{{ \App\Support\CgvFormat::vnd($ticket->so_tien_da_hoan) }}</span>
                    </div>
                @endif
            </div>

            <div class="space-y-1">
                <p class="text-xs font-medium text-slate-500">Số tiền hoàn trả</p>
                <p class="text-3xl font-extrabold text-[#1F7A47] tabular-nums">{{ \App\Support\CgvFormat::vnd($refundAmount ?? ($ticket->tong_thanh_toan ?: $ticket->tong_tien_ve)) }}</p>
                <p class="text-[11px] text-slate-400 leading-relaxed pt-1">Xác nhận sẽ hoàn tiền và trả ghế về sơ đồ còn trống.</p>
            </div>

            <button type="submit" {{ $eligible ? '' : 'disabled' }} class="w-full h-11 rounded-xl bg-[#D92D43] hover:bg-[#be2438] disabled:opacity-50 text-white font-semibold text-xs cursor-pointer">
                Xác nhận hoàn vé
            </button>

            <button type="button" onclick="window.print(); window.cgvToast(@js('Đang in phiếu hoàn vé '.($ticket->ma_ve_hien_thi ?: $ticket->ma_don)), 'success')" class="w-full h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] font-semibold text-xs cursor-pointer">
                In phiếu hoàn
            </button>
        </form>
    </div>
    @else
        <div class="rounded-2xl bg-white p-8 text-center space-y-2 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-sm font-bold text-[#141620]">Không tìm thấy mã đơn hoặc mã vé phù hợp</p>
            <p class="text-xs text-slate-500">Vui lòng kiểm tra lại mã đơn (VD: DH20261130-01) hoặc mã vé (VD: VE-88412).</p>
        </div>
    @endif

    @if (($supportOrders ?? collect())->isNotEmpty())
        <div id="ops-support-queue" class="rounded-2xl bg-white p-5 space-y-3 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <h2 class="text-sm font-bold text-[#141620]">Yêu cầu hỗ trợ khách hàng gần đây</h2>
            <div class="divide-y divide-slate-100">
                @foreach ($supportOrders as $so)
                    <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                        <div class="space-y-0.5">
                            <p class="font-bold text-[#141620]">
                                {{ $so->ma_yeu_cau ?? 'HT-ĐƠN' }} · Đơn {{ $so->ma_don }} · {{ $so->khachHang?->ho_ten ?? $so->ten_nguoi_giu ?? 'Khách hàng' }}
                            </p>
                            <p class="text-slate-600">{{ $so->yeu_cau_ho_tro }}</p>
                        </div>
                        <div class="flex items-center gap-2.5 shrink-0">
                            <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold bg-amber-100 text-amber-800">{{ $so->trang_thai_ho_tro ?? 'Đang chờ xử lý' }}</span>
                            @if ((int) $so->so_tien_da_hoan > 0)
                                <span class="font-bold text-[#1F7A47]">{{ \App\Support\CgvFormat::vnd($so->so_tien_da_hoan) }}</span>
                            @endif
                            <a href="{{ route('ops.refund', ['q' => $so->ma_don]) }}" class="h-7 px-3 rounded-lg bg-[#F2F4F8] hover:bg-slate-200 text-[#141620] font-semibold inline-flex items-center">
                                Xử lý
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
