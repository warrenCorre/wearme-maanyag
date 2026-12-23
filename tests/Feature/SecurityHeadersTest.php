<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_error_and_redirect_answers_carry_the_headers(): void
    {
        $this->assertProtected($this->get(route('login'))->assertOk());
        $this->assertProtected($this->get('/no-such-page')->assertNotFound());
        $this->assertProtected($this->get(route('dashboard'))->assertRedirect(route('login')));
    }

    public function test_signed_in_pages_files_and_refusals_carry_the_headers(): void
    {
        $this->actingAs($this->createUser('store_owner'));
        $this->assertProtected($this->get(route('dashboard'))->assertOk());
        $this->assertProtected($this->get(route('reports.sales.export', ['format' => 'pdf']))->assertOk());
        $this->assertProtected($this->get(route('reports.sales.export', ['format' => 'excel']))->assertOk());

        $this->actingAs($this->createUser('cashier'));
        $this->assertProtected($this->get(route('dashboard'))->assertForbidden());
    }

    public function test_the_reset_page_keeps_its_stricter_referrer_rule(): void
    {
        $this->get(route('password.reset', ['token' => 'fictional', 'email' => 'nobody@example.test']))
            ->assertHeader('Referrer-Policy', 'same-origin');
    }

    public function test_only_https_answers_tell_the_browser_to_stay_on_https(): void
    {
        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    private function assertProtected(TestResponse $response): void
    {
        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'self'; form-action 'self'")
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    private function createUser(string $role): User
    {
        return User::query()->create([
            'name' => 'Fictional Person', 'email' => "{$role}@example.test", 'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Fictional address', 'role' => $role, 'status' => 'active', 'profile_image' => 'default-profile.png',
        ]);
    }
}
