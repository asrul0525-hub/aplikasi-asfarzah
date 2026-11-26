<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\StoreMenuCategoryRequest;
use App\Http\Requests\Owner\UpdateMenuCategoryRequest;
use App\Models\MenuCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MenuCategoryController extends Controller
{
    public function store(StoreMenuCategoryRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        MenuCategory::create([
            'name' => $validated['name'],
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return back()->with('success', 'Kategori menu berhasil ditambahkan.');
    }

    public function update(UpdateMenuCategoryRequest $request, MenuCategory $menuCategory): RedirectResponse
    {
        $validated = $request->validated();

        $menuCategory->update([
            'name' => $validated['name'],
            'sort_order' => array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                ? (int) $validated['sort_order']
                : $menuCategory->sort_order,
            'is_active' => $request->has('is_active')
                ? $request->boolean('is_active')
                : $menuCategory->is_active,
        ]);

        return back()->with('success', 'Kategori menu berhasil diperbarui.');
    }

    public function destroy(Request $request, MenuCategory $menuCategory): RedirectResponse|JsonResponse
    {
        if ($menuCategory->menuItems()->exists()) {
            $message = 'Kategori tidak dapat dihapus karena masih memiliki menu.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return back()
                ->with('error', $message)
                ->withErrors(['category' => $message]);
        }

        $menuCategory->delete();

        return back()->with('success', 'Kategori menu berhasil dihapus.');
    }
}
