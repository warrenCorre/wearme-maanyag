<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AssistantStoreSignalsService;
use Carbon\CarbonImmutable;
use Database\Seeders\AssistantBrowserDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssistantStoreSignalsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_signals_use_recorded_monthly_aggregates_and_current_stock_without_claiming_a_cause(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00:00', 'Asia/Manila'));
        Storage::fake('public');
        User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'signals-owner@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000000', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $this->seed(AssistantBrowserDemoSeeder::class);

        $service = app(AssistantStoreSignalsService::class);
        $lines = $service->reportLines(now('Asia/Manila'));
        $message = $service->answer(now('Asia/Manila'));

        $this->assertCount(4, $lines);
        $this->assertSame(implode(' ', $lines), $message);

        $this->assertStringContainsString('November 1–14, 2026: 5 transactions totaling PHP 2,400.00', $message);
        $this->assertStringContainsString('October 1–14, 2026: 0 transactions totaling PHP 0.00', $message);
        $this->assertStringContainsString('Both windows cover the same number', $message);
        $this->assertStringContainsString('PHP 2,400.00 higher than the previous window', $message);
        $this->assertStringContainsString('4 active products, with 2 at or below', $message);
        $this->assertStringContainsString('not a proven cause', $message);
        $this->assertStringNotContainsString('DEMO Partial One', $message);
    }
}
