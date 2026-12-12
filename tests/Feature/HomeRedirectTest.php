<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_signed_in_users_go_to_their_own_home_page(): void
    {
        $this->actingAs($this->createUser('store_owner', 'owner@example.test'))
            ->get('/')->assertRedirect(route('dashboard'));

        $this->actingAs($this->createUser('cashier', 'cashier@example.test'))
            ->get('/')->assertRedirect(route('sales.create'));
    }

    public function test_inactive_accounts_are_sent_to_login(): void
    {
        $this->actingAs($this->createUser('cashier', 'inactive@example.test', 'inactive'))
            ->get('/')->assertRedirect(route('login'));
    }

    public function test_error_page_home_link_points_to_the_role_aware_home(): void
    {
        $this->actingAs($this->createUser('cashier', 'cashier@example.test'))
            ->get(route('sales'))
            ->assertForbidden()
            ->assertSee('href="'.url('/').'"', false);
    }

    private function createUser(string $role, string $email, string $status = 'active'): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $email,
            'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role,
            'profile_image' => '', 'status' => $status,
        ]);
    }
}
