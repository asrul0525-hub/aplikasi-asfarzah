<?php

namespace App\Http\Controllers\Owner;

use App\Enums\ExpenseSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\StoreExpenseCategoryRequest;
use App\Http\Requests\Owner\StoreOwnerExpenseRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\OwnerReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OwnerExpenseController extends Controller
{
    public function __construct(
        private readonly OwnerReportService $reportService,
    ) {}

    public function index(Request $request): Response
    {
        $range = $this->reportService->resolveDateRange(
            is_string($request->query('from')) ? $request->query('from') : null,
            is_string($request->query('to')) ? $request->query('to') : null,
            is_string($request->query('preset')) ? $request->query('preset') : null,
            7
        );

        $rawSource = is_string($request->query('source')) ? $request->query('source') : 'all';
        $source = in_array($rawSource, ['all', ExpenseSource::CashierDrawer->value, ExpenseSource::OwnerDirect->value], true)
            ? $rawSource
            : 'all';

        $sourceTotals = Expense::query()
            ->toBase()
            ->selectRaw('source, COALESCE(SUM(amount), 0) AS total_amount')
            ->whereBetween('expense_date', [$range['from_str'], $range['to_str']])
            ->groupBy('source')
            ->pluck('total_amount', 'source');

        $drawerTotal = (int) ($sourceTotals->get(ExpenseSource::CashierDrawer->value) ?? 0);
        $ownerTotal = (int) ($sourceTotals->get(ExpenseSource::OwnerDirect->value) ?? 0);

        $expensesQuery = Expense::query()
            ->with(['category:id,name,is_active', 'createdBy:id,name'])
            ->whereBetween('expense_date', [$range['from_str'], $range['to_str']])
            ->orderByDesc('expense_date')
            ->orderByDesc('id');

        if ($source !== 'all') {
            $expensesQuery->where('source', $source);
        }

        $expenses = $expensesQuery
            ->get()
            ->map(fn (Expense $expense): array => $this->serializeExpense($expense))
            ->values()
            ->all();

        $categories = ExpenseCategory::query()
            ->withCount('expenses')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (ExpenseCategory $category): array => $this->serializeCategory($category))
            ->values()
            ->all();

        return Inertia::render('Owner/Expenses', [
            'expenses' => $expenses,
            'totals' => [
                'total' => $drawerTotal + $ownerTotal,
                'cashier_drawer' => $drawerTotal,
                'owner_direct' => $ownerTotal,
            ],
            'categories' => $categories,
            'filters' => [
                'from' => $range['from_str'],
                'to' => $range['to_str'],
                'preset' => $range['preset'],
                'source' => $source,
            ],
        ]);
    }

    public function store(StoreOwnerExpenseRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $validated['expense_date'], $timezone)
            ?: CarbonImmutable::now($timezone);

        $expense = $this->reportService->recordOwnerExpense(
            (int) $validated['expense_category_id'],
            (int) $validated['amount'],
            (string) $validated['description'],
            $date,
            $request->user(),
            $request->file('receipt_image')
        );

        $message = 'Pengeluaran Owner berhasil dicatat.';

        if ($request->expectsJson()) {
            return response()->json([
                'expense' => $this->serializeExpense($expense),
                'message' => $message,
            ], 201);
        }

        return back()->with('success', $message);
    }

    public function destroy(Request $request, Expense $expense): JsonResponse|RedirectResponse
    {
        if ($expense->source !== ExpenseSource::OwnerDirect) {
            throw ValidationException::withMessages([
                'expense' => 'Pengeluaran Laci Kasir bersifat read-only dan tidak dapat dihapus dari panel Owner.',
            ]);
        }

        $deletedId = $expense->id;
        $receiptPath = $expense->receipt_image_path;
        $expense->delete();

        if (is_string($receiptPath) && $receiptPath !== '') {
            Storage::disk('public')->delete($receiptPath);
        }

        $message = 'Pengeluaran Owner berhasil dihapus.';

        if ($request->expectsJson()) {
            return response()->json([
                'deleted_id' => $deletedId,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    public function storeCategory(StoreExpenseCategoryRequest $request): JsonResponse|RedirectResponse
    {
        $category = ExpenseCategory::create([
            'name' => $request->validated('name'),
            'is_active' => true,
        ]);

        $message = 'Kategori pengeluaran berhasil ditambahkan.';

        if ($request->expectsJson()) {
            return response()->json([
                'category' => $this->serializeCategory($category),
                'message' => $message,
            ], 201);
        }

        return back()->with('success', $message);
    }

    public function toggleCategory(Request $request, ExpenseCategory $expenseCategory): JsonResponse|RedirectResponse
    {
        $expenseCategory->is_active = ! $expenseCategory->is_active;
        $expenseCategory->save();

        $statusLabel = $expenseCategory->is_active ? 'diaktifkan' : 'dinonaktifkan';
        $message = "Kategori {$expenseCategory->name} berhasil {$statusLabel}.";

        if ($request->expectsJson()) {
            return response()->json([
                'category' => $this->serializeCategory($expenseCategory),
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeExpense(Expense $expense): array
    {
        $source = $expense->source instanceof ExpenseSource
            ? $expense->source
            : ExpenseSource::from((string) $expense->source);

        return [
            'id' => $expense->id,
            'expense_date' => $expense->expense_date?->toDateString(),
            'expense_category_id' => $expense->expense_category_id,
            'category_name' => $expense->category?->name,
            'source' => $source->value,
            'description' => $expense->description,
            'amount' => (int) $expense->amount,
            'receipt_image_url' => $expense->receipt_image_path
                ? Storage::disk('public')->url($expense->receipt_image_path)
                : null,
            'cashier_name_snapshot' => $expense->cashier_name_snapshot,
            'created_by_name' => $expense->createdBy?->name,
            'can_delete' => $source === ExpenseSource::OwnerDirect,
            'created_at' => $expense->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeCategory(ExpenseCategory $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'is_active' => (bool) $category->is_active,
            'expenses_count' => (int) ($category->expenses_count ?? 0),
        ];
    }
}
