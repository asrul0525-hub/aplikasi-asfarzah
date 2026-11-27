<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cashier\StoreCashierClosingRequest;
use App\Models\CashierClosing;
use App\Services\CashierClosingService;
use App\Services\CashierDutyService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashierClosingController extends Controller
{
    public function __construct(
        private readonly CashierDutyService $cashierDutyService,
        private readonly CashierClosingService $cashierClosingService,
        private readonly SettingsService $settingsService
    ) {}

    public function index(Request $request): Response
    {
        $today = now()->timezone((string) config('app.timezone', 'Asia/Jakarta'));

        $existingClosing = CashierClosing::query()
            ->whereDate('closing_date', $today->toDateString())
            ->first();

        return Inertia::render('Cashier/Closing', [
            'store' => $this->settingsService->allForStore(),
            'activeCashierName' => $this->cashierDutyService->getActiveCashierName($request),
            'todayDate' => $today->toDateString(),
            'preview' => $this->cashierClosingService->previewClosing($today),
            'existingClosing' => $existingClosing ? $this->serializeClosing($existingClosing) : null,
        ]);
    }

    public function store(StoreCashierClosingRequest $request): JsonResponse|RedirectResponse
    {
        $cashierName = $this->cashierDutyService->requireActiveCashierName($request);
        $validated = $request->validated();

        $closing = $this->cashierClosingService->closeDay(
            now(),
            (int) $validated['actual_cash_counted'],
            $cashierName,
            (int) ($validated['opening_cash'] ?? 0),
            $validated['notes'] ?? null,
            $request->user()
        );

        $message = 'Tutup kasir harian berhasil disimpan.';

        if ($request->expectsJson()) {
            return response()->json([
                'closing' => $this->serializeClosing($closing),
                'message' => $message,
            ], 201);
        }

        return back()->with('success', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeClosing(CashierClosing $closing): array
    {
        return [
            'id' => $closing->id,
            'closing_date' => $closing->closing_date?->toDateString(),
            'cashier_name_snapshot' => $closing->cashier_name_snapshot,
            'opening_cash' => (int) $closing->opening_cash,
            'expected_cash_sales' => (int) $closing->expected_cash_sales,
            'expected_qris_midtrans_total' => (int) $closing->expected_qris_midtrans_total,
            'expected_manual_non_cash_total' => (int) $closing->expected_manual_non_cash_total,
            'total_cash_drawer_refunds' => (int) $closing->total_cash_drawer_refunds,
            'total_cash_drawer_expenses' => (int) $closing->total_cash_drawer_expenses,
            'expected_cash_total' => (int) $closing->expected_cash_total,
            'actual_cash_counted' => (int) $closing->actual_cash_counted,
            'difference_amount' => (int) $closing->difference_amount,
            'notes' => $closing->notes,
            'created_at' => $closing->created_at?->toIso8601String(),
        ];
    }
}
