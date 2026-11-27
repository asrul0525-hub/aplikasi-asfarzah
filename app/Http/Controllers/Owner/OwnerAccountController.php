<?php

namespace App\Http\Controllers\Owner;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\UpdateAccountPasswordRequest;
use App\Models\OrderAuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class OwnerAccountController extends Controller
{
    public function index(): Response
    {
        $accounts = User::query()
            ->orderByRaw("CASE WHEN role = 'owner' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'role', 'is_active', 'created_at', 'updated_at'])
            ->map(static fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role instanceof UserRole ? $user->role->value : (string) $user->role,
                'is_active' => (bool) $user->is_active,
                'created_at' => $user->created_at?->toIso8601String(),
                'updated_at' => $user->updated_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return Inertia::render('Owner/Accounts', [
            'accounts' => $accounts,
        ]);
    }

    public function updatePassword(UpdateAccountPasswordRequest $request, User $user): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        // User::casts() already casts 'password' => 'hashed', so assign raw password directly without double-hashing.
        $user->password = (string) $validated['password'];
        $user->save();

        OrderAuditLog::create([
            'order_id' => null,
            'action' => 'account_password_updated',
            'actor_user_id' => $request->user()->id,
            'cashier_name_snapshot' => null,
            'reason' => "Owner memperbarui kata sandi akun {$user->email}",
            'metadata' => [
                'target_user_id' => $user->id,
                'target_email' => $user->email,
                'target_role' => $user->role instanceof UserRole ? $user->role->value : (string) $user->role,
            ],
        ]);

        $message = "Kata sandi akun {$user->name} berhasil diperbarui.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }
}
