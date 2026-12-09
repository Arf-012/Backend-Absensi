<?php

namespace Database\Seeders;

use App\Models\Hari;
use App\Models\JadwalGuru;
use Illuminate\Database\Seeder;
use PhpOffice\PhpSpreadsheet\IOFactory;

class JadwalGuruSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('Daftar Guru yang seharusnya Hadir TA.2026-2027 Rev 27-10-2026.xlsx');

        if (!is_readable($path)) {
            $this->command?->warn('File jadwal guru tidak ditemukan, seed jadwal dilewati.');
            return;
        }

        $sheet = IOFactory::load($path)->getActiveSheet();
        $columns = [
            'B' => 'SENIN',
            'D' => 'SELASA',
            'F' => 'RABU',
            'H' => 'KAMIS',
            'J' => 'JUMAT',
            'L' => 'SABTU',
        ];

        foreach ($columns as $nameColumn => $dayName) {
            $codeColumn = chr(ord($nameColumn) + 1);
            $hari = Hari::whereRaw('LOWER(hari) = ?', [strtolower($dayName)])->first();

            if (!$hari) {
                continue;
            }

            for ($row = 7; $row <= $sheet->getHighestRow(); $row++) {
                $name = trim((string) $sheet->getCell($nameColumn . $row)->getValue());
                $code = trim((string) $sheet->getCell($codeColumn . $row)->getValue());

                if ($name === '' || $code === '') {
                    continue;
                }

                JadwalGuru::firstOrCreate([
                    'nama_guru' => $name,
                    'kode_guru' => $code,
                    'hari_id' => $hari->id,
                ]);
            }
        }
    }
}
