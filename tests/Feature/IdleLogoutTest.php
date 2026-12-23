<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class IdleLogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_signed_in_page_warns_after_the_time_the_server_uses(): void
    {
        $this->assertLessThanOrEqual(60, config('session.lifetime'));

        foreach (['store_owner' => 'dashboard', 'cashier' => 'sales.create'] as $role => $page) {
            $this->actingAs($this->createUser($role))->get(route($page))->assertOk()
                ->assertSee('Still there?')->assertSee('data-limit="'.(config('session.lifetime') * 60).'"', false);
        }

        auth()->logout();
        $this->get(route('login'))->assertOk()->assertDontSee('Still there?')->assertDontSee('nobody was using the page');
        $this->get(route('login', ['timeout' => 1]))->assertOk()->assertSee('You were logged out because nobody was using the page.');
    }

    public function test_only_a_used_session_outlives_the_limit(): void
    {
        config(['session.driver' => 'database', 'session.lifetime' => 60]);
        $this->freezeSecond();
        $owner = $this->createUser('store_owner');
        $this->post(route('login.authenticate'), ['email' => $owner->email, 'password' => 'synthetic-password-123'])->assertRedirect();
        $this->withCookie(config('session.cookie'), session()->getId());

        $this->travel(50)->minutes();
        $this->visitFresh('session.touch')->assertNoContent();
        $this->assertSame(now()->getTimestamp(), (int) DB::table('sessions')->where('user_id', $owner->id)->value('last_activity'));

        $this->travel(50)->minutes();
        $this->visitFresh('session.touch')->assertNoContent();

        $this->travel(61)->minutes();
        $this->visitFresh('session.touch')->assertUnauthorized();
    }

    public function test_staying_does_not_change_where_a_form_returns_to(): void
    {
        $this->actingAs($this->createUser('store_owner'))->get(route('products.create'))->assertOk();
        $this->get(route('session.touch'), ['X-Requested-With' => 'XMLHttpRequest'])->assertNoContent();

        $this->assertSame(route('products.create'), session()->previousUrl());
    }

    /** Each real request reads the session again. */
    private function visitFresh(string $route): TestResponse
    {
        auth()->forgetGuards();
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');

        return $this->get(route($route), ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    }

    private function createUser(string $role): User
    {
        return User::query()->create([
            'name' => 'Synthetic User', 'email' => $role.'@example.test', 'password' => 'synthetic-password-123',
            'phone' => '0000000000', 'address' => 'Synthetic address', 'profile_image' => '', 'role' => $role, 'status' => 'active',
        ]);
    }
}
