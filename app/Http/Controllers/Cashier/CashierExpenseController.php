<?php

namespace App\Http\Controllers\Cashier;

use App\Enums\ExpenseSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cashier\StoreDrawerExpenseRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\CashierDutyService;
use App\Services\CashierExpenseService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashierExpenseController extends Controller
{
    public function __construct(
        private readonly CashierDutyService $cashierDutyService,
        private readonly CashierExpenseService $cashierExpenseService,
        private readonly SettingsService $settingsService
    ) {}

    public function index(Request $request): Response
    {
        $today = now()->timezone((string) config('app.timezone', 'Asia/Jakarta'));

        $categories = ExpenseCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (ExpenseCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
            ])
            ->values()
            ->all();

        $expensesCollection = $this->cashierExpenseService->listDrawerExpensesForDate($today);

        $expenses = $expensesCollection
            ->map(fn (Expense $expense): array => $this->serializeExpense($expense))
            ->values()
            ->all();

        return Inertia::render('Cashier/DrawerExpenses', [
            'store' => $this->settingsService->allForStore(),
            'activeCashierName' => $this->cashierDutyService->getActiveCashierName($request),
            'todayDate' => $today->toDateString(),
            'categories' => $categories,
            'expenses' => $expenses,
            'totalToday' => (int) $expensesCollection->sum('amount'),
        ]);
    }

    public function store(StoreDrawerExpenseRequest $request): JsonResponse|RedirectResponse
    {
        $cashierName = $this->cashierDutyService->requireActiveCashierName($request);
        $validated = $request->validated();
        $now = now()->toImmutable();

        $expense = $this->cashierExpenseService->recordDrawerExpense(
            (int) $validated['expense_category_id'],
            (int) $validated['amount'],
            (string) $validated['description'],
            $cashierName,
            $now,
            $request->user()
        );

        $message = 'Kas keluar laci berhasil dicatat.';

        if ($request->expectsJson()) {
            $totalToday = (int) $this->cashierExpenseService
                ->listDrawerExpensesForDate($now)
                ->sum('amount');

            return response()->json([
                'expense' => $this->serializeExpense($expense),
                'total_today' => $totalToday,
                'message' => $message,
            ], 201);
        }

        return back()->with('success', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeExpense(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'expense_date' => $expense->expense_date?->toDateString(),
            'expense_category_id' => $expense->expense_category_id,
            'category_name' => $expense->category?->name,
            'source' => $expense->source instanceof ExpenseSource
                ? $expense->source->value
                : (string) $expense->source,
            'description' => $expense->description,
            'amount' => (int) $expense->amount,
            'cashier_name_snapshot' => $expense->cashier_name_snapshot,
            'created_at' => $expense->created_at?->toIso8601String(),
        ];
    }
}
