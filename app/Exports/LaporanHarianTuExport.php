<?php

namespace App\Exports;

use App\Models\LaporanHarianTu;
use App\Models\User;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanHarianTuExport
{
    private const TEMPLATE = 'excel-templates/Format laporan Karyawan.xlsx';
    private const FIRST_DATA_ROW = 9;
    private const TEMPLATE_DATA_ROWS = 30;

    public function download(User $user, int $month, int $year): StreamedResponse
    {
        $spreadsheet = $this->buildSpreadsheet($user, $month, $year);
        $filename = sprintf('laporan-harian-tu-%04d-%02d.xlsx', $year, $month);

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function buildSpreadsheet(User $user, int $month, int $year): Spreadsheet
    {
        $path = resource_path(self::TEMPLATE);
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheetByName('Identitas Laporan') ?? $spreadsheet->getActiveSheet();

        $periodStart = Carbon::create($year, $month, 1)->startOfDay();
        $daysInMonth = $periodStart->daysInMonth;
        $this->resizeDetailRows($sheet, $daysInMonth);

        $reports = LaporanHarianTu::where('user_id', $user->user_id)
            ->whereBetween('tanggal', [$periodStart->toDateString(), $periodStart->copy()->endOfMonth()->toDateString()])
            ->get()
            ->keyBy(fn (LaporanHarianTu $report) => $report->tanggal->format('Y-m-d'));

        for ($dayOfMonth = 1; $dayOfMonth <= $daysInMonth; $dayOfMonth++) {
            $row = self::FIRST_DATA_ROW + $dayOfMonth - 1;
            $date = $periodStart->copy()->day($dayOfMonth);

            $sheet->setCellValue("A{$row}", $dayOfMonth);
            $sheet->setCellValue("B{$row}", $date->locale('id')->translatedFormat('l, d F Y'));

            $report = $reports->get($date->toDateString());
            if (!$report) {
                continue;
            }

            $category = $report->kategori === 'lainnya'
                ? $report->kategori_lainnya
                : $report->kategori;
            $status = $report->status_pekerjaan === 'lainnya'
                ? $report->status_lainnya
                : $report->status_pekerjaan;

            $sheet->setCellValue("D{$row}", $report->lama_menit . ' menit');
            $sheet->setCellValue("F{$row}", $category);
            $sheet->setCellValue("H{$row}", $report->uraian_pekerjaan);
            $sheet->setCellValue("J{$row}", $status);

            $documentationUrl = $report->dokumentasi_link ?: $report->dokumentasi_foto_url;
            if ($documentationUrl) {
                $cell = $sheet->getCell("L{$row}");
                $cell->setValue('Lihat dokumentasi');
                $cell->getHyperlink()->setUrl($documentationUrl);
            }
        }

        return $spreadsheet;
    }

    private function resizeDetailRows(Worksheet $sheet, int $daysInMonth): void
    {
        $additionalRows = max(0, $daysInMonth - self::TEMPLATE_DATA_ROWS);
        if ($additionalRows > 0) {
            $insertAt = self::FIRST_DATA_ROW + self::TEMPLATE_DATA_ROWS;
            $sheet->insertNewRowBefore($insertAt, $additionalRows);

            for ($row = $insertAt; $row < $insertAt + $additionalRows; $row++) {
                $sheet->duplicateStyle($sheet->getStyle('A38:M38'), "A{$row}:M{$row}");
                $sourceHeight = $sheet->getRowDimension(38)->getRowHeight();
                if ($sourceHeight >= 0) {
                    $sheet->getRowDimension($row)->setRowHeight($sourceHeight);
                }

                foreach (['B:C', 'D:E', 'F:G', 'H:I', 'J:K', 'L:M'] as $columns) {
                    [$start, $end] = explode(':', $columns);
                    $sheet->mergeCells("{$start}{$row}:{$end}{$row}");
                }
            }
        } elseif ($daysInMonth < self::TEMPLATE_DATA_ROWS) {
            $firstUnusedRow = self::FIRST_DATA_ROW + $daysInMonth;
            $sheet->removeRow($firstUnusedRow, self::TEMPLATE_DATA_ROWS - $daysInMonth);
        }
    }
}
