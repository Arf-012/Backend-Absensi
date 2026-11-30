<?php

namespace App\Http\Controllers\API\Laporan;

use App\Exports\LaporanHarianTuExport;
use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\LaporanHarianTu;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanHarianTuController extends Controller
{
    private const CATEGORIES = [
        'Tata usaha',
        'bendahara',
        'perpustakaan',
        'operator dapodik',
        'workshop rpl',
        'workshop dkv',
        'workshop lpb',
        'workshop tkj',
        'workshop toi',
        'lainnya',
    ];

    private const STATUSES = ['selesai', 'dalam pengerjaan', 'lainnya'];

    public function status(): JsonResponse
    {
        $user = $this->tuUser();
        $today = Carbon::today()->toDateString();

        $report = LaporanHarianTu::where('user_id', $user->user_id)
            ->whereDate('tanggal', $today)
            ->first();

        $attendanceCompleted = Absensi::where('user_id', $user->user_id)
            ->whereDate('tgl_pulang', $today)
            ->whereNotNull('jam_pulang')
            ->whereIn('keterangan_masuk', ['hadir', 'dinas luar'])
            ->exists();

        return response()->json([
            'tanggal' => $today,
            'presensi_pulang_selesai' => $attendanceCompleted,
            'sudah_mengisi_laporan' => $report !== null,
            'dapat_mengisi_laporan' => $attendanceCompleted && $report === null,
            'data' => $report,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->tuUser();

        $validator = Validator::make($request->all(), [
            'lama_menit' => ['required', 'integer', 'min:1', 'max:1440'],
            'kategori' => ['required', 'string', Rule::in(self::CATEGORIES)],
            'kategori_lainnya' => ['required_if:kategori,lainnya', 'nullable', 'string', 'max:255'],
            'uraian_pekerjaan' => ['required', 'string', 'max:10000'],
            'status_pekerjaan' => ['required', 'string', Rule::in(self::STATUSES)],
            'status_lainnya' => ['required_if:status_pekerjaan,lainnya', 'nullable', 'string', 'max:255'],
            'dokumentasi_foto' => ['nullable', 'required_without:dokumentasi_link', 'image', 'max:10240'],
            'dokumentasi_link' => ['nullable', 'required_without:dokumentasi_foto', 'url', 'max:2048'],
        ]);

        $validator->after(function ($validator) use ($request) {
            if ($request->hasFile('dokumentasi_foto') && filled($request->input('dokumentasi_link'))) {
                $validator->errors()->add('dokumentasi_foto', 'Pilih foto atau link dokumentasi, bukan keduanya.');
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Data laporan harian tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $today = Carbon::today();
        $photoPath = null;

        $report = DB::transaction(function () use ($request, $user, $today, &$photoPath) {
            $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->first();

            $attendance = Absensi::where('user_id', $user->user_id)
                ->whereDate('tgl_pulang', $today->toDateString())
                ->whereNotNull('jam_pulang')
                ->whereIn('keterangan_masuk', ['hadir', 'dinas luar'])
                ->lockForUpdate()
                ->first();

            if (!$attendance) {
                abort(403, 'Laporan harian hanya dapat diisi setelah presensi pulang selesai hari ini.');
            }

            if (LaporanHarianTu::where('user_id', $user->user_id)
                ->whereDate('tanggal', $today->toDateString())
                ->exists()) {
                abort(409, 'Laporan harian hari ini sudah pernah diisi.');
            }

            if ($request->hasFile('dokumentasi_foto')) {
                $photoPath = $request->file('dokumentasi_foto')->store('laporan-tu', 'public');
            }

            return LaporanHarianTu::create([
                'user_id' => $user->user_id,
                'absensi_id' => $attendance->id,
                'tanggal' => $today->toDateString(),
                'lama_menit' => $request->integer('lama_menit'),
                'kategori' => $request->input('kategori'),
                'kategori_lainnya' => $request->input('kategori_lainnya'),
                'uraian_pekerjaan' => $request->input('uraian_pekerjaan'),
                'status_pekerjaan' => $request->input('status_pekerjaan'),
                'status_lainnya' => $request->input('status_lainnya'),
                'dokumentasi_foto' => $photoPath,
                'dokumentasi_link' => $request->input('dokumentasi_link'),
            ]);
        });

        return response()->json([
            'message' => 'Laporan harian berhasil disimpan.',
            'data' => $report,
        ], 201);
    }

    public function export(Request $request, LaporanHarianTuExport $export): StreamedResponse
    {
        $user = $this->tuUser();

        $validated = $request->validate([
            'bulan' => ['required', 'integer', 'between:1,12'],
            'tahun' => ['required', 'integer', 'between:2000,2100'],
        ]);

        return $export->download($user, (int) $validated['bulan'], (int) $validated['tahun']);
    }

    private function tuUser(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->role === 'tata-usaha', 403, 'Fitur laporan harian ini khusus role tata-usaha.');

        return $user;
    }
}
