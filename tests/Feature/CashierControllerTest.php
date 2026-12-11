<?php

namespace Tests\Feature;

use App\Models\SalesTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_cashier_account_changes_create_anonymous_events(): void
    {
        $owner = $this->createOwner();
        $payload = [
            'name' => 'Synthetic Cashier', 'email' => 'cashier@example.test',
            'password' => 'Synthetic-pass-123', 'password_confirmation' => 'Synthetic-pass-123',
            'phone' => '0000000000', 'address' => 'Synthetic address',
        ];

        $this->actingAs($owner)->post(route('cashiers.store'), $payload)
            ->assertRedirect(route('cashiers.index'));
        $cashier = User::query()->where('role', 'cashier')->firstOrFail();
        $unchanged = array_replace($payload, ['password' => '', 'password_confirmation' => '']);
        $this->actingAs($owner)->put(route('cashiers.update', $cashier), $unchanged)
            ->assertRedirect(route('cashiers.index'));
        $this->actingAs($owner)->put(route('cashiers.update', $cashier), array_replace($unchanged, [
            'name' => 'Synthetic Cashier Updated',
        ]))->assertRedirect(route('cashiers.index'));
        $this->actingAs($owner)->patch(route('cashiers.status', $cashier))
            ->assertRedirect(route('cashiers.index'));
        $this->actingAs($owner)->delete(route('cashiers.destroy', $cashier))
            ->assertRedirect(route('cashiers.index'));

        $this->assertSoftDeleted('tbl_users', ['id' => $cashier->id]);
        foreach (['cashier_created', 'cashier_updated', 'cashier_status_changed', 'cashier_deleted'] as $eventType) {
            $this->assertDatabaseHas('tbl_store_activity_events', [
                'event_type' => $eventType, 'subject_id' => $cashier->id, 'actor_id' => $owner->id,
            ]);
        }
        $this->assertDatabaseCount('tbl_store_activity_events', 4);
    }

    public function test_invalid_or_unauthorized_cashier_creation_leaves_no_activity(): void
    {
        $owner = $this->createOwner();
        $cashier = User::query()->create([
            'name' => 'Synthetic Cashier', 'email' => 'cashier@example.test',
            'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'cashier',
            'profile_image' => '', 'status' => 'active',
        ]);

        $this->actingAs($owner)->post(route('cashiers.store'), [])->assertSessionHasErrors('name');
        $this->actingAs($cashier)->post(route('cashiers.store'), [])->assertForbidden();

        $this->assertDatabaseCount('tbl_store_activity_events', 0);
    }

    public function test_owner_can_view_a_cashier_account_with_a_sales_summary(): void
    {
        $owner = $this->createOwner();
        $cashier = $this->createCashier('Maria Santos', 'maria@example.test', 'active');
        SalesTransaction::query()->create([
            'transaction_no' => 'WM-VIEW-1', 'sale_type' => 'walk_in', 'online_platform' => 'N/A', 'total_amount' => 150,
            'payment_status' => 'paid', 'recorded_by' => $cashier->id, 'transaction_date' => '2026-12-04 06:00:00',
        ]);

        $this->actingAs($owner)->get(route('cashiers.show', $cashier))
            ->assertOk()
            ->assertSeeText('Maria Santos')
            ->assertSeeText('maria@example.test')
            ->assertSeeText('Active')
            ->assertSeeText('1 sale')
            ->assertSeeText('Dec 04, 2026 2:00 PM')
            ->assertDontSee('synthetic-password', false)
            ->assertDontSee('$2y$', false)
            ->assertSee('href="'.route('cashiers.edit', $cashier).'"', false);
    }

    public function test_cashier_view_handles_an_inactive_cashier_without_sales(): void
    {
        $owner = $this->createOwner();
        $cashier = $this->createCashier('Ines Cruz', 'ines@example.test', 'inactive');

        $this->actingAs($owner)->get(route('cashiers.show', $cashier))
            ->assertOk()
            ->assertSeeText('Inactive')
            ->assertSeeText('0 sales')
            ->assertSeeText('No sales yet');
    }

    public function test_cashier_view_is_owner_only_and_only_for_live_cashier_accounts(): void
    {
        $owner = $this->createOwner();
        $cashier = $this->createCashier('Ines Cruz', 'ines@example.test', 'active');
        $other = $this->createCashier('Other Cashier', 'other@example.test', 'inactive');

        $this->get(route('cashiers.show', $cashier))->assertRedirect(route('login'));
        $this->actingAs($cashier)->get(route('cashiers.show', $other))->assertForbidden();
        $this->actingAs($owner)->get(route('cashiers.show', $owner))->assertForbidden();

        $other->delete();
        $this->actingAs($owner)->get(route('cashiers.show', $other->id))->assertNotFound();
    }

    public function test_cashier_list_uses_icon_actions_with_names_and_keeps_confirmations(): void
    {
        $owner = $this->createOwner();
        $active = $this->createCashier('Maria Santos', 'maria@example.test', 'active');
        $inactive = $this->createCashier('Ines Cruz', 'ines@example.test', 'inactive');

        $response = $this->actingAs($owner)->get(route('cashiers.index'));

        $response->assertOk()
            ->assertSee('aria-label="View Maria Santos"', false)
            ->assertSee('aria-label="Edit Maria Santos"', false)
            ->assertSee('href="'.route('cashiers.show', $active).'"', false)
            ->assertSee('aria-label="Delete Ines Cruz"', false)
            ->assertDontSee('aria-label="Delete Maria Santos"', false)
            ->assertSee('data-confirm-label="Deactivate"', false)
            ->assertSee('data-confirm-label="Reactivate"', false)
            ->assertSee('data-confirm-label="Delete account"', false)
            ->assertSeeText('Deactivate')
            ->assertSeeText('Reactivate')
            ->assertSeeText('Add Cashier')
            ->assertDontSee('Add Cashier +', false);
        $this->assertNotNull($inactive->id);
    }

    private function createCashier(string $name, string $email, string $status): User
    {
        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'synthetic-password',
            'phone' => '0000000001', 'address' => 'Synthetic address', 'role' => 'cashier',
            'profile_image' => '', 'status' => $status,
        ]);
    }

    private function createOwner(): User
    {
        return User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'owner@example.test',
            'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
    }
}
