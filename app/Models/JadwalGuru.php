<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JadwalGuru extends Model
{
    protected $table = 'jadwal_gurus';

    protected $fillable = ['nama_guru', 'kode_guru', 'hari_id'];

    public function hari()
    {
        return $this->belongsTo(Hari::class);
    }
}
