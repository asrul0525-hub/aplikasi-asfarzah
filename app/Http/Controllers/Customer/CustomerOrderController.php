<?php

namespace App\Http\Controllers\Customer;

use App\Enums\PaymentMethod;
use App\Enums\TableType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\CheckoutOrderRequest;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Services\OrderCreationService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class CustomerOrderController extends Controller
{
    public function __construct(
        private readonly SettingsService $settingsService,
        private readonly OrderCreationService $orderCreationService
    ) {}

    public function showTable(Request $request, string $kode): Response|HttpResponse
    {
        $table = DiningTable::query()
            ->where('kode_unik', $kode)
            ->where('tipe', TableType::DineIn)
            ->where('is_active', true)
            ->first();

        if (! $table) {
            return $this->unavailableResponse($request, $kode);
        }

        return $this->renderCatalog($table);
    }

    public function showTakeaway(Request $request): Response|HttpResponse
    {
        $table = DiningTable::query()
            ->where('tipe', TableType::Takeaway)
            ->where('is_active', true)
            ->first();

        if (! $table) {
            return $this->unavailableResponse($request, 'takeaway');
        }

        return $this->renderCatalog($table);
    }

    public function checkout(CheckoutOrderRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $table = DiningTable::query()
            ->where('kode_unik', $validated['table_code'])
            ->where('is_active', true)
            ->first();

        if (! $table) {
            throw ValidationException::withMessages([
                'table_code' => 'Meja atau lokasi pesanan tidak ditemukan atau sedang non-aktif.',
            ]);
        }

        $order = $this->orderCreationService->createOrder(
            $table,
            $validated['items'],
            PaymentMethod::from($validated['payment_method']),
            $validated['customer_name'] ?? null
        );

        return redirect()->route('customer.order.status', ['token' => $order->public_token]);
    }

    private function renderCatalog(DiningTable $table): Response
    {
        $store = Arr::only($this->settingsService->allForStore(), [
            'store_name',
            'unpaid_expiry_minutes',
            'warning_yellow_minutes',
            'warning_red_minutes',
        ]);

        $categories = MenuCategory::query()
            ->where('is_active', true)
            ->whereHas('menuItems', fn ($query) => $query->where('is_active', true))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_order']);

        $activeCategoryIds = $categories->pluck('id');

        $menuItems = MenuItem::query()
            ->select('menu_items.*')
            ->join('menu_categories', 'menu_categories.id', '=', 'menu_items.menu_category_id')
            ->where('menu_items.is_active', true)
            ->where('menu_categories.is_active', true)
            ->whereIn('menu_items.menu_category_id', $activeCategoryIds)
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
                'image_url' => $item->image_path ? Storage::disk('public')->url($item->image_path) : null,
                'is_available' => $item->is_available,
            ])
            ->values();

        return Inertia::render('Customer/Menu', [
            'store' => $store,
            'table' => [
                'id' => $table->id,
                'kode_unik' => $table->kode_unik,
                'nama' => $table->nama,
                'tipe' => $table->tipe->value,
            ],
            'categories' => $categories->map(fn (MenuCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'sort_order' => $category->sort_order,
            ])->values(),
            'menuItems' => $menuItems,
        ]);
    }

    private function unavailableResponse(Request $request, string $kode): HttpResponse
    {
        $store = $this->settingsService->allForStore();

        return Inertia::render('Customer/UnavailableTable', [
            'kode' => $kode,
            'storeName' => $store['store_name'],
        ])->toResponse($request)->setStatusCode(404);
    }
}
