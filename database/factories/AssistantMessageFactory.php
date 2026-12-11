<?php

namespace Database\Factories;

use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssistantMessage>
 */
class AssistantMessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'assistant_conversation_id' => AssistantConversation::factory(),
            'role' => 'owner',
            'body' => fake()->sentence(),
            'status' => null,
            'mood' => null,
            'sources' => null,
        ];
    }

    /**
     * A reply written by Maanyag.
     */
    public function fromMaanyag(string $status = 'general_chat'): static
    {
        return $this->state(fn (): array => [
            'role' => 'maanyag',
            'status' => $status,
            'mood' => 'happy',
        ]);
    }
}
