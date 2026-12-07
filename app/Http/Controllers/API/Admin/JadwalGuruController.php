<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\JadwalGuru;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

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
            'kode_guru' => 'required|string|unique:jadwal_gurus,kode_guru',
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

    public function update(Request $request, $id)
    {
        $jadwal = JadwalGuru::findOrFail($id);
        
        $validator = Validator::make($request->all(), [
            'nama_guru' => 'string',
            'kode_guru' => 'string|unique:jadwal_gurus,kode_guru,' . $id,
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
