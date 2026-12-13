<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerateReportRequest;
use App\Services\ReportService;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $service
    ) {}

    // ──────────────────────────────────────────────────────────────────────────
    //  GET /reports
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Show the report form and, once a report type is chosen, the report.
     */
    public function index(GenerateReportRequest $request): View
    {
        $input  = $request->validated();
        $report = ! empty($input['type']) ? $this->service->generate($input) : null;

        return view('reports', [
            'input'          => $input,
            'report'         => $report,
            'reportTypes'    => ReportService::TYPES,
            'listLimit'      => ReportService::LIST_LIMIT,
            'statuses'       => config('declarations.statuses'),
            'types'          => config('declarations.types'),
            'availableYears' => $this->service->availableYears(),
        ]);
    }
}
