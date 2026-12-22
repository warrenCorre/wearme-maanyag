<?php

namespace Database\Factories;

use App\Models\AssistantSavedReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssistantSavedReport>
 */
class AssistantSavedReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state([
                'phone' => '0000000000',
                'address' => 'Synthetic address',
                'role' => 'store_owner',
                'profile_image' => '',
                'status' => 'active',
            ]),
            'name' => 'Best sellers, this month (PDF) '.fake()->unique()->numberBetween(1, 99999),
            'options' => [
                'report' => 'custom', 'format' => 'pdf', 'sections' => ['products_sold'], 'period' => 'this_month', 'words' => [], 'channel' => null,
                'compare_with' => 'none', 'with_notes' => false, 'language' => 'en',
            ],
        ];
    }
}
