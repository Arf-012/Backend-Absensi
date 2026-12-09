<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hari;
use App\Models\JadwalGuru;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;

class JadwalGuruController extends Controller
{
    public function index()
    {
        return response()->json([
            'status' => 'success',
            'data' => JadwalGuru::with('hari')->get()
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama_guru' => 'required|string',
            'kode_guru' => 'required|string|max:50',
            'hari_id' => 'required|exists:haris,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $jadwal = JadwalGuru::create($request->all());

        return response()->json([
            'status' => 'success',
            'data' => $jadwal
        ], 201);
    }

    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
            'replace' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        try {
            $spreadsheet = IOFactory::load($request->file('file')->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $dayColumns = [
                'B' => ['code' => 'C', 'name' => 'SENIN'],
                'D' => ['code' => 'E', 'name' => 'SELASA'],
                'F' => ['code' => 'G', 'name' => 'RABU'],
                'H' => ['code' => 'I', 'name' => 'KAMIS'],
                'J' => ['code' => 'K', 'name' => 'JUMAT'],
                'L' => ['code' => 'M', 'name' => 'SABTU'],
            ];
            $highestRow = $sheet->getHighestRow();
            $created = 0;
            $skipped = 0;
            $errors = [];
            $seen = [];

            DB::transaction(function () use ($request, $sheet, $dayColumns, $highestRow, &$created, &$skipped, &$errors, &$seen) {
                if ($request->boolean('replace')) {
                    JadwalGuru::query()->delete();
                }

                foreach ($dayColumns as $nameColumn => $day) {
                    $hari = Hari::whereRaw('LOWER(hari) = ?', [strtolower($day['name'])])->first();
                    if (!$hari) {
                        $errors[] = "Data hari {$day['name']} tidak ditemukan.";
                        continue;
                    }

                    for ($row = 7; $row <= $highestRow; $row++) {
                        $name = trim((string) $sheet->getCell($nameColumn . $row)->getValue());
                        $code = trim((string) $sheet->getCell($day['code'] . $row)->getValue());

                        if ($name === '' && $code === '') {
                            continue;
                        }
                        if ($name === '' || $code === '') {
                            $errors[] = "Baris {$row}, {$day['name']}: nama guru dan kode guru harus diisi.";
                            continue;
                        }

                        $key = $hari->id . '|' . $code;
                        if (isset($seen[$key])) {
                            $skipped++;
                            continue;
                        }
                        $seen[$key] = true;

                        $jadwal = JadwalGuru::firstOrCreate(
                            ['hari_id' => $hari->id, 'kode_guru' => $code],
                            ['nama_guru' => $name]
                        );

                        if ($jadwal->wasRecentlyCreated) {
                            $created++;
                        } else {
                            // Nama dari template terbaru menjadi sumber data terbaru.
                            $jadwal->update(['nama_guru' => $name]);
                            $skipped++;
                        }
                    }
                }
            });

            return response()->json([
                'status' => 'success',
                'message' => 'Jadwal guru berhasil diimport.',
                'data' => [
                    'created' => $created,
                    'skipped_or_updated' => $skipped,
                    'errors' => $errors,
                    'total' => JadwalGuru::count(),
                ],
            ]);
        } catch (\Throwable $exception) {
            return response()->json([
                'status' => 'error',
                'message' => 'File jadwal guru tidak dapat diproses.',
                'error' => $exception->getMessage(),
            ], 422);
        }
    }

    public function update(Request $request, $id)
    {
        $jadwal = JadwalGuru::findOrFail($id);
        
        $validator = Validator::make($request->all(), [
            'nama_guru' => 'string',
            'kode_guru' => 'string|max:50',
            'hari_id' => 'exists:haris,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $jadwal->update($request->all());

        return response()->json([
            'status' => 'success',
            'data' => $jadwal
        ]);
    }

    public function destroy($id)
    {
        $jadwal = JadwalGuru::findOrFail($id);
        $jadwal->delete();

        return response()->json(['status' => 'success', 'message' => 'Data deleted successfully']);
    }
}
