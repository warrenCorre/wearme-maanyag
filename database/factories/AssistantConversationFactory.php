<?php

namespace Database\Factories;

use App\Models\AssistantConversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssistantConversation>
 */
class AssistantConversationFactory extends Factory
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
            'title' => ucfirst(fake()->words(4, true)),
            'chat_memory' => null,
            'last_message_at' => now(),
        ];
    }
}
