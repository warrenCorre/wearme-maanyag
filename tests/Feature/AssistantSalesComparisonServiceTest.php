<?php

namespace Tests\Feature;

use App\Models\SalesTransaction;
use App\Models\User;
use App\Services\Assistant\AssistantSalesComparisonService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistantSalesComparisonServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_comparison_uses_equal_philippine_day_windows_and_excludes_the_next_day(): void
    {
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'comparison-owner@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000000', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        foreach ([
            ['CURRENT-START', '2026-11-30 16:30:00', 100],
            ['CURRENT-END', '2026-12-05 15:59:00', 50],
            ['NEXT-DAY', '2026-12-05 16:01:00', 999],
            ['PREVIOUS-START', '2026-10-31 16:30:00', 80],
            ['PREVIOUS-END', '2026-11-05 15:59:00', 20],
            ['PREVIOUS-NEXT', '2026-11-05 16:01:00', 999],
        ] as [$number, $date, $amount]) {
            SalesTransaction::query()->create([
                'transaction_no' => $number, 'sale_type' => 'walk_in', 'online_platform' => '',
                'total_amount' => $amount, 'payment_status' => 'paid', 'recorded_by' => $owner->id,
                'transaction_date' => $date,
            ]);
        }

        $comparison = app(AssistantSalesComparisonService::class)->compare(CarbonImmutable::parse('2026-12-05 12:00:00', 'Asia/Manila'));

        $this->assertSame(['transactions' => 2, 'amount' => 150.0, 'label' => 'December 1–5, 2026', 'days' => 5], $comparison['current']);
        $this->assertSame(['transactions' => 2, 'amount' => 100.0, 'label' => 'November 1–5, 2026', 'days' => 5], $comparison['previous']);
        $this->assertSame(50.0, $comparison['amount_difference']);

        SalesTransaction::query()->where('transaction_no', 'CURRENT-END')->update(['total_amount' => 0]);
        $lower = app(AssistantSalesComparisonService::class)->compare(CarbonImmutable::parse('2026-12-05 12:00:00', 'Asia/Manila'));
        $this->assertSame(0.0, $lower['amount_difference']);

        SalesTransaction::query()->where('transaction_no', 'CURRENT-START')->update(['total_amount' => 60]);
        $lower = app(AssistantSalesComparisonService::class)->compare(CarbonImmutable::parse('2026-12-05 12:00:00', 'Asia/Manila'));
        $this->assertSame(-40.0, $lower['amount_difference']);
    }

    public function test_shorter_previous_month_is_labeled_as_an_unequal_window(): void
    {
        $comparison = app(AssistantSalesComparisonService::class)->compare(CarbonImmutable::parse('2026-03-31 20:00:00', 'Asia/Manila'));

        $this->assertSame(31, $comparison['current']['days']);
        $this->assertSame('March 1–31, 2026', $comparison['current']['label']);
        $this->assertSame(28, $comparison['previous']['days']);
        $this->assertSame('February 1–28, 2026', $comparison['previous']['label']);
        $this->assertNull($comparison['amount_difference']);
    }
}
