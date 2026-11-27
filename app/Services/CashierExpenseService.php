<?php

namespace App\Services;

use App\Enums\ExpenseSource;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class CashierExpenseService
{
    /**
     * Record a petty-cash expense taken directly from the active cashier drawer.
     */
    public function recordDrawerExpense(
        int $categoryId,
        int $amount,
        string $description,
        string $cashierName,
        ?CarbonInterface $date = null,
        ?User $actor = null
    ): Expense {
        $trimmedCashier = trim($cashierName);
        if ($trimmedCashier === '') {
            throw ValidationException::withMessages([
                'cashier_name' => 'Isi Nama Kasir Jaga terlebih dahulu sebelum mencatat kas keluar laci.',
            ]);
        }

        $trimmedDescription = trim($description);
        if ($trimmedDescription === '') {
            throw ValidationException::withMessages([
                'description' => 'Keterangan pengeluaran wajib diisi.',
            ]);
        }

        if ($amount < 1) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal pengeluaran minimal Rp 1.',
            ]);
        }

        $category = ExpenseCategory::query()
            ->whereKey($categoryId)
            ->where('is_active', true)
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'expense_category_id' => 'Kategori pengeluaran tidak ditemukan atau sedang non-aktif.',
            ]);
        }

        $targetDate = $this->resolveOperationalDateString($date);

        $expense = Expense::create([
            'expense_date' => $targetDate,
            'expense_category_id' => $category->id,
            'source' => ExpenseSource::CashierDrawer,
            'description' => $trimmedDescription,
            'amount' => $amount,
            'receipt_image_path' => null,
            'cashier_name_snapshot' => $trimmedCashier,
            'created_by_user_id' => $actor?->id,
        ]);

        $expense->load('category');

        return $expense;
    }

    /**
     * List only cashier_drawer expenses for the given operational calendar date.
     *
     * @return Collection<int, Expense>
     */
    public function listDrawerExpensesForDate(?CarbonInterface $date = null): Collection
    {
        $targetDate = $this->resolveOperationalDateString($date);

        return Expense::query()
            ->with('category')
            ->where('source', ExpenseSource::CashierDrawer)
            ->whereDate('expense_date', $targetDate)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    private function resolveOperationalDateString(?CarbonInterface $date): string
    {
        return CarbonImmutable::instance($date ?? now())
            ->setTimezone((string) config('app.timezone', 'Asia/Jakarta'))
            ->toDateString();
    }
}
