<?php

namespace App\Exports;

use App\Services\GuruKehadiranReportService;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

class GuruKehadiranTemplateExport implements FromArray, WithEvents, WithTitle, ShouldAutoSize
{
    public function __construct(private Carbon $start, private Carbon $end)
    {
    }

    public function title(): string
    {
        return 'Rekap Presensi Guru';
    }

    public function array(): array
    {
        return [];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event) {
            $this->render($event->sheet->getDelegate());
        }];
    }

    private function render(Worksheet $sheet): void
    {
        $report = app(GuruKehadiranReportService::class)->buildGrid($this->start, $this->end);
        $dates = array_values($report['dates']);
        $teachers = $report['teachers'];
        $summary = $report['summary'];
        $dateCount = count($dates);
        $firstDate = $dates[0] ?? $this->start;
        $lastDate = $dates[count($dates) - 1] ?? $this->end;
        $months = [1 => 'JANUARI', 2 => 'FEBRUARI', 3 => 'MARET', 4 => 'APRIL', 5 => 'MEI', 6 => 'JUNI', 7 => 'JULI', 8 => 'AGUSTUS', 9 => 'SEPTEMBER', 10 => 'OKTOBER', 11 => 'NOVEMBER', 12 => 'DESEMBER'];
        $monthName = ($months[$firstDate->month] ?? strtoupper($firstDate->format('F'))) . ' ' . $firstDate->year;
        $summaryHeaders = ['H', 'DL', 'S', 'I', 'A', 'Freq', 'Menit', '% Hadir'];
        $summaryStart = 4 + $dateCount;
        $lastColumn = $summaryStart + count($summaryHeaders) - 1;
        $lastColumnLetter = Coordinate::stringFromColumnIndex($lastColumn);

        $sheet->setCellValue('A1', 'REKAP PRESENSI GURU');
        $sheet->setCellValue('A2', 'SMK PLUS PELITA NUSANTARA');
        $sheet->setCellValue('A3', 'TAHUN AJARAN 2026/2027');
        $sheet->setCellValue('A4', 'REKAP PRESENSI GURU');
        $sheet->setCellValue('A5', 'Periode ' . $firstDate->format('d') . '–' . $lastDate->format('d') . ' ' . $monthName . ' | TA 2026/2027');
        $sheet->setCellValue('A6', 'Batas Jam Masuk (WIB): 07:30');
        $sheet->setCellValue('A7', 'Baris Data: [M] Jam Masuk (HH:MM) | [P] Jam Pulang (HH:MM) | [St] Status & Menit Telat');
        $sheet->setCellValue('A8', 'Status: H = Hadir Tepat | T(Xm) = Terlambat X Menit | DL = Dinas Luar (Hadir) | S = Sakit | I = Izin | A = Alpa | Hari opsional tanpa absensi dikosongkan');
        $sheet->setCellValue('A9', 'No');
        $sheet->setCellValue('B9', 'Nama Guru / Staff');
        $sheet->setCellValue('C9', 'Ket');

        foreach ($dates as $index => $date) {
            $column = Coordinate::stringFromColumnIndex(4 + $index);
            $dayLabels = [1 => 'SEN', 2 => 'SEL', 3 => 'RAB', 4 => 'KAM', 5 => 'JUM', 6 => 'SAB'];
            $sheet->setCellValue($column . '9', $dayLabels[$date->dayOfWeekIso]);
            $sheet->setCellValue($column . '10', $date->day);
        }

        foreach ($summaryHeaders as $index => $header) {
            $column = Coordinate::stringFromColumnIndex($summaryStart + $index);
            $sheet->setCellValue($column . '9', $header);
        }

        $row = 11;
        foreach ($teachers as $index => $teacher) {
            $sum = $summary[$index] ?? [];
            $sheet->setCellValue('A' . $row, $index + 1);
            $sheet->setCellValue('B' . $row, $teacher['name']);
            $sheet->setCellValue('C' . $row, 'M');

            foreach ($dates as $dateIndex => $date) {
                $column = Coordinate::stringFromColumnIndex(4 + $dateIndex);
                $day = $teacher['days'][$date->toDateString()] ?? ['in' => '', 'out' => '', 'status' => ''];
                $sheet->setCellValue($column . $row, $day['in']);
                $sheet->setCellValue($column . ($row + 1), $day['out']);
                $sheet->setCellValue($column . ($row + 2), $day['status']);
            }

            $values = [$sum['H'] ?? 0, $sum['DL'] ?? 0, $sum['S'] ?? 0, $sum['I'] ?? 0, $sum['A'] ?? 0, $sum['Freq'] ?? 0, $sum['Menit'] ?? 0, min(100, $sum['% Hadir'] ?? 0) . '%'];
            foreach ($values as $summaryIndex => $value) {
                $column = Coordinate::stringFromColumnIndex($summaryStart + $summaryIndex);
                $sheet->setCellValue($column . $row, $value);
            }

            $sheet->setCellValue('C' . ($row + 1), 'P');
            $sheet->setCellValue('C' . ($row + 2), 'St');
            $sheet->mergeCells('A' . $row . ':A' . ($row + 2));
            $sheet->mergeCells('B' . $row . ':B' . ($row + 2));
            for ($summaryIndex = 0; $summaryIndex < count($summaryHeaders); $summaryIndex++) {
                $summaryColumn = Coordinate::stringFromColumnIndex($summaryStart + $summaryIndex);
                $sheet->mergeCells($summaryColumn . $row . ':' . $summaryColumn . ($row + 2));
            }
            $row += 3;
        }

        $sheet->mergeCells('A1:' . $lastColumnLetter . '1');
        $sheet->mergeCells('A2:' . $lastColumnLetter . '2');
        $sheet->mergeCells('A3:' . $lastColumnLetter . '3');
        $sheet->mergeCells('A4:' . $lastColumnLetter . '4');
        $sheet->mergeCells('A5:' . $lastColumnLetter . '5');
        $sheet->mergeCells('A6:' . $lastColumnLetter . '6');
        $sheet->mergeCells('A7:' . $lastColumnLetter . '7');
        $sheet->mergeCells('A8:' . $lastColumnLetter . '8');
        $sheet->freezePane('D11');
        $sheet->getDefaultRowDimension()->setRowHeight(18);
        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(38);
        $sheet->getColumnDimension('C')->setWidth(7);
        for ($index = 4; $index <= $lastColumn; $index++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setWidth(11);
        }

        $sheet->getStyle('A1:' . $lastColumnLetter . ($row - 1))->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('A1:' . $lastColumnLetter . '10')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A9:' . $lastColumnLetter . ($row - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle('A11:' . $lastColumnLetter . ($row - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('B11:B' . ($row - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle('A9:' . $lastColumnLetter . '10')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('D9EAF7');
        $sheet->getStyle('A1:' . $lastColumnLetter . '8')->getFont()->setBold(true);
        $sheet->getStyle('A1:' . $lastColumnLetter . '5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A9:' . $lastColumnLetter . '10')->getFont()->setBold(true);
        $sheet->getPageSetup()->setOrientation('landscape')->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageMargins()->setTop(0.25)->setBottom(0.25)->setLeft(0.2)->setRight(0.2);
        $sheet->setAutoFilter('A9:' . $lastColumnLetter . ($row - 1));
        $sheet->getPageSetup()->setPrintArea('A1:' . $lastColumnLetter . ($row - 1));
    }
}
