<?php

namespace App\Services\Assistant;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;

/**
 * What Maanyag remembers between two questions of one signed-in Owner, for 20 minutes:
 * the last topic (so "last month?" makes sense), the screened chat, and which saved chat is open.
 */
class AssistantTurnMemory
{
    private const VISIT = 'assistant.visit_context';

    private const CHAT = 'assistant.public_chat_history';

    private const OPEN_CHAT = 'assistant.active_conversation';

    private const MINUTES = 20;

    /** Topics of the last answer that survive a short friendly remark. */
    private const LASTING_INTENTS = [
        'sales_summary', 'inventory_summary', 'low_stock', 'best_sellers', 'collection_dates', 'unpaid_summary', 'damaged_adjustments', 'stock_adjustments', 'current_activity',
        'historical_inventory_summary', 'historical_unpaid_summary',
    ];

    /** Questions Maanyag asked back and still waits for. */
    private const PENDING = ['sales_goal', 'sales_period', 'unpaid_goal', 'latest_pending_sale_confirmation', 'store_goal', 'scope_goal', 'offered_tool', 'historical_date'];

    /** The ones that still wait after a friendly remark. */
    private const LASTING_PENDING = ['sales_goal', 'sales_period', 'unpaid_goal', 'store_goal', 'scope_goal', 'historical_date'];

