<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Đơn đặt vé, mua combo hoặc cả hai (kênh Trực tuyến / Quầy).
 */
class DonHang extends Model
{
    protected $table = 'don_hang';

    protected $primaryKey = 'ma_don';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_don',
        'ma_kh',
        'ma_nv',
        'ma_voucher',
        'kenh_ban',
        'thoi_gian_tao',
        'han_giu_cho',
        'tong_tien_ve',
        'tong_tien_combo',
        'tien_giam_gia',
        'tong_thanh_toan',
        'so_tien_da_hoan',
        'phuong_thuc',
        'ma_tra_cuu_cong',
        'trang_thai_cong',
        'ly_do_cong',
        'ma_suat',
        'ma_ve_hien_thi',
        'ma_fb_hien_thi',
        'ghe_tom_tat',
        'hang_ghe_label',
        'combo_tom_tat',
        'so_luong_combo',
        'ten_nguoi_giu',
        'email_nhan_ve',
        'email_gui_trang_thai',
        'email_gui_loi',
        'email_gui_luc',
        'hold_token',
        'nam_sinh_nguoi_giu',
        'gio_checkin_cuoi',
        'yeu_cau_ho_tro',
        'ma_yeu_cau',
        'trang_thai_ho_tro',
        'phan_hoi_ho_tro',
        'thoi_gian_ho_tro',
        'trang_thai',
    ];

    protected $casts = [
        'thoi_gian_tao' => 'datetime',
        'han_giu_cho' => 'datetime',
        'email_gui_luc' => 'datetime',
        'thoi_gian_ho_tro' => 'datetime',
    ];

    public function khachHang(): BelongsTo
    {
        return $this->belongsTo(KhachHang::class, 'ma_kh', 'ma_kh');
    }

    public function nhanVien(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'ma_nv', 'ma_nv');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'ma_voucher', 'ma_voucher');
    }

    public function suatChieu(): BelongsTo
    {
        return $this->belongsTo(SuatChieu::class, 'ma_suat', 'ma_suat');
    }

    public function ves(): HasMany
    {
        return $this->hasMany(Ve::class, 'ma_don', 'ma_don');
    }

    public function chiTietCombos(): HasMany
    {
        return $this->hasMany(ChiTietCombo::class, 'ma_don', 'ma_don');
    }

    public function giaoDichs(): HasMany
    {
        return $this->hasMany(GiaoDichThanhToan::class, 'ma_don', 'ma_don');
    }
}
