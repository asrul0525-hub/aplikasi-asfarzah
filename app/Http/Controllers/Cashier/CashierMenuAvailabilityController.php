<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashierMenuAvailabilityController extends Controller
{
    public function toggle(MenuItem $menuItem): JsonResponse
    {
        $updated = DB::transaction(function () use ($menuItem): MenuItem {
            $locked = MenuItem::query()
                ->whereKey($menuItem->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->is_active) {
                throw ValidationException::withMessages([
                    'menu_item' => 'Menu yang sudah non-aktif tidak dapat diubah ketersediaannya oleh kasir.',
                ]);
            }

            $locked->forceFill([
                'is_available' => ! $locked->is_available,
            ])->save();

            return $locked;
        }, 3);

        $statusLabel = $updated->is_available ? 'Tersedia' : 'Habis';

        return response()->json([
            'menu_item' => [
                'id' => $updated->id,
                'menu_category_id' => $updated->menu_category_id,
                'name' => $updated->name,
                'harga' => $updated->harga,
                'is_available' => $updated->is_available,
            ],
            'message' => "Status {$updated->name} diubah menjadi {$statusLabel}.",
        ]);
    }
}
