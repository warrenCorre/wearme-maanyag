<?php

namespace Tests\Feature;

use App\Services\Assistant\AssistantMoodService;
use Tests\TestCase;

class AssistantMoodServiceTest extends TestCase
{
    public function test_distressed_messages_in_english_and_cebuano_get_a_caring_face(): void
    {
        $moods = new AssistantMoodService;

        foreach (['Im sad', "I'm so tired today", 'Feeling stressed about the store', 'not okay', 'Naguol ko karon', 'Kapoy kaayo'] as $question) {
            $this->assertSame('caring', $moods->moodFor($question, ['status' => 'general_chat', 'message' => 'Synthetic reply.']), $question);
        }
    }

    public function test_a_comforting_reply_gets_a_caring_face_even_without_distress_words(): void
    {
        $mood = (new AssistantMoodService)->moodFor('Long week.', [
            'status' => 'general_chat',
            'message' => "I'm really sorry to hear that. I'm here for you.",
        ]);

        $this->assertSame('caring', $mood);
    }

    public function test_cheerful_and_store_turns_keep_their_usual_faces(): void
    {
        $moods = new AssistantMoodService;

        $this->assertSame('happy', $moods->moodFor('Hi Maanyag!', ['status' => 'general_chat', 'message' => 'Hello! How can I help?']));
        $this->assertSame('happy', $moods->moodFor('Show me sales for this month', ['status' => 'answered', 'message' => 'Synthetic total.']));
        $this->assertSame('thinking', $moods->moodFor('Show me sales', ['status' => 'clarification', 'message' => 'Which period?']));
    }

    public function test_failed_turns_look_concerned_even_when_the_owner_is_sad(): void
    {
        $this->assertSame('concerned', (new AssistantMoodService)->moodFor('Im sad', ['status' => 'unavailable', 'message' => 'Try again.']));
    }
}
