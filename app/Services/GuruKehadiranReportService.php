<?php

namespace App\Services;

use App\Models\Absensi;
use App\Models\JadwalGuru;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

class GuruKehadiranReportService
{
    private const DAY_NAMES = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    public function build(Carbon $start, Carbon $end): array
    {
        $grid = $this->buildGrid($start, $end);
        $detail = collect();

        foreach ($grid['teachers'] as $teacher) {
            foreach ($grid['dates'] as $dateKey => $date) {
                $day = $teacher['days'][$dateKey];
                if (!$day['required'] && !$day['attendance']) {
                    continue;
                }

                $detail->push([
                    'Tanggal' => $date->format('d-m-Y'),
                    'Hari' => self::DAY_NAMES[$date->dayOfWeekIso],
                    'Nama Guru' => $teacher['name'],
                    'Kode Guru' => $teacher['code'],
                    'Jadwal' => $day['required'] ? 'Wajib' : 'Opsional / Tidak terjadwal',
                    'Status' => $day['status'],
                    'Jam Masuk' => $day['in'] ?: '-',
                    'Keterangan' => $day['attendance']?->keterangan ?? '-',
                ]);
            }
        }

        return ['detail' => $detail, 'summary' => collect($grid['summary'])];
    }

    /**
     * Struktur data yang dipakai oleh template Excel.
     * Hari tanpa jadwal dan tanpa absensi sengaja dikosongkan.
     */
    public function buildGrid(Carbon $start, Carbon $end): array
    {
        $end = $end->greaterThan(now()) ? now()->copy()->startOfDay() : $end->copy()->startOfDay();
        $start = $start->copy()->startOfDay();

        if ($start->greaterThan($end)) {
            return ['dates' => [], 'teachers' => [], 'summary' => []];
        }

        $dates = [];
        foreach (CarbonPeriod::create($start, $end) as $date) {
            $date = Carbon::instance($date);
            if ($date->dayOfWeekIso <= 6) {
                $dates[$date->toDateString()] = $date;
            }
        }

        $schedules = JadwalGuru::with('hari')->orderBy('id')->get();
        $codes = $schedules->pluck('kode_guru')->filter()->map(fn ($value) => (string) $value)->unique();
        $users = User::whereIn('no_induk', $codes)->get();
        $usersByCode = $users->keyBy(fn ($user) => (string) $user->no_induk);

        $absences = Absensi::whereBetween('tgl_masuk', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->groupBy(fn ($absence) => (string) $absence->user_id . '|' . Carbon::parse($absence->tgl_masuk)->toDateString());

        $absenceUserIds = $absences->flatten()->pluck('user_id')->filter()->map(fn ($value) => (string) $value)->unique();
        $absenceUsers = User::whereIn('user_id', $absenceUserIds)->get()->keyBy(fn ($user) => (string) $user->user_id);
        $allUsers = $users->merge($absenceUsers)->keyBy(fn ($user) => (string) $user->user_id);

        $teachers = [];
        $scheduleByDay = [];
        foreach ($schedules as $schedule) {
            $dayName = strtolower((string) ($schedule->hari?->hari ?? ''));
            $user = $usersByCode->get((string) $schedule->kode_guru);
            $identity = $user?->user_id
                ? 'user:' . $user->user_id
                : 'schedule:' . $schedule->kode_guru . ':' . $schedule->nama_guru;

            if (!isset($teachers[$identity])) {
                $teachers[$identity] = [
                    'name' => $user?->name ?? $schedule->nama_guru,
                    'code' => (string) $schedule->kode_guru,
                    'days' => [],
                ];
            }

            $scheduleByDay[$dayName][$identity] = $schedule;
        }

        // Guru yang tidak memiliki jadwal tetapi melakukan absensi tetap tampil sebagai opsional.
        foreach ($absenceUsers as $user) {
            $identity = 'user:' . $user->user_id;
            if (!isset($teachers[$identity])) {
                $teachers[$identity] = [
                    'name' => $user->name,
                    'code' => (string) $user->no_induk,
                    'days' => [],
                ];
            }
        }

        $summary = [];
        foreach ($teachers as $identity => &$teacher) {
            $summary[$identity] = [
                'Nama Guru' => $teacher['name'],
                'Kode Guru' => $teacher['code'],
                'H' => 0,
                'DL' => 0,
                'S' => 0,
                'I' => 0,
                'A' => 0,
                'Freq' => 0,
                'Menit' => 0,
                '% Hadir' => 0,
                '_wajib' => 0,
                '_hadir_wajib' => 0,
            ];

            foreach ($dates as $dateKey => $date) {
                $dayName = strtolower(self::DAY_NAMES[$date->dayOfWeekIso]);
                $schedule = $scheduleByDay[$dayName][$identity] ?? null;
                $attendance = $this->attendanceFor($absences, $this->identityUserId($identity), $dateKey);
                $required = $schedule !== null;

                if ($required) {
                    $summary[$identity]['_wajib']++;
                    $day = $this->requiredDay($attendance);
                    $this->countSummary($summary[$identity], $day);
                    if (in_array($day['status'], ['H', 'DL']) || str_starts_with($day['status'], 'T(')) {
                        $summary[$identity]['_hadir_wajib']++;
                    }
                } elseif ($attendance) {
                    // Absensi pada hari yang tidak wajib tetap dihitung sebagai H,
                    // tetapi tidak menambah denominator persentase.
                    $day = $this->optionalDay($attendance);
                    $this->countSummary($summary[$identity], $day);
                } else {
                    $day = $this->emptyDay();
                }

                $teacher['days'][$dateKey] = $day;
            }

            $required = $summary[$identity]['_wajib'];
            $summary[$identity]['% Hadir'] = $required > 0
                ? min(100, round(($summary[$identity]['_hadir_wajib'] / $required) * 100, 2))
                : 0;
            unset($summary[$identity]['_wajib'], $summary[$identity]['_hadir_wajib']);
        }
        unset($teacher);

        return [
            'dates' => $dates,
            'teachers' => array_values($teachers),
            'summary' => array_values($summary),
        ];
    }

    private function attendanceFor(Collection $absences, string $userId, string $date): ?Absensi
    {
        if ($userId === '') {
            return null;
        }

        return $absences->get($userId . '|' . $date)?->first();
    }

    private function requiredDay(?Absensi $attendance): array
    {
        if (!$attendance) {
            return $this->emptyDay('A');
        }

        $status = strtolower((string) $attendance->keterangan_masuk);
        if ($status === 'dinas luar') {
            return $this->day('DL', $attendance);
        }
        if ($status === 'sakit') {
            return $this->day('S', $attendance);
        }
        if ($status === 'izin') {
            return $this->day('I', $attendance);
        }
        if ($status === 'cuti' || $status === 'tidak hadir') {
            return $this->day($status === 'cuti' ? 'C' : 'A', $attendance);
        }

        $late = $this->lateMinutes($attendance->jam_masuk);
        return $this->day($late > 0 ? 'T(' . $late . 'm)' : 'H', $attendance, $late);
    }

    private function optionalDay(Absensi $attendance): array
    {
        return $this->day('H', $attendance, 0, false);
    }

    private function emptyDay(string $status = ''): array
    {
        return ['status' => $status, 'in' => '', 'out' => '', 'late' => 0, 'attendance' => null, 'required' => $status !== ''];
    }

    private function day(string $status, Absensi $attendance, int $late = 0, bool $required = true): array
    {
        return [
            'status' => $status,
            'in' => $attendance->jam_masuk ? substr((string) $attendance->jam_masuk, 0, 5) : '',
            'out' => $attendance->jam_pulang ? substr((string) $attendance->jam_pulang, 0, 5) : '',
            'late' => $late,
            'attendance' => $attendance,
            'required' => $required,
        ];
    }

    private function countSummary(array &$summary, array $day): void
    {
        $status = $day['status'];
        $summary['H'] += in_array($status, ['H']) || str_starts_with($status, 'T(') ? 1 : 0;
        $summary['DL'] += $status === 'DL' ? 1 : 0;
        $summary['S'] += $status === 'S' ? 1 : 0;
        $summary['I'] += $status === 'I' ? 1 : 0;
        $summary['A'] += $status === 'A' ? 1 : 0;
        $summary['Freq'] += $day['late'] > 0 ? 1 : 0;
        $summary['Menit'] += $day['late'];
    }

    private function lateMinutes(?string $time): int
    {
        if (!$time) {
            return 0;
        }

        [$hour, $minute] = array_map('intval', explode(':', substr($time, 0, 5)));
        return max(0, (($hour * 60) + $minute) - (7 * 60 + 30));
    }
    private function identityUserId(string $identity): string
    {
        return str_starts_with($identity, 'user:') ? substr($identity, 5) : '';
    }
}
