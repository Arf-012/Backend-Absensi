<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class LaporanHarianTu extends Model
{
    protected $table = 'laporan_harian_tu';

    protected $fillable = [
        'user_id',
        'absensi_id',
        'tanggal',
        'lama_menit',
        'kategori',
        'kategori_lainnya',
        'uraian_pekerjaan',
        'status_pekerjaan',
        'status_lainnya',
        'dokumentasi_foto',
        'dokumentasi_link',
    ];

    protected $appends = ['dokumentasi_foto_url'];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'lama_menit' => 'integer',
        ];
    }

    public function getDokumentasiFotoUrlAttribute(): ?string
    {
        return $this->dokumentasi_foto
            ? url(Storage::disk('public')->url($this->dokumentasi_foto))
            : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function absensi(): BelongsTo
    {
        return $this->belongsTo(Absensi::class, 'absensi_id');
    }
}
