<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Hari extends Model
{
    protected $table = 'haris';

    protected $fillable = ['hari'];

    public function jadwalGuru()
    {
        return $this->hasMany(JadwalGuru::class);
    }
}
