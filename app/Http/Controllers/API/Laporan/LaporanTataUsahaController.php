<?php

namespace App\Http\Controllers\API\Laporan;

use App\Http\Controllers\Controller;
use App\Models\LaporanTataUsaha;
use App\Exports\LaporanTataUsahaExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class LaporanTataUsahaController extends Controller
{
    public function store(Request $request)
    {
        // 1. Validasi role tata-usaha
        if (Auth::user()->role !== 'tata-usaha') {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya role tata-usaha yang dapat menambahkan laporan ini.'
            ], 403);
        }

        // 2. Validasi input
        $validator = Validator::make($request->all(), [
            'lama_waktu_menyelesaikan_pekerjaan' => 'required|string|max:255',
            'kategori_pekerjaan' => 'required|in:tata usaha,bendahara,perpustakaan,operator dapodik,ws rpl,ws lpb,ws tkj,ws toi,ws dkv',
            'uraian_pekerjaan' => 'required|string|max:255',
            'status_pekerjaan' => 'required|in:Sedang dikerjakan,Selesai',
            'dokumentasi' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            // 3. Handle upload foto
            $fotoPath = null;
            if ($request->hasFile('dokumentasi')) {
                $file = $request->file('dokumentasi');
                $filename = time() . '_' . $file->getClientOriginalName();
                $fotoPath = $file->storeAs('laporan_tata_usaha', $filename, 'public');
            }

            // 4. Simpan ke database
            $laporan = LaporanTataUsaha::create([
                'user_id' => Auth::id(),
                'lama_waktu_menyelesaikan_pekerjaan' => $request->lama_waktu_menyelesaikan_pekerjaan,
                'kategori_pekerjaan' => $request->kategori_pekerjaan,
                'uraian_pekerjaan' => $request->uraian_pekerjaan,
                'status_pekerjaan' => $request->status_pekerjaan,
                'dokumentasi' => $fotoPath ?? null,
                'waktu_pelaksanaan' => now(),
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Laporan berhasil ditambahkan.',
                'data' => $laporan
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan saat menyimpan laporan.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function export(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        $month = $request->month;
        $year = $request->year;

        $fileName = 'Laporan_Tata_Usaha_' . $month . '_' . $year . '.xlsx';

        return Excel::download(new LaporanTataUsahaExport($month, $year), $fileName);
    }
}
