<?php

namespace App\Services;

use App\Models\Absensi;
use App\Models\Log;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AbsensiService
{
    private const OFFICE_LATITUDE = -6.467017;
    private const OFFICE_LONGITUDE = 106.864356;
    private const MAX_DISTANCE_METERS = 100;

    private function isWithinRadius($latitude, $longitude): bool
    {
        $earthRadius = 6371000; // Earth radius in meters

        $latFrom = deg2rad(self::OFFICE_LATITUDE);
        $lonFrom = deg2rad(self::OFFICE_LONGITUDE);
        $latTo = deg2rad($latitude);
        $lonTo = deg2rad($longitude);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
            cos($latFrom) * cos($latTo) *
            sin($lonDelta / 2) * sin($lonDelta / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        $distance = $earthRadius * $c;

        return $distance <= self::MAX_DISTANCE_METERS;
    }

    /* =========================
     * RULE ABSENSI PER ROLE
     * ========================= */
    public function getRule($user, Carbon $now): array
    {
        $time = $now->format('H:i');

        if ($user->role === 'guru') {
            return [
                'role' => 'guru',
                'masuk_end' => '23:59',
                'pulang_start' => '00:00',
            ];
        }

        if ($user->role === 'tata-usaha') {
            return [
                'role' => 'tata-usaha',
                'masuk_end' => '07:15',
                'pulang_start' => '13:00',
            ];
        }

        if ($user->role === 'ob') {
            return [
                'role' => 'ob',
                'masuk_end' => '06:59',
                'pulang_start' => '13:00',
                'lembur_start' => '19:00',
            ];
        }

        if ($user->role === 'satpam') {
            return [
                'role' => 'satpam',
                'masuk_start' => '00:00', // Satpam bisa masuk kapan saja sesuai pergantian
                'pulang_start' => '00:00',
            ];
        }

        abort(403, 'Role tidak dikenali');
    }



    /* =========================
     * ABSEN MASUK
     * ========================= */
    public function masuk(Request $request, $user)
    {
        $now = Carbon::now();

        $rule = $this->getRule($user, $now);

        // ===== VALIDASI LOKASI =====
        if (!$this->isWithinRadius($request->latitude, $request->longitude)) {
            abort(403, 'Anda berada di luar area kantor');
        }

        if (isset($rule['masuk_start'])) {
            if ($now->format('H:i') < $rule['masuk_start']) {
                abort(403, 'Belum waktunya absen masuk');
            }
        }

        // ===== TANGGAL =====
        $tanggal = $now->toDateString();

        // ===== CEK SUDAH ABSEN =====
        // Cari absensi yang belum pulang (aktif)
        $absensiAktif = Absensi::where('user_id', $user->user_id)
            ->whereNull('jam_pulang')
            ->first();

        // if ($absensiAktif) {
        //     abort(403, 'Anda masih memiliki sesi absensi yang belum ditutup (belum absen pulang)');
        // }

        // Cek apakah sudah absen masuk hari ini (untuk yang bukan shift malam/cross-day)
        $sudahAbsenHariIni = Absensi::where('user_id', $user->user_id)
            ->whereDate('tgl_masuk', $tanggal)
            ->exists();

        if ($sudahAbsenHariIni) {
            abort(403, 'Sudah absen masuk hari ini');
        }

        // ===== PREDIKAT =====
        $predikat = null;
        if (isset($rule['masuk_end'])) {
            $predikat = $now->format('H:i') <= $rule['masuk_end']
                ? 'Tepat Waktu'
                : 'Telat';
        }

        // ===== SIMPAN FOTO =====
        $path = $request->file('photo_masuk')->store('absensi', 'public');

        $absen = Absensi::create([
            'user_id' => $user->user_id,
            'tgl_masuk' => $tanggal,
            'jam_masuk' => $now->format('H:i:s'),
            'keterangan_masuk' => 'hadir',
            'predikat' => $predikat,
            'photo_masuk' => $path,
            'ttd' => $request->input('ttd'),
            'keterangan' => $request->input('keterangan'),
        ]);

        Log::create([
            'user_id' => $user->user_id,
            'absensi_id' => $absen->id,
            'status' => 'masuk',
            'is_success' => true,
            'time' => $now->format('H:i:s'),
        ]);

        return $absen;
    }

    /* =========================
     * ABSEN PULANG
     * ========================= */
    public function pulang(Request $request, $user)
    {
        $now = Carbon::now();

        // ===== VALIDASI LOKASI =====
        if (!$this->isWithinRadius($request->latitude, $request->longitude)) {
            abort(403, 'Anda berada di luar area kantor');
        }

        // ===== AMBIL RULE =====
        $rule = $this->getRule($user, $now);

        // ===== CEK DATA ABSENSI =====
        $today = $now->toDateString();
        $yesterday = $now->copy()->subDay()->toDateString();

        // 1. Cari absensi hari ini yang belum pulang
        $absensi = Absensi::where('user_id', $user->user_id)
            ->whereDate('tgl_masuk', $today)
            ->whereNull('jam_pulang')
            ->first();

        // 2. Jika tidak ada dan role satpam, cari absensi kemarin yang belum pulang
        if (!$absensi && $user->role === 'satpam') {
            $absensi = Absensi::where('user_id', $user->user_id)
                ->whereDate('tgl_masuk', $yesterday)
                ->whereNull('jam_pulang')
                ->first();
        }

        if (!$absensi) {
            abort(403, 'Belum absen masuk' . ($user->role === 'satpam' ? ' hari ini atau kemarin' : ''));
        }

        if ($absensi->keterangan_masuk === 'dinas luar') {
            abort(403, 'Gunakan presensi pulang dinas luar');
        }

        if ($absensi->jam_pulang) {
            abort(403, 'Sudah absen pulang');
        }

        $jamSekarang = $now->format('H:i');

        // =========================================================
        // VALIDASI WAKTU BERDASARKAN ROLE & SHIFT
        // =========================================================

        // if ($user->role === 'satpam') {
        //     if ($rule['shift'] === 'pagi') {
        //         // Shift pagi: pulang minimal jam 18:00
        //         if ($jamSekarang < $rule['pulang_start']) {
        //             abort(403, 'Belum waktunya pulang (shift pagi)');
        //         }
        //     } elseif ($rule['shift'] === 'malam') {
        //         // Shift malam: hanya boleh pulang antara 00:00 - 05:30
        //         if ($jamSekarang > $rule['pulang_start']) {
        //             abort(403, 'Belum waktunya pulang (shift malam)');
        //         }
        //     }
        // } else {
        //     // Role selain satpam
        //     if (isset($rule['pulang_start']) && $jamSekarang < $rule['pulang_start']) {
        //         abort(403, 'Belum waktunya pulang');
        //     }
        // }
        if (isset($rule['pulang_start']) && $jamSekarang < $rule['pulang_start']) {
            abort(403, 'Belum waktunya pulang');
        }
        // =========================================================
        // KETERANGAN PULANG
        // =========================================================

        $keteranganPulang = 'normal';

        if ($user->role === 'ob' && isset($rule['lembur_start'])) {
            if ($jamSekarang >= $rule['lembur_start']) {
                $keteranganPulang = 'lembur';
            }
        }

        // =========================================================
        // SIMPAN FOTO
        // =========================================================

        $path = $request->file('photo_pulang')->store('absensi', 'public');

        $absensi->update([
            'jam_pulang' => $now->format('H:i:s'),
            'photo_keluar' => $path,
            'keterangan_pulang' => $keteranganPulang,
            'tgl_pulang' => $today,
        ]);

        // =========================================================
        // LOG
        // =========================================================

        Log::create([
            'user_id' => $user->user_id,
            'absensi_id' => $absensi->id,
            'status' => 'pulang',
            'is_success' => true,
            'time' => $now->format('H:i:s'),
        ]);

        return $absensi;
    }
}