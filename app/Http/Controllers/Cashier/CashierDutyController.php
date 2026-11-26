<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cashier\SwitchDutyNameRequest;
use App\Services\CashierDutyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class CashierDutyController extends Controller
{
    public function __construct(
        private readonly CashierDutyService $cashierDutyService
    ) {}

    public function store(SwitchDutyNameRequest $request): JsonResponse|RedirectResponse
    {
        $log = $this->cashierDutyService->switchDutyName(
            (string) $request->validated('cashier_name'),
            $request
        );

        $message = "Kasir jaga aktif diatur ke {$log->cashier_name}.";

        if ($request->expectsJson()) {
            return response()->json([
                'active_cashier_name' => $log->cashier_name,
                'duty_log' => [
                    'id' => $log->id,
                    'cashier_name' => $log->cashier_name,
                    'started_at' => $log->started_at?->toIso8601String(),
                    'ended_at' => $log->ended_at?->toIso8601String(),
                ],
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }
}
