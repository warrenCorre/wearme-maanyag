<?php

namespace App\Services\Assistant;

use App\Models\AssistantMessage;
use App\Models\AssistantSavedReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The reports the Store Owner keeps for later, taken from files Maanyag already made.
 */
class AssistantSavedReportService
{
    public const LIMIT = 10;

    public function __construct(private AssistantChatFileMaker $files) {}

    /** @return Collection<int, AssistantSavedReport> */
    public function listFor(User $owner): Collection
    {
        return AssistantSavedReport::query()->where('user_id', $owner->id)->orderBy('name')->get();
    }

    /** @param array<string, mixed> $options */
    public function holds(User $owner, array $options): bool
    {
        return $this->listFor($owner)->contains(fn (AssistantSavedReport $report): bool => $report->options == $this->kept($options));
    }

    /** The saved report this message asks for, by its exact name. */
    public function askedFor(User $owner, string $question): ?AssistantSavedReport
    {
        $name = Str::after(trim($question), AssistantSavedReport::QUESTION);

        return $name === trim($question) ? null : AssistantSavedReport::query()->where('user_id', $owner->id)->where('name', $name)->first();
    }

    /**
     * Keep the options of one file from the Owner's own chats. The browser only says which message it was.
     *
     * @throws InvalidArgumentException when it cannot be saved, with a message for the Owner.
     */
    public function save(User $owner, int $messageId): ?AssistantSavedReport
    {
        $message = AssistantMessage::query()->whereKey($messageId)->where('role', 'maanyag')
            ->whereHas('conversation', fn (Builder $query): Builder => $query->where('user_id', $owner->id))->first();

        if (! is_array($message?->download['options'] ?? null)) {
            return null;
        }

        $options = $this->kept($message->download['options']);
        $saved = $this->listFor($owner);
        $same = $saved->first(fn (AssistantSavedReport $report): bool => $report->options == $options);

        if ($same !== null) {
            return $same;
        }

        if ($saved->count() >= self::LIMIT) {
            throw new InvalidArgumentException('You can keep '.self::LIMIT.' saved reports. Remove one first.');
        }

        $name = Str::limit($this->files->savedName($options, CarbonImmutable::now('Asia/Manila')), 140, '…').' ('.$message->download['type'].')';

        return AssistantSavedReport::query()->updateOrCreate(['user_id' => $owner->id, 'name' => $name], ['options' => $options]);
    }

    /**
     * Written notes quote figures of one day, so they are written again each time.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function kept(array $options): array
    {
        unset($options['notes']);

        return $options;
    }
}
