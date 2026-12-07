<?php

namespace App\Exports;

use App\Models\LaporanTataUsaha;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LaporanTataUsahaExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
{
    protected $month;
    protected $year;

    public function __construct($month, $year)
    {
        $this->month = $month;
        $this->year = $year;
    }

    public function collection()
    {
        return LaporanTataUsaha::with('user')
            ->whereMonth('waktu_pelaksanaan', $this->month)
            ->whereYear('waktu_pelaksanaan', $this->year)
            ->get();
    }

    public function headings(): array
    {
        return [
            'NO',
            'NAMA KARYAWAN',
            'TANGGAL',
            'LAMA WAKTU MENYELESAIKAN PEKERJAAN',
            'KATEGORI PEKERJAAN',
            'URAIAN PEKERJAAN',
            'STATUS PEKERJAAN',
            'DOKUMENTASI'
        ];
    }

    public function map($laporan): array
    {
        static $no = 1;
        return [
            $no++,
            $laporan->user ? $laporan->user->name : '-',
            \Carbon\Carbon::parse($laporan->waktu_pelaksanaan)->format('d-m-Y'),
            $laporan->lama_waktu_menyelesaikan_pekerjaan,
            $laporan->kategori_pekerjaan,
            $laporan->uraian_pekerjaan,
            $laporan->status_pekerjaan,
            $laporan->dokumentasi ? url('storage/' . $laporan->dokumentasi) : '-'
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
