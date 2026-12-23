<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssistantRequest;
use App\Models\AssistantConversation;
use App\Services\AssistantAnswerService;
use App\Services\AssistantChatTitleService;
use App\Services\AssistantMoodService;
use App\Services\AssistantQuickAnswerService;
use App\Services\AssistantSafeChatService;
use App\Services\AssistantSalesCalendarDate;
use App\Services\AssistantSavedChatService;
use App\Services\AssistantSavedReportService;
use App\Services\AssistantStoreChatService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AssistantController extends Controller
{
    public function index(Request $request, AssistantSavedChatService $savedChats, AssistantSavedReportService $savedReports): View
    {
        $request->session()->cache()->forget('assistant.visit_context');
        $request->session()->cache()->forget('assistant.public_chat_history');
        $request->session()->cache()->forget('assistant.active_conversation');

        return view('assistant.index', [
            'conversations' => $savedChats->recentFor($request->user()),
            'savedReports' => $savedReports->listFor($request->user()),
        ]);
    }

    /**
     * Reopen a saved chat and continue it where the Owner left off.
     */
    public function show(Request $request, AssistantConversation $conversation, AssistantSavedChatService $savedChats, AssistantSavedReportService $savedReports): View
    {
        $savedConversation = $savedChats->findFor($request->user(), $conversation->id);
        abort_if($savedConversation === null, 404);

        $this->switchToConversation($request, $savedConversation->id, $savedConversation->chat_memory);

        return view('assistant.index', [
            'conversation' => $savedConversation,
            'savedMessages' => $savedConversation->messages()->get(),
            'conversations' => $savedChats->recentFor($request->user()),
            'savedReports' => $savedReports->listFor($request->user()),
        ]);
    }

    public function ask(AssistantRequest $request, AssistantAnswerService $answerService, AssistantSalesCalendarDate $salesCalendarDate, AssistantMoodService $moodService, AssistantSavedChatService $savedChats, AssistantQuickAnswerService $quickAnswers, AssistantStoreChatService $storeChat, AssistantSavedReportService $savedReports, AssistantChatTitleService $chatTitles): View|JsonResponse
    {
        /** @var array{question: string, conversation?: int|string|null} $validated */
        $validated = $request->validated();
        if ($request->has('conversation')) {
            $conversation = $savedChats->findFor($request->user(), $validated['conversation'] ?? null);
            $this->switchToConversation($request, $conversation?->id, $conversation?->chat_memory);
        } else {
            $active = $request->session()->cache()->get('assistant.active_conversation');
            $conversation = is_array($active) && ($active['owner_id'] ?? null) === $request->user()->id
                ? $savedChats->findFor($request->user(), $active['id'] ?? null) : null;
        }
        $visitContext = $request->session()->cache()->get('assistant.visit_context');
        $trustedVisitContext = is_array($visitContext) && ($visitContext['owner_id'] ?? null) === $request->user()->id
            ? $visitContext : null;
        $publicChat = $request->session()->cache()->get('assistant.public_chat_history');
        $trustedPublicChat = config('services.gemini.allow_conversation', false)
            && is_array($publicChat) && ($publicChat['owner_id'] ?? null) === $request->user()->id
            ? $publicChat : null;
        $context = $trustedVisitContext ?? [];

        if ($trustedPublicChat !== null) {
            $context['chat_history'] = $trustedPublicChat['chat_history'] ?? [];
            $context['store_topic'] = $trustedPublicChat['store_topic'] ?? null;
            if (in_array($trustedPublicChat['preferred_language'] ?? null, ['en', 'ceb'], true)) {
                $context['preferred_language'] = $trustedPublicChat['preferred_language'];
            }
            if (in_array($trustedPublicChat['recent_language'] ?? null, ['en', 'ceb', 'mixed'], true)) {
                $context['recent_language'] = $trustedPublicChat['recent_language'];
            }
        }

        if ($conversation !== null && $storeChat->isEnabled()) {
            $context['transcript'] = $savedChats->transcriptFor($conversation);
            $context['last_file'] = $savedChats->lastFileFor($conversation);
        }

        $savedReport = $savedReports->askedFor($request->user(), $validated['question']);
        $result = $savedReport !== null
            ? $storeChat->remake($savedReport->options, $validated['question'], $context === [] ? null : $context, CarbonImmutable::now('Asia/Manila'))
            : $answerService->answer(
                $validated['question'],
                null,
                $context === [] ? null : $context,
            );

        $request->session()->cache()->forget('assistant.visit_context');
        $preferredLanguage = $result['visit_context']['preferred_language'] ?? $trustedPublicChat['preferred_language'] ?? null;
        if (! in_array($preferredLanguage, ['en', 'ceb'], true)) {
            $preferredLanguage = null;
        }
        $recentLanguage = $result['visit_context']['recent_language'] ?? $trustedPublicChat['recent_language'] ?? null;
        if (! in_array($recentLanguage, ['en', 'ceb', 'mixed'], true)) {
            $recentLanguage = null;
        }

        if (! config('services.gemini.allow_conversation', false)) {
            $request->session()->cache()->forget('assistant.public_chat_history');
        } elseif ($result['status'] === 'general_chat' && is_array($result['visit_context']['chat_history'] ?? null)) {
            $request->session()->cache()->put('assistant.public_chat_history', [
                'owner_id' => $request->user()->id,
                'chat_history' => $result['visit_context']['chat_history'],
                'store_topic' => null,
                'preferred_language' => $preferredLanguage,
                'recent_language' => $recentLanguage,
            ], now()->addMinutes(20));
        } elseif ($result['status'] === 'unavailable' && $trustedPublicChat !== null) {
            $request->session()->cache()->put('assistant.public_chat_history', $trustedPublicChat, now()->addMinutes(20));
        } elseif ($trustedPublicChat !== null || in_array($result['status'], ['answered', 'clarification'], true)) {
            $intent = $result['visit_context']['intent'] ?? null;
            $pending = $result['visit_context']['pending'] ?? null;
            $storeTopic = match (true) {
                ($result['visit_context']['store_topic'] ?? null) === 'unpaid', in_array($intent, ['unpaid_summary', 'historical_unpaid_summary'], true), in_array($pending, ['unpaid_goal', 'latest_pending_sale_confirmation'], true) => 'unpaid',
                in_array($intent, ['sales_summary', 'best_sellers'], true), in_array($pending, ['sales_goal', 'sales_period'], true) => 'sales',
                in_array($intent, ['inventory_summary', 'low_stock', 'historical_inventory_summary'], true) => 'inventory',
                $intent === 'collection_dates' => 'collections',
                $intent === 'current_activity' => 'activity',
                default => $trustedPublicChat !== null ? 'other' : null,
            };

            $request->session()->cache()->put('assistant.public_chat_history', [
                'owner_id' => $request->user()->id,
                'chat_history' => $trustedPublicChat['chat_history'] ?? [],
                'store_topic' => $storeTopic,
                'preferred_language' => $preferredLanguage,
                'recent_language' => $recentLanguage,
            ], now()->addMinutes(20));
        }

        if ($result['status'] === 'unavailable' && $trustedVisitContext !== null) {
            $request->session()->cache()->put('assistant.visit_context', $trustedVisitContext, now()->addMinutes(20));
        } elseif ($result['status'] === 'answered' && isset($result['visit_context']['intent'])) {
            $historicalContext = $this->historicalContext($result['visit_context'] ?? [], $salesCalendarDate);
            $request->session()->cache()->put('assistant.visit_context', [
                'owner_id' => $request->user()->id,
                ...$this->quickContext($result['visit_context']),
                ...($historicalContext !== [] ? $historicalContext : ['intent' => $result['visit_context']['intent']]),
                ...(($result['visit_context']['intent'] === 'sales_summary'
                    && in_array($result['visit_context']['period'] ?? null, ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'last_year'], true))
                    ? ['period' => $result['visit_context']['period']] : []),
                ...(($result['visit_context']['intent'] === 'sales_summary'
                    && ($result['visit_context']['period'] ?? null) === 'specific_date'
                    && $salesCalendarDate->validDate($result['visit_context']['date'] ?? null, now('Asia/Manila')))
                    ? ['period' => 'specific_date', 'date' => $result['visit_context']['date']] : []),
            ], now()->addMinutes(20));
        } elseif ($result['status'] === 'clarification' && in_array($result['visit_context']['pending'] ?? null, [
            'sales_goal', 'sales_period', 'unpaid_goal', 'latest_pending_sale_confirmation', 'store_goal', 'scope_goal', 'offered_tool', 'historical_date',
        ], true)) {
            $request->session()->cache()->put('assistant.visit_context', [
                'owner_id' => $request->user()->id,
                ...$this->historicalContext($result['visit_context'] ?? [], $salesCalendarDate),
                'pending' => $result['visit_context']['pending'],
                ...($result['visit_context']['pending'] === 'store_goal'
                    ? ['period' => $result['visit_context']['period'] ?? null] : []),
                ...($result['visit_context']['pending'] === 'offered_tool'
                    ? ['offer' => $result['visit_context']['offer'] ?? null] : []),
                ...(in_array($result['visit_context']['reply_language'] ?? null, ['en', 'ceb', 'mixed'], true)
                    ? ['reply_language' => $result['visit_context']['reply_language']] : []),
            ], now()->addMinutes(20));
        } elseif ($result['status'] === 'clarification' && $this->historicalContext($result['visit_context'] ?? [], $salesCalendarDate) !== []) {
            $request->session()->cache()->put('assistant.visit_context', [
                'owner_id' => $request->user()->id,
                ...$this->historicalContext($result['visit_context'] ?? [], $salesCalendarDate),
            ], now()->addMinutes(20));
        } elseif (($result['status'] === 'social' || ($result['visit_context']['social'] ?? false))
            && ($this->quickContext($trustedVisitContext) !== [] && isset($trustedVisitContext['intent']) || in_array($trustedVisitContext['intent'] ?? null, [
                'sales_summary', 'inventory_summary', 'low_stock', 'best_sellers', 'collection_dates', 'unpaid_summary', 'damaged_adjustments', 'stock_adjustments', 'current_activity',
                'historical_inventory_summary', 'historical_unpaid_summary',
            ], true))) {
            $historicalContext = $this->historicalContext($trustedVisitContext, $salesCalendarDate);
            $request->session()->cache()->put('assistant.visit_context', [
                'owner_id' => $request->user()->id,
                ...$this->quickContext($trustedVisitContext),
                ...($historicalContext !== [] ? $historicalContext : ['intent' => $trustedVisitContext['intent']]),
            ], now()->addMinutes(20));
        } elseif (($result['status'] === 'social'
            || ($result['status'] === 'general_chat' && config('services.gemini.allow_conversation', false)))
            && in_array($trustedVisitContext['pending'] ?? null, [
                'sales_goal', 'sales_period', 'unpaid_goal', 'store_goal', 'scope_goal', 'historical_date',
            ], true)) {
            $request->session()->cache()->put('assistant.visit_context', [
                'owner_id' => $request->user()->id,
                ...$this->historicalContext($trustedVisitContext, $salesCalendarDate),
                'pending' => $trustedVisitContext['pending'],
                ...($trustedVisitContext['pending'] === 'store_goal'
                    ? ['period' => $trustedVisitContext['period'] ?? null] : []),
                ...(in_array($trustedVisitContext['reply_language'] ?? null, ['en', 'ceb', 'mixed'], true)
                    ? ['reply_language' => $trustedVisitContext['reply_language']] : []),
            ], now()->addMinutes(20));
        } elseif ($result['status'] === 'general_chat' && ($result['visit_context']['chat_topic'] ?? null) === 'thrift') {
            $request->session()->cache()->put('assistant.visit_context', [
                'owner_id' => $request->user()->id,
                // A friendly aside ("nice!") should not make Maanyag forget what "last month?" refers to.
                ...$this->quickContext($trustedVisitContext),
                ...$this->chatOffer($quickAnswers, $result['message']),
                'chat_topic' => 'thrift',
            ], now()->addMinutes(20));
        }

        if ($result['status'] === 'unavailable' && config('assistant.quick_answers', true) && config('services.gemini.allow_store_data', false)
            && $result['message'] === AssistantSafeChatService::TEMPORARY_UNAVAILABLE_MESSAGE) {
            $result['message'] = $quickAnswers->unavailableMessage($validated['question'], $context);
        }

        if ($result['status'] === 'clarification' && config('assistant.quick_answers', true)) {
            $result['message'] = $quickAnswers->plainQuestion($validated['question'], $result['message'], $context);
        }

        if (config('assistant.quick_answers', true) && ! isset($result['suggestions'])
            && ($nextQuestions = $quickAnswers->nextQuestions($validated['question'], $result, $context)) !== []) {
            $result['suggestions'] = $nextQuestions;
        }

        $isPrivateDetail = ($result['visit_context']['private_detail'] ?? false) === true;
        unset($result['visit_context']);
        $result['mood'] = $moodService->moodFor($validated['question'], $result);

        $conversation = $savedChats->record($request->user(), $conversation, $validated['question'], $result, $isPrivateDetail, $this->currentChatMemory($request));
        $reportMessageId = $conversation !== null && isset($result['download_options']) ? $conversation->messages()->max('id') : null;
        $isSavedReport = $reportMessageId !== null && $savedReports->holds($request->user(), $result['download_options']);
        unset($result['download_options']);

        if ($conversation !== null) {
            $request->session()->cache()->put('assistant.active_conversation', [
                'owner_id' => $request->user()->id,
                'id' => $conversation->id,
            ], now()->addMinutes(20));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'result' => $result,
                ...($reportMessageId !== null ? ['report' => ['message' => $reportMessageId, 'is_saved' => $isSavedReport]] : []),
                ...($conversation !== null ? ['conversation' => [
                    'id' => $conversation->id,
                    'title' => $conversation->title,
                    'url' => route('assistant.chats.show', $conversation, false),
                    // Asked for by the page after the answer is shown, so naming the chat never delays it.
                    ...($chatTitles->questionFor($conversation) !== null ? ['title_url' => route('assistant.chats.title', $conversation, false)] : []),
                ]] : []),
            ]);
        }

        return view('assistant.index', [
            'question' => $validated['question'],
            'result' => $result,
            'reportMessageId' => $reportMessageId,
            'isSavedReport' => $isSavedReport,
            'conversation' => $conversation,
            'conversations' => $savedChats->recentFor($request->user()),
            'savedReports' => $savedReports->listFor($request->user()),
        ]);
    }

    /**
     * Load a saved chat's memory when the Owner moves to a different chat.
     *
     * Follow-up context always restarts; screened public-chat memory comes back
     * only while conversation sharing is enabled.
     *
     * @param  array<string, mixed>|null  $chatMemory
     */
    private function switchToConversation(Request $request, ?int $conversationId, ?array $chatMemory): void
    {
        $cache = $request->session()->cache();
        $active = $cache->get('assistant.active_conversation');
        $activeId = is_array($active) && ($active['owner_id'] ?? null) === $request->user()->id ? ($active['id'] ?? null) : null;

        if ($activeId === $conversationId) {
            return;
        }

        $cache->forget('assistant.visit_context');
        $cache->forget('assistant.public_chat_history');
        $cache->forget('assistant.active_conversation');

        if ($conversationId === null) {
            return;
        }

        $cache->put('assistant.active_conversation', [
            'owner_id' => $request->user()->id,
            'id' => $conversationId,
        ], now()->addMinutes(20));

        if (config('services.gemini.allow_conversation', false) && is_array($chatMemory) && is_array($chatMemory['chat_history'] ?? null)) {
            $cache->put('assistant.public_chat_history', [
                ...$chatMemory,
                'owner_id' => $request->user()->id,
            ], now()->addMinutes(20));
        }
    }

    /**
     * The screened public-chat memory to keep with the saved chat, without the session owner marker.
     *
     * @return array<string, mixed>|null
     */
    private function currentChatMemory(Request $request): ?array
    {
        $memory = $request->session()->cache()->get('assistant.public_chat_history');

        if (! is_array($memory) || ($memory['owner_id'] ?? null) !== $request->user()->id) {
            return null;
        }

        unset($memory['owner_id']);

        return $memory;
    }

    /** @return array{chat_offer?: array{topic: string, period: ?string}} */
    private function chatOffer(AssistantQuickAnswerService $quickAnswers, string $reply): array
    {
        $offer = config('assistant.quick_answers', true) ? $quickAnswers->offeredTopic($reply) : null;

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
     * @param  array<string, mixed>|null  $context
     * @return array{intent?: string, date?: string}
     */
    private function historicalContext(?array $context, AssistantSalesCalendarDate $salesCalendarDate): array
    {
        $intent = $context['intent'] ?? null;

        if (! in_array($intent, ['historical_inventory_summary', 'historical_unpaid_summary'], true)) {
            return [];
        }

        $history = ['intent' => $intent];
        $date = $context['date'] ?? null;
        $now = now('Asia/Manila');

        if ($salesCalendarDate->validDate($date, $now) && $date < $now->toDateString()) {
            $history['date'] = $date;
        }

        return $history;
    }
}
