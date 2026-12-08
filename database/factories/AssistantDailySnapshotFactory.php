<?php

namespace Database\Factories;

use App\Models\AssistantDailySnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssistantDailySnapshot>
 */
class AssistantDailySnapshotFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = CarbonImmutable::now('Asia/Manila')->subDays(fake()->numberBetween(1, 10));

        return [
            'snapshot_date' => $date->toDateString(),
            'sales_transaction_count' => 0,
            'sales_total' => '0.00',
            'sales_accuracy' => 'exact',
            'inventory_product_count' => 0,
            'inventory_total_units' => 0,
            'inventory_stock_value' => '0.00',
            'inventory_accuracy' => 'reconstructed',
            'unpaid_pending_count' => null,
            'unpaid_outstanding_balance' => null,
            'unpaid_observed_at' => null,
            'unpaid_accuracy' => 'unavailable',
            'status' => 'final',
            'content_hash' => hash('sha256', $date->toDateString()),
            'origin' => 'scheduled',
            'captured_at' => $date->addDay()->setTime(0, 5)->utc(),
            'verified_at' => $date->addDay()->setTime(0, 5)->utc(),
        ];
    }
}
