<?php

namespace App\Services;

use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Saves Maanyag chats for the Store Owner so they can be reopened later.
 *
 * Questions are stored in their privacy-screened form, private latest-unpaid-sale
 * details are replaced with a placeholder, and signed download links are never kept.
 */
class AssistantSavedChatService
{
    public const PRIVATE_DETAIL_PLACEHOLDER = 'Latest unpaid sale details were shown here. Saved chats do not keep customer details, so ask again to see the current record.';

    public const HIDDEN_QUESTION_PLACEHOLDER = '[Hidden: this message looked like a password, key, or token.]';

    /** How much of a chat Maanyag reads back: the latest messages, within a total length. */
    private const TRANSCRIPT_MESSAGES = 40;

    private const TRANSCRIPT_CHARACTERS = 14000;

    /** Results that are not worth keeping because the turn did not finish. */
    private const UNSAVED_STATUSES = ['unavailable', 'invalid', 'evaluation'];

    public function __construct(private AssistantPrivacyFilter $privacyFilter) {}

    /**
     * The Owner's chats that are still inside the retention window, newest first.
     *
     * @return Collection<int, AssistantConversation>
     */
    public function recentFor(User $owner): Collection
    {
        return AssistantConversation::query()
            ->where('user_id', $owner->id)
            ->where('last_message_at', '>=', now()->subDays(AssistantConversation::retentionDays()))
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'title', 'last_message_at']);
    }

    public function countFor(User $owner): int
    {
        return AssistantConversation::query()->where('user_id', $owner->id)->count();
    }

    /**
     * Permanently delete every chat the Owner has saved, including their messages.
     */
    public function deleteAllFor(User $owner): int
    {
        return AssistantConversation::query()->where('user_id', $owner->id)->delete();
    }

    /**
     * Find one of the Owner's chats that has not expired.
     */
    public function findFor(User $owner, int|string|null $conversationId): ?AssistantConversation
    {
        if (! is_numeric($conversationId)) {
            return null;
        }

        return AssistantConversation::query()
            ->whereKey((int) $conversationId)
            ->where('user_id', $owner->id)
            ->where('last_message_at', '>=', now()->subDays(AssistantConversation::retentionDays()))
            ->first();
    }

    /**
     * What was said in this chat so far, oldest first, so Maanyag can follow it.
     *
     * Only text that is already saved is used: questions were screened before saving, and a reply with
     * customer details was never kept. Such a turn is left out together with its question.
     *
     * @return list<array{role: 'owner'|'maanyag', text: string}>
     */
    public function transcriptFor(AssistantConversation $conversation): array
    {
        $turns = $conversation->messages()->reorder()->orderByDesc('id')->limit(self::TRANSCRIPT_MESSAGES)->get(['id', 'role', 'body'])
            ->reverse()->values()->chunkWhile(fn (AssistantMessage $message): bool => $message->role !== 'owner');
        $kept = [];
        $length = 0;

        foreach ($turns->reverse() as $turn) {
            $texts = $turn->pluck('body');

            if ($turn->first()->role !== 'owner' || $texts->contains(self::PRIVATE_DETAIL_PLACEHOLDER) || $texts->contains(self::HIDDEN_QUESTION_PLACEHOLDER)) {
                continue;
            }

            $length += $texts->sum(fn (string $text): int => mb_strlen($text));

            if ($kept !== [] && $length > self::TRANSCRIPT_CHARACTERS) {
                break;
            }

            array_unshift($kept, ...$turn->map(fn (AssistantMessage $message): array => ['role' => $message->role, 'text' => $message->body])->values()->all());
        }

        return $kept;
    }

    /**
     * The last file made in this chat, with the options needed to change it.
     *
     * @return array{name: string, type: string, options: array<string, mixed>, is_latest: bool}|null
     */
    public function lastFileFor(AssistantConversation $conversation): ?array
    {
        $message = $conversation->messages()->reorder()->orderByDesc('id')->where('role', 'maanyag')->whereNotNull('download')->first(['id', 'download']);
        $file = $message?->download;

        return is_array($file['options'] ?? null)
            ? ['name' => $file['name'], 'type' => $file['type'], 'options' => $file['options'], 'is_latest' => $message->id === $conversation->messages()->max('id')] : null;
    }

    /**
     * Save one finished turn, starting a new chat when none is open.
     *
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>|null  $chatMemory
     */
    public function record(User $owner, ?AssistantConversation $conversation, string $question, array $result, bool $isPrivateDetail, ?array $chatMemory): ?AssistantConversation
    {
        if (in_array($result['status'] ?? null, self::UNSAVED_STATUSES, true)) {
            return $conversation;
        }

        $savedQuestion = $this->screenedQuestion($question);

        return DB::transaction(function () use ($owner, $conversation, $savedQuestion, $result, $isPrivateDetail, $chatMemory): AssistantConversation {
            $conversation ??= AssistantConversation::query()->create([
                'user_id' => $owner->id,
                'title' => $this->titleFrom($savedQuestion),
                'last_message_at' => now(),
            ]);

            $conversation->messages()->create([
                'role' => 'owner',
                'body' => $savedQuestion,
            ]);

            $conversation->messages()->create([
                'role' => 'maanyag',
                'body' => $isPrivateDetail ? self::PRIVATE_DETAIL_PLACEHOLDER : (string) ($result['message'] ?? ''),
                'status' => (string) $result['status'],
                'mood' => is_string($result['mood'] ?? null) ? $result['mood'] : null,
                'sources' => $isPrivateDetail ? null : $this->safeSources($result['sources'] ?? null),
                'download' => $isPrivateDetail || ! isset($result['download'], $result['download_name'], $result['download_type']) ? null : ['url' => $result['download'], 'name' => $result['download_name'], 'type' => $result['download_type'], 'options' => $result['download_options'] ?? null],
            ]);

            $conversation->forceFill([
                'chat_memory' => $chatMemory,
                'last_message_at' => now(),
            ])->save();

            return $conversation;
        });
    }

    /**
     * Keep the question as the privacy filter would let it leave the device.
     */
    private function screenedQuestion(string $question): string
    {
        $screen = $this->privacyFilter->screen($question);

        return match ($screen['status']) {
            'blocked' => self::HIDDEN_QUESTION_PLACEHOLDER,
            'redacted' => (string) $screen['text'],
            default => $question,
        };
    }

    private function titleFrom(string $savedQuestion): string
    {
        if ($savedQuestion === self::HIDDEN_QUESTION_PLACEHOLDER) {
            return 'New chat';
        }

        $title = Str::limit(Str::squish($savedQuestion), 60, '…', preserveWords: true);

        return $title === '' ? 'New chat' : Str::ucfirst($title);
    }

    /**
     * @return list<array{type: string, label: string, as_of: string}>|null
     */
    private function safeSources(mixed $sources): ?array
    {
        if (! is_array($sources)) {
            return null;
        }

        $kept = [];

        foreach ($sources as $source) {
            if (is_array($source) && is_string($source['label'] ?? null)) {
                $kept[] = [
                    'type' => is_string($source['type'] ?? null) ? $source['type'] : '',
                    'label' => $source['label'],
                    'as_of' => is_string($source['as_of'] ?? null) ? $source['as_of'] : '',
                ];
            }
        }

        return $kept === [] ? null : $kept;
    }
}
