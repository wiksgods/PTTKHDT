<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Phim và phân loại độ tuổi theo Luật Điện ảnh.
 */
class Phim extends Model
{
    protected $table = 'phim';

    protected $primaryKey = 'ma_phim';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_phim',
        'ten_phim',
        'tagline',
        'tom_tat',
        'the_loai',
        'thoi_luong',
        'nhan_do_tuoi',
        'ngon_ngu',
        'ngay_khoi_chieu',
        'dao_dien',
        'dien_vien',
        'dinh_dang_ho_tro',
        'poster',
        'hero',
        'trailer_duration',
        'trailer_url',
        'hero_media_mode',
        'trang_thai',
    ];

    public function hasTrailer(): bool
    {
        return trim((string) $this->trailer_url) !== '';
    }

    protected $casts = [
        'dinh_dang_ho_tro' => 'array',
        'ngay_khoi_chieu' => 'date',
    ];

    public function suatChieus(): HasMany
    {
        return $this->hasMany(SuatChieu::class, 'ma_phim', 'ma_phim');
    }
}
