<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PoliciesTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_read_the_policies_before_signing_in(): void
    {
        config(['assistant.conversation_retention_days' => 45]);

        $this->get(route('login'))->assertOk()->assertSee('href="'.route('policies').'"', false);
        $this->get(route('policies'))->assertOk()
            ->assertSeeInOrder(['These rules keep both safe.', 'Terms of use', 'logs you out after one hour', 'store records, not official BIR invoices', 'Privacy', 'device and internet connection', 'an outside AI service', '45 days after the last message', 'Back to Login', 'Last updated'])
            ->assertDontSee('aria-label="Back to settings"', false);
    }

    public function test_both_roles_open_them_from_settings_inside_the_app(): void
    {
        foreach (['store_owner', 'cashier'] as $role) {
            $user = User::query()->create([
                'name' => 'Synthetic '.$role, 'email' => $role.'@example.test',
                'password' => 'synthetic-password-123', 'phone' => '0000000000',
                'address' => 'Synthetic address', 'role' => $role,
                'profile_image' => '', 'status' => 'active',
            ]);

            $this->actingAs($user)->get(route('profile.settings.edit'))->assertOk()->assertSee('href="'.route('policies').'"', false);
            $this->get(route('policies'))->assertOk()->assertSee('Terms of use')
                ->assertSee('aria-label="Back to settings"', false)->assertDontSee('Back to Login');

            $user->update(['status' => 'inactive']);
            $this->get(route('policies'))->assertOk()->assertSee('Back to Login');
        }
    }
}
