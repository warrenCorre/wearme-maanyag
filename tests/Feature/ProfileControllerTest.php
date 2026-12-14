<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_edits_are_limited_to_the_signed_in_user_and_preserve_phone_format(): void
    {
        $user = $this->createCashier();
        $coworker = User::query()->create([...$user->only(['name', 'phone', 'address', 'role', 'profile_image']),
            'email' => 'coworker@example.test', 'password' => 'synthetic-password', 'status' => 'active']);
        $data = ['id' => $coworker->id, 'name' => $user->name, 'email' => $user->email, 'role' => 'store_owner',
            'status' => 'inactive', 'address' => 'New synthetic address'];
        $this->actingAs($user)->patch(route('profile.update'), $data + ['phone' => 'not-a-number'])
            ->assertSessionHasErrors('phone');
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
        $this->patch(route('profile.update'), $data + ['phone' => '+63 917 000 0123'])
            ->assertSessionHasNoErrors();
        $this->assertSame('+63 917 000 0123', $user->refresh()->phone);
        $this->assertSame('cashier', $user->role);
        $this->assertSame('active', $user->status);
        $this->assertSame('New synthetic address', $user->address);
        $this->assertSame('Synthetic address', $coworker->fresh()->address);
        $this->assertDatabaseCount('tbl_store_activity_events', 1);
    }

    public function test_a_cashier_can_change_only_their_address_and_cannot_empty_it(): void
    {
        $cashier = $this->createCashier();
        $this->actingAs($cashier)->get(route('profile.edit'))->assertOk()->assertSee('name="address"', false);

        foreach (['', str_repeat('a', 256)] as $address) {
            $this->patch(route('profile.update'), ['name' => $cashier->name, 'address' => $address])
                ->assertSessionHasErrors('address');
        }
        $this->patch(route('profile.update'), ['name' => $cashier->name, 'address' => 'Moved synthetic address'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Moved synthetic address', $cashier->fresh()->address);
        $this->assertDatabaseHas('tbl_store_activity_events', ['event_type' => 'profile_updated', 'actor_id' => $cashier->id]);
        $this->assertDatabaseCount('tbl_store_activity_events', 1);
    }

    public function test_profile_change_records_an_event_but_an_unchanged_form_does_not(): void
    {
        $cashier = $this->createCashier();

        $this->actingAs($cashier)->patch(route('profile.update'), [
            'name' => 'Synthetic Cashier', 'email' => 'cashier@example.test',
        ])->assertRedirect(route('profile.show'));
        $this->actingAs($cashier)->patch(route('profile.update'), [
            'name' => 'Synthetic Cashier Updated', 'email' => 'cashier@example.test',
        ])->assertRedirect(route('profile.show'));

        $this->assertSame('Synthetic Cashier Updated', $cashier->fresh()->name);
        $this->assertDatabaseHas('tbl_store_activity_events', [
            'event_type' => 'profile_updated', 'subject_id' => $cashier->id, 'actor_id' => $cashier->id,
        ]);
        $this->assertDatabaseCount('tbl_store_activity_events', 1);
    }

    public function test_invalid_profile_update_does_not_record_activity(): void
    {
        $cashier = $this->createCashier();

        $this->actingAs($cashier)->patch(route('profile.update'), [
            'name' => '', 'email' => 'bad-email',
        ])->assertSessionHasErrors(['name', 'email']);

        $this->assertSame('Synthetic Cashier', $cashier->fresh()->name);
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
    }

    private function createCashier(): User
    {
        return User::query()->create([
            'name' => 'Synthetic Cashier', 'email' => 'cashier@example.test',
            'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'cashier',
            'profile_image' => '', 'status' => 'active',
        ]);
    }
}
