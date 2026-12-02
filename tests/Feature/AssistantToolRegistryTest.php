<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AssistantToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistantToolRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_declarations_and_validation_share_an_exact_read_only_scope(): void
    {
        $this->actingAs($this->owner());
        config(['services.gemini.allow_conversation' => true, 'services.gemini.allow_store_data' => true]);
        $registry = app(AssistantToolRegistry::class);
        $declarations = $registry->declarations();

        $this->assertContains('sales_summary', array_column($declarations, 'name'));
        $this->assertContains('latest_unpaid_sale', array_column($declarations, 'name'));
        $salesDeclaration = collect($declarations)->firstWhere('name', 'sales_summary');
        $unpaidDeclaration = collect($declarations)->firstWhere('name', 'unpaid_aggregate');
        $inventoryDeclaration = collect($declarations)->firstWhere('name', 'inventory_summary');
        $this->assertSame(['period', 'metric_evidence', 'period_evidence'], $salesDeclaration['parameters']['required']);
        $this->assertSame('string', $salesDeclaration['parameters']['properties']['metric_evidence']['type']);
        $this->assertArrayNotHasKey('period', $unpaidDeclaration['parameters']['properties']);
        $this->assertArrayNotHasKey('period', $inventoryDeclaration['parameters']['properties']);
        $this->assertStringContainsString('Current snapshot', $unpaidDeclaration['description']);
        $this->assertStringContainsString('No historical period', $inventoryDeclaration['description']);
        $this->assertTrue($registry->validate('sales_summary', ['period' => 'yesterday'])['valid']);
        $this->assertSame('unsupported_scope', $registry->validate('sales_summary', ['period' => 'yesterday', 'customer' => 'Fictional'])['reason']);
        $this->assertSame('unsupported_scope', $registry->validate('sales_summary', [])['reason']);
        $this->assertSame('unsupported_argument', $registry->validate('sales_summary', ['period' => '2030'])['reason']);
        $this->assertSame('unknown_tool', $registry->validate('delete_sale', [])['reason']);
        $this->assertTrue($registry->validate('latest_unpaid_sale', [])['local_only']);
        $this->assertTrue($registry->validate('adjustment_totals', ['kind' => 'damaged', 'period' => 'today'])['local_only']);
    }

    public function test_tool_execution_requires_active_owner_and_both_sharing_consents(): void
    {
        config(['services.gemini.allow_conversation' => false, 'services.gemini.allow_store_data' => false]);
        $registry = app(AssistantToolRegistry::class);
        $this->assertSame('owner_required', $registry->validate('inventory_summary', [])['reason']);

        $this->actingAs($this->owner());
        $this->assertSame('sharing_disabled', $registry->validate('inventory_summary', [])['reason']);

        config(['services.gemini.allow_conversation' => true, 'services.gemini.allow_store_data' => true]);
        $answer = $registry->execute('unpaid_aggregate', []);
        $this->assertSame('answered', $answer['answer']['status']);
        $this->assertSame('unpaid_summary', $answer['answer']['sources'][0]['type']);
        $this->assertFalse($answer['local_only']);
    }

    public function test_requested_time_must_match_each_tools_actual_capability(): void
    {
        $registry = app(AssistantToolRegistry::class);

        $this->assertTrue($registry->supportsRequestedTime('unpaid_aggregate', [], 'current'));
        $this->assertFalse($registry->supportsRequestedTime('unpaid_aggregate', [], 'last_week'));
        $this->assertFalse($registry->supportsRequestedTime('inventory_summary', [], 'this_month'));
        $this->assertFalse($registry->supportsRequestedTime('best_sellers', [], 'this_month'));
        $this->assertTrue($registry->supportsRequestedTime('collection_dates', [], 'fixed_recent'));
        $this->assertTrue($registry->supportsRequestedTime('recent_activity', ['period' => 'today'], 'today'));
        $this->assertFalse($registry->supportsRequestedTime('recent_activity', ['period' => 'today'], 'last_week'));
        $this->assertTrue($registry->supportsRequestedTime('sales_summary', ['period' => 'last_month'], 'last_month'));
        $this->assertFalse($registry->supportsRequestedTime('sales_summary', ['period' => 'this_month'], 'last_month'));
        $this->assertFalse($registry->supportsRequestedTime('sales_summary', ['period' => 'this_month'], 'vague_or_comparison'));
    }

    private function owner(): User
    {
        return User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'owner@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000000', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
    }
}
