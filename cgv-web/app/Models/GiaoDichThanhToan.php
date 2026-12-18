<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Giao dịch thanh toán & hoàn tiền theo đơn hàng / vé.
 */
class GiaoDichThanhToan extends Model
{
    protected $table = 'giao_dich_thanh_toan';

    protected $primaryKey = 'ma_giao_dich';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_giao_dich',
        'ma_don',
        'ma_ve',
        'loai_giao_dich',
        'phuong_thuc',
        'so_tien',
        'thoi_gian',
        'ma_tham_chieu',
        'ly_do',
        'trang_thai',
    ];

    protected $casts = [
        'thoi_gian' => 'datetime',
    ];

    public function donHang(): BelongsTo
    {
        return $this->belongsTo(DonHang::class, 'ma_don', 'ma_don');
    }

    public function ve(): BelongsTo
    {
        return $this->belongsTo(Ve::class, 'ma_ve', 'ma_ve');
    }
}
