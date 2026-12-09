<?php

namespace App\Exports;

use App\Services\GuruKehadiranReportService;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class GuruKehadiranReportExport implements WithMultipleSheets
{
    public function __construct(private Carbon $start, private Carbon $end)
    {
    }

    public function sheets(): array
    {
        $report = app(GuruKehadiranReportService::class)->build($this->start, $this->end);

        return [
            new GuruKehadiranSummarySheet($report['summary'], 'Ringkasan'),
            new GuruKehadiranDetailSheet($report['detail'], 'Detail Harian'),
        ];
    }
}
