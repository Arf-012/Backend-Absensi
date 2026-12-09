<?php

namespace App\Http\Controllers\API\Admin;

use App\Exports\GuruKehadiranTemplateExport;
use App\Http\Controllers\Controller;
use App\Services\GuruKehadiranReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;

class GuruKehadiranReportController extends Controller
{
    public function __construct(private GuruKehadiranReportService $reportService)
    {
    }

    public function preview(Request $request)
    {
        [$start, $end] = $this->range($request);
        $report = $this->reportService->build($start, $end);

        return response()->json([
            'status' => 'success',
            'periode' => ['mulai' => $start->toDateString(), 'selesai' => $end->toDateString()],
            'data' => [
                'ringkasan' => $report['summary'],
                'detail' => $report['detail'],
            ],
        ]);
    }

    public function export(Request $request)
    {
        [$start, $end] = $this->range($request);
        $type = $request->input('type', 'monthly');
        $filename = 'rekap-kehadiran-guru-' . $type . '-' . $start->format('Ymd') . '-' . $end->format('Ymd') . '.xlsx';

        return Excel::download(new GuruKehadiranTemplateExport($start, $end), $filename);
    }

    private function range(Request $request): array
    {
        $type = $request->input('type', 'monthly');
        $rules = ['type' => 'nullable|in:daily,weekly,monthly'];

        if ($type === 'daily') {
            $rules['date'] = 'required|date';
        } elseif ($type === 'weekly') {
            $rules['start_date'] = 'required|date';
            $rules['end_date'] = 'required|date|after_or_equal:start_date';
        } else {
            $rules['month'] = 'required|integer|between:1,12';
            $rules['year'] = 'required|integer|min:2000|max:2100';
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            abort(response()->json(['status' => 'error', 'errors' => $validator->errors()], 422));
        }

        return match ($type) {
            'daily' => [Carbon::parse($request->date)->startOfDay(), Carbon::parse($request->date)->startOfDay()],
            'weekly' => [Carbon::parse($request->start_date)->startOfDay(), Carbon::parse($request->end_date)->startOfDay()],
            default => [Carbon::create($request->year, $request->month, 1)->startOfDay(), Carbon::create($request->year, $request->month, 1)->endOfMonth()->startOfDay()],
        };
    }
}