    private const SALES_PERIODS = ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'last_year'];

    public function __construct(
        private AssistantSalesCalendarDate $salesCalendarDate,
        private AssistantQuickAnswerService $quickAnswers,
    ) {}

    public function forget(Request $request): void
    {
        foreach ([self::VISIT, self::CHAT, self::OPEN_CHAT] as $key) {
            $this->cache($request)->forget($key);
        }
    }

    public function openChatId(Request $request): ?int
    {
        return $this->own($request, self::OPEN_CHAT)['id'] ?? null;
    }

    public function keepOpen(Request $request, int $conversationId): void
    {
        $this->put($request, self::OPEN_CHAT, ['id' => $conversationId]);
    }

    /**
     * Load a saved chat's memory when the Owner moves to a different chat.
     *
     * Follow-up context always restarts; screened public-chat memory comes back
     * only while conversation sharing is enabled.
     *
     * @param  array<string, mixed>|null  $chatMemory
     */
    public function switchTo(Request $request, ?int $conversationId, ?array $chatMemory): void
    {
        if ($this->openChatId($request) === $conversationId) {
            return;
        }

        $this->forget($request);

        if ($conversationId === null) {
            return;
        }

        $this->keepOpen($request, $conversationId);

        if ($this->mayRememberChat() && is_array($chatMemory['chat_history'] ?? null)) {
            $this->put($request, self::CHAT, $chatMemory);
        }
    }

    /** @return array<string, mixed>|null */
    public function visit(Request $request): ?array
    {
        return $this->own($request, self::VISIT);
    }

    /** @return array<string, mixed>|null */
    public function chat(Request $request): ?array
    {
        return $this->mayRememberChat() ? $this->own($request, self::CHAT) : null;
    }

    /**
     * What the next answer may use.
     *
     * @param  array<string, mixed>|null  $visit
     * @param  array<string, mixed>|null  $chat
     * @return array<string, mixed>
     */
    public function contextFor(?array $visit, ?array $chat): array
    {
        $context = $visit ?? [];

        if ($chat === null) {
            return $context;
        }

        $context['chat_history'] = $chat['chat_history'] ?? [];
        $context['store_topic'] = $chat['store_topic'] ?? null;

        if (in_array($chat['preferred_language'] ?? null, ['en', 'ceb'], true)) {
            $context['preferred_language'] = $chat['preferred_language'];
        }

        if (in_array($chat['recent_language'] ?? null, ['en', 'ceb', 'mixed'], true)) {
            $context['recent_language'] = $chat['recent_language'];
        }

        return $context;
    }

    /**
     * Keep what the next question may need from this answer.
     *
     * @param  array<string, mixed>  $result  The answer, still with its visit_context.
     * @param  array<string, mixed>|null  $visit  What was remembered before this question.
     * @param  array<string, mixed>|null  $chat
     */
    public function remember(Request $request, array $result, ?array $visit, ?array $chat): void
    {
        if (! $this->mayRememberChat()) {
            $this->cache($request)->forget(self::CHAT);
        } elseif (($nextChat = $this->nextChat($result, $chat)) !== null) {
            $this->put($request, self::CHAT, $nextChat);
        }

        $nextVisit = $this->nextVisit($result, $visit);

        if ($nextVisit === null) {
            $this->cache($request)->forget(self::VISIT);
        } else {
            $this->put($request, self::VISIT, $nextVisit);
        }
    }

    /**
     * The screened public-chat memory to keep with the saved chat, without the session owner marker.
     *
     * @return array<string, mixed>|null
     */
    public function chatToSave(Request $request): ?array
    {
        $chat = $this->own($request, self::CHAT);
        unset($chat['owner_id']);

        return $chat;
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>|null  $chat
     * @return array<string, mixed>|null Null leaves the remembered chat as it is.
     */
    private function nextChat(array $result, ?array $chat): ?array
    {
        $said = $result['visit_context'] ?? [];
        $isChat = $result['status'] === 'general_chat' && is_array($said['chat_history'] ?? null);

        if (! $isChat && $result['status'] === 'unavailable' && $chat !== null) {
            return $chat;
        }

        if (! $isChat && $chat === null && ! in_array($result['status'], ['answered', 'clarification'], true)) {
            return null;
        }

        $preferredLanguage = $said['preferred_language'] ?? $chat['preferred_language'] ?? null;
        $recentLanguage = $said['recent_language'] ?? $chat['recent_language'] ?? null;

        return [
            'chat_history' => $isChat ? $said['chat_history'] : ($chat['chat_history'] ?? []),
            'store_topic' => $isChat ? null : $this->storeTopic($said, $chat !== null),
            'preferred_language' => in_array($preferredLanguage, ['en', 'ceb'], true) ? $preferredLanguage : null,
            'recent_language' => in_array($recentLanguage, ['en', 'ceb', 'mixed'], true) ? $recentLanguage : null,
        ];
    }

    /** @param  array<string, mixed>  $said */
    private function storeTopic(array $said, bool $isChatting): ?string
    {
        $intent = $said['intent'] ?? null;
        $pending = $said['pending'] ?? null;

        return match (true) {
            ($said['store_topic'] ?? null) === 'unpaid', in_array($intent, ['unpaid_summary', 'historical_unpaid_summary'], true), in_array($pending, ['unpaid_goal', 'latest_pending_sale_confirmation'], true) => 'unpaid',
            in_array($intent, ['sales_summary', 'best_sellers'], true), in_array($pending, ['sales_goal', 'sales_period'], true) => 'sales',
            in_array($intent, ['inventory_summary', 'low_stock', 'historical_inventory_summary'], true) => 'inventory',
            $intent === 'collection_dates' => 'collections',
            $intent === 'current_activity' => 'activity',
            default => $isChatting ? 'other' : null,
        };
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>|null  $visit
     * @return array<string, mixed>|null Null forgets the last topic.
     */
    private function nextVisit(array $result, ?array $visit): ?array
    {
        $status = $result['status'];
        $said = $result['visit_context'] ?? [];

        if ($status === 'unavailable' && $visit !== null) {
            return $visit;
        }

        if ($status === 'answered' && isset($said['intent'])) {
            return $this->afterAnswer($said);
        }

        if ($status === 'clarification' && ($asked = $this->afterClarification($said)) !== null) {
            return $asked;
        }

        $isRemark = $status === 'social' || ($said['social'] ?? false);
        $waitsFor = $visit['pending'] ?? null;

        if ($isRemark && (($this->quickContext($visit) !== [] && isset($visit['intent']))
            || in_array($visit['intent'] ?? null, self::LASTING_INTENTS, true))) {
            return [...$this->quickContext($visit), ...$this->topicOf($visit)];
        }

        if (($status === 'social' || ($status === 'general_chat' && $this->mayRememberChat()))
            && in_array($waitsFor, self::LASTING_PENDING, true)) {
            return $this->waiting($visit);
        }

        if ($status === 'general_chat' && ($said['chat_topic'] ?? null) === 'thrift') {
            return [
                // A friendly aside ("nice!") should not make Maanyag forget what "last month?" refers to.
                ...$this->quickContext($visit),
                ...$this->chatOffer($result['message']),
                'chat_topic' => 'thrift',
            ];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array<string, mixed>
     */
    private function afterAnswer(array $said): array
    {
        $next = [...$this->quickContext($said), ...$this->topicOf($said)];
        $period = $said['period'] ?? null;

        if ($said['intent'] === 'sales_summary' && in_array($period, self::SALES_PERIODS, true)) {
            $next['period'] = $period;
        } elseif ($said['intent'] === 'sales_summary' && $period === 'specific_date'
            && $this->salesCalendarDate->validDate($said['date'] ?? null, now('Asia/Manila'))) {
            $next = [...$next, 'period' => $period, 'date' => $said['date']];
        }

        return $next;
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array<string, mixed>|null
     */
    private function afterClarification(array $said): ?array
    {
        if (in_array($said['pending'] ?? null, self::PENDING, true)) {
            return $this->waiting($said);
        }

        $history = $this->historicalContext($said);

        return $history === [] ? null : $history;
    }

    /**
     * The question Maanyag asked back, with what it needs once the Owner replies.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function waiting(array $context): array
    {
        return [
            ...$this->historicalContext($context),
            'pending' => $context['pending'],
            ...($context['pending'] === 'store_goal' ? ['period' => $context['period'] ?? null] : []),
            ...($context['pending'] === 'offered_tool' ? ['offer' => $context['offer'] ?? null] : []),
            ...(in_array($context['reply_language'] ?? null, ['en', 'ceb', 'mixed'], true) ? ['reply_language' => $context['reply_language']] : []),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{intent: string, date?: string}
     */
    private function topicOf(array $context): array
    {
        $history = $this->historicalContext($context);

        return $history !== [] ? $history : ['intent' => $context['intent']];
    }

    /** @return array{chat_offer?: array{topic: string, period: ?string}} */
    private function chatOffer(string $reply): array
    {
        $offer = config('assistant.quick_answers', true) ? $this->quickAnswers->offeredTopic($reply) : null;

        return $offer === null ? [] : ['chat_offer' => $offer];
    }

    /**
     * Keep only the topic, period and product IDs of the last quick answer, for short follow-ups.
     *
     * @param  array<string, mixed>|null  $context
     * @return array{quick?: array{topic: string, period?: string, products?: list<int>}}
     */
    private function quickContext(?array $context): array
    {
        $quick = $context['quick'] ?? null;

        if (! is_array($quick) || ! is_string($quick['topic'] ?? null)) {
            return [];
        }

        return ['quick' => [
            'topic' => $quick['topic'],
            ...(is_string($quick['period'] ?? null) ? ['period' => $quick['period']] : []),
            ...(is_array($quick['products'] ?? null) ? ['products' => array_values(array_filter($quick['products'], is_int(...)))] : []),
        ]];
    }

    /**
     * Keep only a historical tool intent and a valid completed past date.
     *
     * @param  array<string, mixed>  $context
     * @return array{intent?: string, date?: string}
     */
    private function historicalContext(array $context): array
    {
        $intent = $context['intent'] ?? null;

        if (! in_array($intent, ['historical_inventory_summary', 'historical_unpaid_summary'], true)) {
            return [];
        }

        $history = ['intent' => $intent];
        $date = $context['date'] ?? null;
        $now = now('Asia/Manila');

        if ($this->salesCalendarDate->validDate($date, $now) && $date < $now->toDateString()) {
            $history['date'] = $date;
        }

        return $history;
    }

    private function mayRememberChat(): bool
    {
        return (bool) config('services.gemini.allow_conversation', false);
    }

    /** @return array<string, mixed>|null Only what this same user left there. */
    private function own(Request $request, string $key): ?array
    {
        $value = $this->cache($request)->get($key);

        return is_array($value) && ($value['owner_id'] ?? null) === $request->user()->id ? $value : null;
    }

    /** @param  array<string, mixed>  $value */
    private function put(Request $request, string $key, array $value): void
    {
        $this->cache($request)->put($key, ['owner_id' => $request->user()->id, ...array_diff_key($value, ['owner_id' => null])], now()->addMinutes(self::MINUTES));
    }

    private function cache(Request $request): Repository
    {
        return $request->session()->cache();
    }
}
