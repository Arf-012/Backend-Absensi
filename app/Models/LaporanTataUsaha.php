<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LaporanTataUsaha extends Model
{
    use HasFactory;

    protected $table = 'laporan_tata_usahas';

    protected $fillable = [
        'user_id',
        'lama_waktu_menyelesaikan_pekerjaan',
        'kategori_pekerjaan',
        'uraian_pekerjaan',
        'status_pekerjaan',
        'dokumentasi',
        'waktu_pelaksanaan'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
