<?php

namespace Tests\Feature;

use App\Enums\TableType;
use App\Enums\UserRole;
use App\Models\DiningTable;
use App\Models\ExpenseCategory;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_roles_and_tables_exist(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(2, User::count());
        $this->assertSame(1, DiningTable::count());
        $this->assertSame(4, ExpenseCategory::count());
        $this->assertSame(6, Setting::count());

        $this->assertDatabaseHas('users', [
            'email' => 'owner@asfarzah.local',
            'role' => UserRole::Owner->value,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'kasir@asfarzah.local',
            'role' => UserRole::Cashier->value,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('dining_tables', [
            'kode_unik' => 'takeaway',
            'nama' => 'Kasir - Bungkus',
            'tipe' => TableType::Takeaway->value,
            'is_active' => true,
        ]);

        foreach ([
            'Belanja Bahan Baku',
            'Operasional / Gas & Listrik',
            'Gaji Karyawan',
            'Perlengkapan & Lainnya',
        ] as $categoryName) {
            $this->assertDatabaseHas('expense_categories', [
                'name' => $categoryName,
                'is_active' => true,
            ]);
        }

        foreach ([
            'store_name' => 'Warung Asfarzah',
            'receipt_footer' => 'Terima kasih sudah berkunjung',
            'unpaid_expiry_minutes' => '15',
            'warning_yellow_minutes' => '15',
            'warning_red_minutes' => '25',
            'midtrans_is_production' => '0',
        ] as $key => $value) {
            $this->assertDatabaseHas('settings', [
                'key' => $key,
                'value' => $value,
            ]);
        }
    }

    public function test_cashier_cannot_access_owner_routes_and_gets_403(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();

        $this->actingAs($cashier)->get('/owner/dashboard')->assertForbidden();
        $this->actingAs($cashier)
            ->get('/kasir')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cashier/Dashboard')
                ->where('auth.user.id', $cashier->id)
                ->where('auth.user.name', $cashier->name)
                ->where('auth.user.email', $cashier->email)
                ->where('auth.user.role', UserRole::Cashier->value)
            );
    }

    public function test_owner_can_access_both_owner_and_cashier_routes(): void
    {
        $this->seed();

        $owner = User::where('role', UserRole::Owner)->firstOrFail();

        $this->actingAs($owner)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Dashboard')
                ->where('auth.user.id', $owner->id)
                ->where('auth.user.name', $owner->name)
                ->where('auth.user.email', $owner->email)
                ->where('auth.user.role', UserRole::Owner->value)
            );

        $this->actingAs($owner)
            ->get('/kasir')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cashier/Dashboard')
                ->where('auth.user.id', $owner->id)
                ->where('auth.user.role', UserRole::Owner->value)
            );
    }

    public function test_guest_is_redirected_to_login_and_login_redirects_by_role(): void
    {
        $this->seed();

        $this->get('/kasir')->assertRedirect('/login');
        $this->get('/owner/dashboard')->assertRedirect('/login');
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('auth.user', null)
            );

        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();

        $this->from('/login')
            ->post('/login', [
                'email' => $owner->email,
                'password' => 'wrong-password',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertRedirect('/owner/dashboard');

        $this->assertAuthenticatedAs($owner);
        $this->get('/')->assertRedirect('/owner/dashboard');
        $this->get('/login')->assertRedirect('/owner/dashboard');

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', [
            'email' => $cashier->email,
            'password' => 'password',
        ])->assertRedirect('/kasir');

        $this->assertAuthenticatedAs($cashier);
        $this->get('/')->assertRedirect('/kasir');
        $this->get('/login')->assertRedirect('/kasir');

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login_or_access_protected_routes(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $owner = User::where('role', UserRole::Owner)->firstOrFail();

        $cashier->update(['is_active' => false]);
        $owner->update(['is_active' => false]);

        $this->from('/login')
            ->post('/login', [
                'email' => $cashier->email,
                'password' => 'password',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->actingAs($cashier)->get('/kasir')->assertForbidden();
        $this->actingAs($owner)->get('/owner/dashboard')->assertForbidden();
        $this->actingAs($owner)->get('/kasir')->assertForbidden();
    }

    public function test_inactive_session_visiting_root_or_login_is_logged_out_cleanly_without_403_loop(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $owner = User::where('role', UserRole::Owner)->firstOrFail();

        $this->post('/login', [
            'email' => $cashier->email,
            'password' => 'password',
        ])->assertRedirect('/kasir');

        $cashier->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();

        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();

        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertRedirect('/owner/dashboard');

        $owner->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();

        $this->get('/login')->assertRedirect('/login');
        $this->assertGuest();

        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }

    public function test_login_is_rate_limited_per_email_and_ip(): void
    {
        $this->seed();

        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->from('/login')
                ->post('/login', [
                    'email' => $owner->email,
                    'password' => 'wrong-password',
                ])
                ->assertRedirect('/login')
                ->assertSessionHasErrors('email');
        }

        $this->from('/login')
            ->post('/login', [
                'email' => $owner->email,
                'password' => 'password',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString(
            'Terlalu banyak percobaan masuk',
            session('errors')->first('email')
        );

        $this->assertGuest();

        $this->post('/login', [
            'email' => $cashier->email,
            'password' => 'password',
        ])->assertRedirect('/kasir');

        $this->assertAuthenticatedAs($cashier);
    }
}
