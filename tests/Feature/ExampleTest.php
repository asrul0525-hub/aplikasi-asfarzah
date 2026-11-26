<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Verify root redirects unauthenticated users to login and active users to their dashboard.
     */
    public function test_the_application_redirects_guests_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');

        $this->seed();

        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();

        $this->actingAs($owner)->get('/')->assertRedirect('/owner/dashboard');
        $this->actingAs($cashier)->get('/')->assertRedirect('/kasir');
    }
}
