<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laporan_harian_tu', function (Blueprint $table) {
            $table->id();
            $table->string('user_id');
            $table->foreignId('absensi_id')->constrained('absensis')->cascadeOnDelete();
            $table->date('tanggal');
            $table->unsignedSmallInteger('lama_menit');
            $table->string('kategori');
            $table->string('kategori_lainnya')->nullable();
            $table->text('uraian_pekerjaan');
            $table->string('status_pekerjaan');
            $table->string('status_lainnya')->nullable();
            $table->string('dokumentasi_foto')->nullable();
            $table->text('dokumentasi_link')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('user_id')->on('users')->cascadeOnDelete();
            $table->unique('absensi_id');
            $table->unique(['user_id', 'tanggal']);
            $table->index('tanggal');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_harian_tu');
    }
};
