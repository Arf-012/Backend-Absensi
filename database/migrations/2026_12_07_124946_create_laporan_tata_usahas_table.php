<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('laporan_tata_usahas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('lama_waktu_menyelesaikan_pekerjaan', 255);
            $table->enum('kategori_pekerjaan', [
                'tata usaha',
                'bendahara',
                'perpustakaan',
                'operator dapodik',
                'ws rpl',
                'ws lpb',
                'ws tkj',
                'ws toi',
                'ws dkv'
            ]);
            $table->string('uraian_pekerjaan', 255);
            $table->enum('status_pekerjaan', ['Sedang dikerjakan', 'Selesai']);
            $table->string('dokumentasi')->nullable();
            $table->timestamp('waktu_pelaksanaan')->useCurrent();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('laporan_tata_usahas');
    }
};
