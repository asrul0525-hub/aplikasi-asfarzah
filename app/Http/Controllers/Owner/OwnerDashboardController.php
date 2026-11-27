<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Services\OwnerReportService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OwnerDashboardController extends Controller
{
    public function __construct(
        private readonly OwnerReportService $reportService,
        private readonly SettingsService $settingsService,
    ) {}

    public function index(Request $request): Response
    {
        $range = $this->reportService->resolveDateRange(
            is_string($request->query('from')) ? $request->query('from') : null,
            is_string($request->query('to')) ? $request->query('to') : null,
            is_string($request->query('preset')) ? $request->query('preset') : null,
            7
        );

        $summary = $this->reportService->getSummary($range['from'], $range['to']);

        return Inertia::render('Owner/Dashboard', [
            'summary' => $summary,
            'filters' => [
                'from' => $range['from_str'],
                'to' => $range['to_str'],
                'preset' => $range['preset'],
            ],
            'store' => $this->settingsService->allForStore(),
        ]);
    }

    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $type = is_string($request->query('type')) ? trim((string) $request->query('type')) : '';
        $range = $this->reportService->resolveDateRange(
            is_string($request->query('from')) ? $request->query('from') : null,
            is_string($request->query('to')) ? $request->query('to') : null,
            is_string($request->query('preset')) ? $request->query('preset') : null,
            7
        );

        try {
            return $this->reportService->exportCsv($type, $range['from'], $range['to']);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ], 422);
        }
    }
}
