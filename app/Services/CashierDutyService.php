<?php

namespace App\Services;

use App\Models\CashierDutyLog;
use App\Models\OrderAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashierDutyService
{
    /**
     * Resolve the active duty cashier name for the authenticated staff account and sync session.
     */
    public function getActiveCashierName(Request $request): ?string
    {
        $user = $request->user();
        if (! $user) {
            return null;
        }

        $activeLog = CashierDutyLog::query()
            ->where('user_id', $user->id)
            ->whereNull('ended_at')
            ->latest('started_at')
            ->latest('id')
            ->first();

        $activeName = $activeLog?->cashier_name;
        $this->syncSession($request, $activeName);

        return $activeName;
    }

    /**
     * Ensure an active duty cashier name has been set before operational cashier actions.
     */
    public function requireActiveCashierName(Request $request): string
    {
        $cashierName = $this->getActiveCashierName($request);

        if ($cashierName === null || trim($cashierName) === '') {
            throw ValidationException::withMessages([
                'cashier_name' => 'Isi Nama Kasir Jaga terlebih dahulu sebelum melakukan aksi operasional.',
            ]);
        }

        return $cashierName;
    }

    /**
     * Switch or start the active duty cashier name without logging out the authenticated staff account.
     */
    public function switchDutyName(string $cashierName, Request $request): CashierDutyLog
    {
        $user = $request->user();
        if (! $user) {
            throw ValidationException::withMessages([
                'cashier_name' => 'Sesi pengguna kasir tidak ditemukan.',
            ]);
        }

        $name = trim($cashierName);
        if ($name === '') {
            throw ValidationException::withMessages([
                'cashier_name' => 'Nama Kasir Jaga wajib diisi.',
            ]);
        }

        $log = DB::transaction(function () use ($user, $name): CashierDutyLog {
            $openLogs = CashierDutyLog::query()
                ->where('user_id', $user->id)
                ->whereNull('ended_at')
                ->orderByDesc('started_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            if ($openLogs->count() === 1 && $openLogs->first()?->cashier_name === $name) {
                return $openLogs->first();
            }

            $now = now()->toImmutable();
            $previousName = $openLogs->first()?->cashier_name;

            if ($openLogs->isNotEmpty()) {
                CashierDutyLog::query()
                    ->where('user_id', $user->id)
                    ->whereNull('ended_at')
                    ->update(['ended_at' => $now]);
            }

            $newLog = CashierDutyLog::create([
                'user_id' => $user->id,
                'cashier_name' => $name,
                'started_at' => $now,
                'ended_at' => null,
            ]);

            OrderAuditLog::create([
                'order_id' => null,
                'action' => 'cashier_duty_switched',
                'actor_user_id' => $user->id,
                'cashier_name_snapshot' => $name,
                'reason' => $previousName
                    ? "Pergantian kasir jaga dari {$previousName} ke {$name}"
                    : "Memulai jaga kasir atas nama {$name}",
                'metadata' => [
                    'previous_cashier_name' => $previousName,
                    'new_cashier_name' => $name,
                ],
            ]);

            return $newLog;
        }, 3);

        $this->syncSession($request, $log->cashier_name);

        return $log;
    }

    private function syncSession(Request $request, ?string $cashierName): void
    {
        if (! $request->hasSession()) {
            return;
        }

        if ($cashierName !== null && trim($cashierName) !== '') {
            $request->session()->put('active_cashier_name', $cashierName);
        } else {
            $request->session()->forget('active_cashier_name');
        }
    }
}
