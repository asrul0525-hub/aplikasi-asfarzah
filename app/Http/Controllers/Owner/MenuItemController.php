<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\StoreMenuItemRequest;
use App\Http\Requests\Owner\UpdateMenuItemRequest;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class MenuItemController extends Controller
{
    public function index(): Response
    {
        $categories = MenuCategory::query()
            ->withCount('menuItems')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (MenuCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'sort_order' => $category->sort_order,
                'is_active' => $category->is_active,
                'menu_items_count' => (int) $category->menu_items_count,
            ]);

        $menuItems = MenuItem::query()
            ->select('menu_items.*')
            ->join('menu_categories', 'menu_categories.id', '=', 'menu_items.menu_category_id')
            ->with('category')
            ->orderBy('menu_categories.sort_order')
            ->orderBy('menu_categories.name')
            ->orderBy('menu_items.name')
            ->get()
            ->map(fn (MenuItem $item) => [
                'id' => $item->id,
                'menu_category_id' => $item->menu_category_id,
                'name' => $item->name,
                'description' => $item->description,
                'harga' => $item->harga,
                'image_path' => $item->image_path,
                'image_url' => $item->image_path ? Storage::disk('public')->url($item->image_path) : null,
                'is_available' => $item->is_available,
                'is_active' => $item->is_active,
                'category' => $item->category ? [
                    'id' => $item->category->id,
                    'name' => $item->category->name,
                    'sort_order' => $item->category->sort_order,
                    'is_active' => $item->category->is_active,
                ] : null,
            ]);

        return Inertia::render('Owner/Menus', [
            'categories' => $categories,
            'menuItems' => $menuItems,
        ]);
    }

    public function store(StoreMenuItemRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $imagePath = $request->hasFile('image')
            ? $request->file('image')->store('menu-items', 'public')
            : null;

        MenuItem::create([
            'menu_category_id' => (int) $validated['menu_category_id'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'harga' => (int) $validated['harga'],
            'image_path' => $imagePath,
            'is_available' => $request->has('is_available') ? $request->boolean('is_available') : true,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return back()->with('success', 'Menu berhasil ditambahkan.');
    }

    public function update(UpdateMenuItemRequest $request, MenuItem $menuItem): RedirectResponse
    {
        $validated = $request->validated();
        $imagePath = $menuItem->image_path;

        if ($request->hasFile('image')) {
            $newImagePath = $request->file('image')->store('menu-items', 'public');
            $this->deletePublicImage($menuItem->image_path);
            $imagePath = $newImagePath;
        } elseif ($request->boolean('remove_image')) {
            $this->deletePublicImage($menuItem->image_path);
            $imagePath = null;
        }

        $menuItem->update([
            'menu_category_id' => (int) $validated['menu_category_id'],
            'name' => $validated['name'],
            'description' => array_key_exists('description', $validated)
                ? $validated['description']
                : $menuItem->description,
            'harga' => (int) $validated['harga'],
            'image_path' => $imagePath,
            'is_available' => $request->has('is_available')
                ? $request->boolean('is_available')
                : $menuItem->is_available,
            'is_active' => $request->has('is_active')
                ? $request->boolean('is_active')
                : $menuItem->is_active,
        ]);

        return back()->with('success', 'Menu berhasil diperbarui.');
    }

    public function toggleAvailability(MenuItem $menuItem): RedirectResponse
    {
        $menuItem->update([
            'is_available' => ! $menuItem->is_available,
        ]);

        $statusLabel = $menuItem->is_available ? 'Tersedia' : 'Habis';

        return back()->with('success', "Status {$menuItem->name} diubah menjadi {$statusLabel}.");
    }

    public function destroy(MenuItem $menuItem): RedirectResponse
    {
        $imagePath = $menuItem->image_path;
        $menuItem->delete();
        $this->deletePublicImage($imagePath);

        return back()->with('success', 'Menu berhasil dihapus.');
    }

    private function deletePublicImage(?string $path): void
    {
        if (is_string($path) && $path !== '') {
            Storage::disk('public')->delete($path);
        }
    }
}
