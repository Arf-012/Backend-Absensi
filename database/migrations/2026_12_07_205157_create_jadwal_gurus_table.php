<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jadwal_gurus', function (Blueprint $table) {
            $table->id(); // bigint unsigned
            $table->string('nama_guru');
            $table->string('kode_guru')->index();
            $table->foreignId('hari_id')->constrained('haris')->onDelete('cascade');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jadwal_gurus');
    }
};
