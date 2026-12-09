<?php

namespace Database\Factories;

use App\Models\UnpaidPayment;
use App\Models\UnpaidPaymentEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnpaidPaymentEntry>
 */
class UnpaidPaymentEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unpaid_payment_id' => UnpaidPayment::query()->value('id'),
            'amount' => fake()->randomFloat(2, 1, 100),
            'balance_after' => '0.00',
            'entry_type' => 'payment',
            'recorded_by' => User::query()->value('id'),
            'created_at' => now(),
        ];
    }
}
