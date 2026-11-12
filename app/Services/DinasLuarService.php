<?php

namespace App\Services;

use App\Models\Absensi;
use App\Models\Log;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DinasLuarService
{
    public function masuk(Request $request, $user)
    {
        $now = Carbon::now();
        $tanggal = $now->toDateString();

        return DB::transaction(function () use ($request, $user, $now, $tanggal) {
            $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->first();

            $sudahAbsenHariIni = Absensi::where('user_id', $user->user_id)
                ->whereDate('tgl_masuk', $tanggal)
                ->exists();

            if ($sudahAbsenHariIni) {
                abort(403, 'Anda sudah melakukan absensi hari ini');
            }

            $path = $request->file('photo_masuk')->store('absensi', 'public');

            $absen = Absensi::create([
                'user_id' => $user->user_id,
                'tgl_masuk' => $tanggal,
                'jam_masuk' => $now->format('H:i:s'),
                'keterangan_masuk' => 'dinas luar',
                'photo_masuk' => $path,
                'keterangan' => $request->input('keterangan'),
                'ttd' => $request->input('ttd'),
            ]);

            Log::create([
                'user_id' => $user->user_id,
                'absensi_id' => $absen->id,
                'status' => 'masuk dinas luar',
                'is_success' => true,
                'time' => $now->format('H:i:s'),
            ]);

            return $absen;
        });
    }

    public function pulang(Request $request, $user)
    {
        $now = Carbon::now();
        $tanggal = $now->toDateString();

        return DB::transaction(function () use ($request, $user, $now, $tanggal) {
            $absensi = Absensi::where('user_id', $user->user_id)
                ->whereDate('tgl_masuk', $tanggal)
                ->where('keterangan_masuk', 'dinas luar')
                ->lockForUpdate()
                ->first();

            if (!$absensi) {
                abort(403, 'Belum absen masuk dinas luar hari ini');
            }

            if ($absensi->jam_pulang) {
                abort(403, 'Sudah absen pulang dinas luar hari ini');
            }

            $path = $request->file('photo_pulang')->store('absensi', 'public');

            $absensi->update([
                'jam_pulang' => $now->format('H:i:s'),
                'tgl_pulang' => $tanggal,
                'keterangan_pulang' => 'dinas luar',
                'photo_keluar' => $path,
                'catatan_pulang' => $request->input('keterangan'),
                'ttd_pulang' => $request->input('ttd'),
            ]);

            Log::create([
                'user_id' => $user->user_id,
                'absensi_id' => $absensi->id,
                'status' => 'pulang dinas luar',
                'is_success' => true,
                'time' => $now->format('H:i:s'),
            ]);

            return $absensi;
        });
    }
}
