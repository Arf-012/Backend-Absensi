<?php

namespace App\Http\Controllers\API\Absensi;

use App\Http\Controllers\Controller;
use App\Services\DinasLuarService;
use Illuminate\Http\Request;

class DinasLuarController extends Controller
{
    public function __construct(private DinasLuarService $dinasLuarService)
    {
    }

    public function masuk(Request $request)
    {
        $request->validate([
            'photo_masuk' => 'required|image|max:10240',
            'keterangan' => 'required|string|max:255',
            'ttd' => 'required|string',
        ]);

        $absen = $this->dinasLuarService->masuk($request, auth()->user());

        return response()->json([
            'message' => 'Absen masuk dinas luar berhasil',
            'data' => $absen,
        ]);
    }

    public function pulang(Request $request)
    {
        $request->validate([
            'photo_pulang' => 'required|image|max:10240',
            'keterangan' => 'required|string|max:255',
            'ttd' => 'required|string',
        ]);

        $absen = $this->dinasLuarService->pulang($request, auth()->user());

        return response()->json([
            'message' => 'Absen pulang dinas luar berhasil',
            'data' => $absen,
        ]);
    }
}
