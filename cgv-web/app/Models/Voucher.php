<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Voucher ưu đãi giảm giá.
 */
class Voucher extends Model
{
    protected $table = 'voucher';

    protected $primaryKey = 'ma_voucher';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_voucher',
        'tieu_de',
        'badge',
        'hien_thi_giam',
        'loai_giam',
        'gia_tri_giam',
        'don_toi_thieu',
        'han_su_dung',
        'so_luot_con_lai',
        'quy_tac',
        'trang_thai',
        'da_luu',
    ];

    protected $casts = [
        'han_su_dung' => 'date',
        'quy_tac' => 'array',
        'da_luu' => 'boolean',
    ];
}
