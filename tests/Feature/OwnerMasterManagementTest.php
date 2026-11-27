<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\TableType;
use App\Enums\UserRole;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OwnerMasterManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_crud_fixed_price_menu_and_cashier_is_blocked(): void
    {
        $this->seed();
        Storage::fake('public');

        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();

        // Guest redirected to login
        $this->get('/owner/menus')->assertRedirect('/login');
        $this->post('/owner/categories', ['name' => 'Test'])->assertRedirect('/login');
        $this->get('/owner/tables')->assertRedirect('/login');
        $this->get('/owner/tables/qr-sheet')->assertRedirect('/login');
        $this->get('/owner/settings')->assertRedirect('/login');
        $this->post('/owner/settings', ['store_name' => 'X'])->assertRedirect('/login');

        // Cashier blocked with 403 Forbidden
        $this->actingAs($cashier)->get('/owner/menus')->assertForbidden();
        $this->actingAs($cashier)->post('/owner/categories', ['name' => 'Test'])->assertForbidden();
        $this->actingAs($cashier)->post('/owner/menus', ['name' => 'Test'])->assertForbidden();
        $this->actingAs($cashier)->get('/owner/tables')->assertForbidden();
        $this->actingAs($cashier)->post('/owner/tables', ['nama' => 'Meja 99'])->assertForbidden();
        $this->actingAs($cashier)->get('/owner/tables/qr-sheet')->assertForbidden();
        $this->actingAs($cashier)->get('/owner/settings')->assertForbidden();
        $this->actingAs($cashier)->post('/owner/settings', ['store_name' => 'Hack'])->assertForbidden();

        // Owner creates and updates menu category
        $this->actingAs($owner)
            ->from('/owner/menus')
            ->post('/owner/categories', [
                'name' => 'Makanan Berat',
                'sort_order' => 1,
                'is_active' => true,
            ])
            ->assertRedirect('/owner/menus')
            ->assertSessionHasNoErrors();

        $category = MenuCategory::where('name', 'Makanan Berat')->firstOrFail();

        $this->actingAs($owner)
            ->from('/owner/menus')
            ->put("/owner/categories/{$category->id}", [
                'name' => 'Makanan Utama',
                'sort_order' => 2,
                'is_active' => true,
            ])
            ->assertRedirect('/owner/menus')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_categories', [
            'id' => $category->id,
            'name' => 'Makanan Utama',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        // Owner creates fixed-price menu item with optional photo
        $firstImage = UploadedFile::fake()->image('nasi-goreng.jpg', 400, 400);

        $this->actingAs($owner)
            ->from('/owner/menus')
            ->post('/owner/menus', [
                'menu_category_id' => $category->id,
                'name' => 'Nasi Goreng Spesial',
                'description' => 'Telur mata sapi dan acar timun segar',
                'harga' => 25000,
                'image' => $firstImage,
                'is_available' => true,
                'is_active' => true,
            ])
            ->assertRedirect('/owner/menus')
            ->assertSessionHasNoErrors();

        $menuItem = MenuItem::where('name', 'Nasi Goreng Spesial')->firstOrFail();
        $firstImagePath = $menuItem->image_path;

        $this->assertNotNull($firstImagePath);
        Storage::disk('public')->assertExists($firstImagePath);
        $this->assertSame(25000, $menuItem->harga);

        // Reject invalid fixed prices (0, negative, decimal)
        foreach ([0, -5000, '15000.5'] as $invalidPrice) {
            $this->actingAs($owner)
                ->from('/owner/menus')
                ->post('/owner/menus', [
                    'menu_category_id' => $category->id,
                    'name' => 'Menu Harga Invalid',
                    'harga' => $invalidPrice,
                ])
                ->assertRedirect('/owner/menus')
                ->assertSessionHasErrors('harga');
        }
        $this->assertSame(1, MenuItem::count());

        // Block deleting category that still has menu items (without 500 error)
        $this->actingAs($owner)
            ->from('/owner/menus')
            ->delete("/owner/categories/{$category->id}")
            ->assertRedirect('/owner/menus')
            ->assertSessionHas('error');

        $this->assertDatabaseHas('menu_categories', ['id' => $category->id]);

        // Update menu item and replace image (old file must be removed)
        $secondImage = UploadedFile::fake()->image('nasi-goreng-baru.png', 500, 500);

        $this->actingAs($owner)
            ->from('/owner/menus')
            ->put("/owner/menus/{$menuItem->id}", [
                'menu_category_id' => $category->id,
                'name' => 'Nasi Goreng Spesial Jumbo',
                'description' => 'Porsi besar dengan ayam suwir',
                'harga' => 27000,
                'image' => $secondImage,
                'is_available' => true,
                'is_active' => true,
            ])
            ->assertRedirect('/owner/menus')
            ->assertSessionHasNoErrors();

        $menuItem->refresh();
        $secondImagePath = $menuItem->image_path;

        $this->assertNotNull($secondImagePath);
        $this->assertNotSame($firstImagePath, $secondImagePath);
        Storage::disk('public')->assertMissing($firstImagePath);
        Storage::disk('public')->assertExists($secondImagePath);
        $this->assertSame(27000, $menuItem->harga);

        // Toggle availability 1-click
        $this->actingAs($owner)
            ->from('/owner/menus')
            ->patch("/owner/menus/{$menuItem->id}/availability")
            ->assertRedirect('/owner/menus');

        $this->assertFalse($menuItem->fresh()->is_available);

        $this->actingAs($owner)
            ->from('/owner/menus')
            ->patch("/owner/menus/{$menuItem->id}/availability")
            ->assertRedirect('/owner/menus');

        $this->assertTrue($menuItem->fresh()->is_available);

        // Render Owner/Menus Inertia page with expected props
        $this->actingAs($owner)
            ->get('/owner/menus')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Menus')
                ->has('categories', 1)
                ->where('categories.0.id', $category->id)
                ->where('categories.0.menu_items_count', 1)
                ->has('menuItems', 1)
                ->where('menuItems.0.id', $menuItem->id)
                ->where('menuItems.0.harga', 27000)
                ->where('menuItems.0.category.name', 'Makanan Utama')
                ->where('menuItems.0.image_url', Storage::disk('public')->url($secondImagePath))
            );

        // Verify remove_image clears photo without deleting menu item
        $removableItemImage = UploadedFile::fake()->image('es-teh.jpg', 300, 300);
        $this->actingAs($owner)
            ->from('/owner/menus')
            ->post('/owner/menus', [
                'menu_category_id' => $category->id,
                'name' => 'Es Teh Manis',
                'harga' => 6000,
                'image' => $removableItemImage,
            ])
            ->assertRedirect('/owner/menus')
            ->assertSessionHasNoErrors();

        $removableItem = MenuItem::where('name', 'Es Teh Manis')->firstOrFail();
        $removableImagePath = $removableItem->image_path;
        Storage::disk('public')->assertExists($removableImagePath);

        $this->actingAs($owner)
            ->from('/owner/menus')
            ->put("/owner/menus/{$removableItem->id}", [
                'menu_category_id' => $category->id,
                'name' => 'Es Teh Manis',
                'harga' => 6000,
                'remove_image' => true,
            ])
            ->assertRedirect('/owner/menus')
            ->assertSessionHasNoErrors();

        $this->assertNull($removableItem->fresh()->image_path);
        Storage::disk('public')->assertMissing($removableImagePath);

        $this->actingAs($owner)
            ->from('/owner/menus')
            ->delete("/owner/menus/{$removableItem->id}")
            ->assertRedirect('/owner/menus');

        // Delete menu item removes image and allows category deletion
        $this->actingAs($owner)
            ->from('/owner/menus')
            ->delete("/owner/menus/{$menuItem->id}")
            ->assertRedirect('/owner/menus')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('menu_items', ['id' => $menuItem->id]);
        Storage::disk('public')->assertMissing($secondImagePath);

        $this->actingAs($owner)
            ->from('/owner/menus')
            ->delete("/owner/categories/{$category->id}")
            ->assertRedirect('/owner/menus')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('menu_categories', ['id' => $category->id]);
    }

    public function test_owner_can_create_table_and_download_qr_for_table_and_takeaway(): void
    {
        $this->seed();

        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $takeawayTable = DiningTable::where('tipe', TableType::Takeaway)->firstOrFail();

        // Owner creates Meja 01 with explicit kode_unik
        $this->actingAs($owner)
            ->from('/owner/tables')
            ->post('/owner/tables', [
                'nama' => 'Meja 01',
                'kode_unik' => 'meja-01',
                'is_active' => true,
            ])
            ->assertRedirect('/owner/tables')
            ->assertSessionHasNoErrors();

        $meja01 = DiningTable::where('kode_unik', 'meja-01')->firstOrFail();
        $this->assertSame(TableType::DineIn, $meja01->tipe);

        // Update Meja 01 name
        $this->actingAs($owner)
            ->from('/owner/tables')
            ->put("/owner/tables/{$meja01->id}", [
                'nama' => 'Meja 01 Teras',
                'kode_unik' => 'meja-01',
                'is_active' => true,
            ])
            ->assertRedirect('/owner/tables')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('dining_tables', [
            'id' => $meja01->id,
            'nama' => 'Meja 01 Teras',
            'kode_unik' => 'meja-01',
        ]);

        // Create Meja 02 with auto-slugged kode_unik
        $this->actingAs($owner)
            ->from('/owner/tables')
            ->post('/owner/tables', [
                'nama' => 'Meja 02',
            ])
            ->assertRedirect('/owner/tables')
            ->assertSessionHasNoErrors();

        $meja02 = DiningTable::where('kode_unik', 'meja-02')->firstOrFail();

        // Verify Owner/Tables Inertia view
        $this->actingAs($owner)
            ->get('/owner/tables')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Tables')
                ->where('takeawayTable.id', $takeawayTable->id)
                ->where('takeawayTable.kode_unik', 'takeaway')
                ->where('takeawayTable.order_url', url('/order/takeaway'))
                ->has('dineInTables', 2)
                ->where('dineInTables.0.kode_unik', 'meja-01')
                ->where('dineInTables.0.order_url', url('/order/meja/meja-01'))
            );

        // Printable QR sheet (all active tables + takeaway)
        $sheetResponse = $this->actingAs($owner)->get('/owner/tables/qr-sheet');
        $sheetResponse->assertOk();
        $sheetResponse->assertSee('/order/meja/meja-01');
        $sheetResponse->assertSee('/order/meja/meja-02');
        $sheetResponse->assertSee('/order/takeaway');
        $sheetResponse->assertSee('<svg', false);

        // Printable QR sheet for single specific table
        $singleSheetResponse = $this->actingAs($owner)->get('/owner/tables/qr-sheet?table='.$meja01->id);
        $singleSheetResponse->assertOk();
        $singleSheetResponse->assertSee('/order/meja/meja-01');
        $singleSheetResponse->assertDontSee('/order/meja/meja-02');
        $singleSheetResponse->assertSee('<svg', false);

        // Invalid ?table query (non-existent or array param) returns 404
        $this->actingAs($owner)->get('/owner/tables/qr-sheet?table=999999')->assertNotFound();
        $this->actingAs($owner)->get('/owner/tables/qr-sheet?table[]=1')->assertNotFound();

        // Download SVG for dine-in table
        $dineInSvg = $this->actingAs($owner)->get("/owner/tables/{$meja01->id}/qr-svg");
        $dineInSvg->assertOk();
        $this->assertStringStartsWith('image/svg+xml', (string) $dineInSvg->headers->get('Content-Type'));
        $this->assertStringContainsString('qr-meja-01.svg', (string) $dineInSvg->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('<svg', trim($dineInSvg->getContent()));

        // Download SVG for takeaway counter
        $takeawaySvg = $this->actingAs($owner)->get("/owner/tables/{$takeawayTable->id}/qr-svg");
        $takeawaySvg->assertOk();
        $this->assertStringStartsWith('image/svg+xml', (string) $takeawaySvg->headers->get('Content-Type'));
        $this->assertStringContainsString('qr-takeaway.svg', (string) $takeawaySvg->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('<svg', trim($takeawaySvg->getContent()));

        // Reject duplicate kode_unik and reserved 'takeaway'
        $this->actingAs($owner)
            ->from('/owner/tables')
            ->post('/owner/tables', [
                'nama' => 'Meja Duplikat',
                'kode_unik' => 'meja-01',
            ])
            ->assertRedirect('/owner/tables')
            ->assertSessionHasErrors('kode_unik');

        $this->actingAs($owner)
            ->from('/owner/tables')
            ->post('/owner/tables', [
                'nama' => 'Takeaway Palsu',
                'kode_unik' => 'takeaway',
            ])
            ->assertRedirect('/owner/tables')
            ->assertSessionHasErrors('kode_unik');

        $this->actingAs($owner)
            ->from('/owner/tables')
            ->post('/owner/tables', [
                'nama' => 'Meja Tipe Salah',
                'kode_unik' => 'meja-99',
                'tipe' => TableType::Takeaway->value,
            ])
            ->assertRedirect('/owner/tables')
            ->assertSessionHasErrors('tipe');

        // Protect takeaway counter from changing kode_unik, tipe, or deactivation
        $this->actingAs($owner)
            ->from('/owner/tables')
            ->put("/owner/tables/{$takeawayTable->id}", [
                'nama' => 'Kasir Baru',
                'kode_unik' => 'kasir-baru',
            ])
            ->assertRedirect('/owner/tables')
            ->assertSessionHasErrors('kode_unik');

        $this->actingAs($owner)
            ->from('/owner/tables')
            ->put("/owner/tables/{$takeawayTable->id}", [
                'nama' => 'Kasir Baru',
                'tipe' => TableType::DineIn->value,
            ])
            ->assertRedirect('/owner/tables')
            ->assertSessionHasErrors('tipe');

        $this->actingAs($owner)
            ->from('/owner/tables')
            ->put("/owner/tables/{$takeawayTable->id}", [
                'nama' => 'Kasir Baru',
                'is_active' => false,
            ])
            ->assertRedirect('/owner/tables')
            ->assertSessionHasErrors('is_active');

        // Updating takeaway nama alone is allowed
        $this->actingAs($owner)
            ->from('/owner/tables')
            ->put("/owner/tables/{$takeawayTable->id}", [
                'nama' => 'Meja Kasir Takeaway',
            ])
            ->assertRedirect('/owner/tables')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('dining_tables', [
            'id' => $takeawayTable->id,
            'nama' => 'Meja Kasir Takeaway',
            'kode_unik' => 'takeaway',
            'tipe' => TableType::Takeaway->value,
            'is_active' => true,
        ]);

        // Protect takeaway and tables with existing orders from deletion (without 500)
        $this->actingAs($owner)
            ->from('/owner/tables')
            ->delete("/owner/tables/{$takeawayTable->id}")
            ->assertRedirect('/owner/tables')
            ->assertSessionHas('error');

        $this->assertDatabaseHas('dining_tables', ['id' => $takeawayTable->id]);

        Order::create([
            'order_code' => 'ORD-TEST-001',
            'public_token' => 'tok-test-001',
            'order_type' => TableType::DineIn,
            'dining_table_id' => $meja01->id,
            'status' => OrderStatus::Dibayar,
            'total_amount' => 25000,
        ]);

        $this->actingAs($owner)
            ->from('/owner/tables')
            ->delete("/owner/tables/{$meja01->id}")
            ->assertRedirect('/owner/tables')
            ->assertSessionHas('error');

        $this->assertDatabaseHas('dining_tables', ['id' => $meja01->id]);

        // Unused dine-in table can be deleted cleanly
        $this->actingAs($owner)
            ->from('/owner/tables')
            ->delete("/owner/tables/{$meja02->id}")
            ->assertRedirect('/owner/tables')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('dining_tables', ['id' => $meja02->id]);
    }

    public function test_owner_can_update_late_thresholds_and_expiry_settings(): void
    {
        $this->seed();

        $owner = User::where('role', UserRole::Owner)->firstOrFail();

        $this->actingAs($owner)
            ->from('/owner/settings')
            ->post('/owner/settings', [
                'store_name' => 'Warung Asfarzah Utama',
                'receipt_footer' => 'Terima kasih, ditunggu kunjungan berikutnya!',
                'unpaid_expiry_minutes' => 10,
                'warning_yellow_minutes' => 12,
                'warning_red_minutes' => 20,
                'midtrans_is_production' => true,
                'midtrans_server_key' => 'SB-Mid-server-TEST1234',
                'midtrans_client_key' => 'SB-Mid-client-TEST5678',
            ])
            ->assertRedirect('/owner/settings')
            ->assertSessionHasNoErrors();

        /** @var SettingsService $settingsService */
        $settingsService = app(SettingsService::class);
        $storeSettings = $settingsService->allForStore();

        $this->assertSame('Warung Asfarzah Utama', $storeSettings['store_name']);
        $this->assertSame('Terima kasih, ditunggu kunjungan berikutnya!', $storeSettings['receipt_footer']);
        $this->assertSame(10, $storeSettings['unpaid_expiry_minutes']);
        $this->assertSame(12, $storeSettings['warning_yellow_minutes']);
        $this->assertSame(20, $storeSettings['warning_red_minutes']);
        $this->assertTrue($storeSettings['midtrans_is_production']);

        // Credentials encrypted in DB and decrypted cleanly in midtransConfig()
        $rawServerKey = Setting::query()->whereKey('midtrans_server_key')->value('value');
        $rawClientKey = Setting::query()->whereKey('midtrans_client_key')->value('value');

        $this->assertNotNull($rawServerKey);
        $this->assertNotSame('SB-Mid-server-TEST1234', $rawServerKey);
        $this->assertSame('SB-Mid-server-TEST1234', Crypt::decryptString($rawServerKey));
        $this->assertNotNull($rawClientKey);
        $this->assertNotSame('SB-Mid-client-TEST5678', $rawClientKey);

        $midtransConfig = $settingsService->midtransConfig();
        $this->assertSame('SB-Mid-server-TEST1234', $midtransConfig['server_key']);
        $this->assertSame('SB-Mid-client-TEST5678', $midtransConfig['client_key']);
        $this->assertTrue($midtransConfig['is_production']);
        $this->assertSame('https://api.midtrans.com', $midtransConfig['base_url']);

        // GET /owner/settings returns masked metadata only and NEVER exposes plaintext secrets
        $settingsPage = $this->actingAs($owner)->get('/owner/settings');
        $settingsPage->assertOk();
        $settingsPage->assertDontSee('SB-Mid-server-TEST1234');
        $settingsPage->assertDontSee('SB-Mid-client-TEST5678');
        $settingsPage->assertInertia(fn (Assert $page) => $page
            ->component('Owner/Settings')
            ->where('settings.store_name', 'Warung Asfarzah Utama')
            ->where('settings.unpaid_expiry_minutes', 10)
            ->where('settings.warning_yellow_minutes', 12)
            ->where('settings.warning_red_minutes', 20)
            ->where('settings.midtrans_is_production', true)
            ->where('midtrans.has_server_key', true)
            ->where('midtrans.has_client_key', true)
            ->where('midtrans.server_key_masked', fn (string $masked) => str_ends_with($masked, '1234'))
            ->where('midtrans.client_key_masked', fn (string $masked) => str_ends_with($masked, '5678'))
        );

        // Re-submitting with empty key preserves existing secrets
        $this->actingAs($owner)
            ->from('/owner/settings')
            ->post('/owner/settings', [
                'store_name' => 'Warung Asfarzah Utama',
                'receipt_footer' => 'Terima kasih!',
                'unpaid_expiry_minutes' => 15,
                'warning_yellow_minutes' => 15,
                'warning_red_minutes' => 25,
                'midtrans_is_production' => false,
                'midtrans_server_key' => '',
                'midtrans_client_key' => '',
            ])
            ->assertRedirect('/owner/settings')
            ->assertSessionHasNoErrors();

        $updatedConfig = $settingsService->midtransConfig();
        $this->assertSame('SB-Mid-server-TEST1234', $updatedConfig['server_key']);
        $this->assertSame('SB-Mid-client-TEST5678', $updatedConfig['client_key']);
        $this->assertFalse($updatedConfig['is_production']);
        $this->assertSame('https://api.sandbox.midtrans.com', $updatedConfig['base_url']);

        // Reject warning_red_minutes <= warning_yellow_minutes and unpaid_expiry_minutes = 0
        $this->actingAs($owner)
            ->from('/owner/settings')
            ->post('/owner/settings', [
                'warning_yellow_minutes' => 20,
                'warning_red_minutes' => 20,
            ])
            ->assertRedirect('/owner/settings')
            ->assertSessionHasErrors('warning_red_minutes');

        $this->actingAs($owner)
            ->from('/owner/settings')
            ->post('/owner/settings', [
                'warning_yellow_minutes' => 25,
                'warning_red_minutes' => 20,
            ])
            ->assertRedirect('/owner/settings')
            ->assertSessionHasErrors('warning_red_minutes');

        $this->actingAs($owner)
            ->from('/owner/settings')
            ->post('/owner/settings', [
                'unpaid_expiry_minutes' => 0,
            ])
            ->assertRedirect('/owner/settings')
            ->assertSessionHasErrors('unpaid_expiry_minutes');
    }
}
