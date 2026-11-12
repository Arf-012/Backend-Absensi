<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('absensis', function (Blueprint $table) {
            $table->enum('keterangan_masuk', ['hadir', 'izin', 'sakit', 'cuti', 'tidak hadir', 'dinas luar'])->nullable()->change();
            $table->enum('keterangan_pulang', ['normal', 'lembur', 'dinas luar'])->nullable()->change();
            $table->string('catatan_pulang')->nullable();
            $table->longText('ttd_pulang')->nullable();
        });
    }

    public function down(): void
    {
        // DL tetap merupakan kehadiran ketika pilihan status baru dihapus.
        DB::table('absensis')->where('keterangan_masuk', 'dinas luar')->update(['keterangan_masuk' => 'hadir']);
        DB::table('absensis')->where('keterangan_pulang', 'dinas luar')->update(['keterangan_pulang' => 'normal']);

        Schema::table('absensis', function (Blueprint $table) {
            $table->enum('keterangan_masuk', ['hadir', 'izin', 'sakit', 'cuti', 'tidak hadir'])->nullable()->change();
            $table->enum('keterangan_pulang', ['normal', 'lembur'])->nullable()->change();
            $table->dropColumn(['catatan_pulang', 'ttd_pulang']);
        });
    }
};
