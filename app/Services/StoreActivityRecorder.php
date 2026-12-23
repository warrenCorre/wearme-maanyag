<?php

namespace App\Services;

use App\Models\StoreActivity;

class StoreActivityRecorder
{
    /** Session key of the record that was just saved, so the list shown next can point it out once. */
    public const JUST_SAVED = 'just_saved';

    public function record(string $eventType, string $subjectType, int $subjectId, int $actorId): void
    {
        StoreActivity::query()->create([
            'event_type' => $eventType,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'actor_id' => $actorId,
        ]);

        if (request()->hasSession()) {
            request()->session()->flash(self::JUST_SAVED, $subjectType.':'.$subjectId);
        }
    }

    /** Whether this is the record the person saved on the page before. */
    public static function wasJustSaved(string $subjectType, int $subjectId): bool
    {
        return session(self::JUST_SAVED) === $subjectType.':'.$subjectId;
    }
}
