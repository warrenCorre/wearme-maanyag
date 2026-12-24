<?php

namespace App\Services\Assistant;

use App\Services\GeminiClient;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use LogicException;
use RuntimeException;

class AssistantAnswerService
{
    public function __construct(
        private AssistantQuestionPolicy $questionPolicy,
        private AssistantContextService $contextService,
        private AssistantPromptBuilder $promptBuilder,
        private GeminiClient $geminiClient,
        private AssistantResponseValidator $responseValidator,
        private AssistantConversationService $conversationService,
        private AssistantLatestUnpaidSaleService $latestUnpaidSaleService,
        private AssistantDamagedAdjustmentService $damagedAdjustmentService,
        private AssistantStockAdjustmentService $stockAdjustmentService,
        private AssistantSafeChatService $safeChatService,
        private AssistantStoreTurnScreen $storeTurnScreen,
        private AssistantModelIntentService $modelIntentService,
        private AssistantVerifiedFallback $verifiedFallback,
        private AssistantCurrentActivityService $currentActivityService,
        private AssistantAgenticTurnService $agenticTurnService,
    ) {}

    /**
     * @return array{
     *     status: 'declined'|'disabled'|'answered'|'social'|'general_chat'|'clarification'|'refused'|'invalid'|'unavailable'|'evaluation',
     *     message: string,
     *     sources?: array<int, array{type: string, label: string, as_of: string}>,
     *     answer_type?: string,
     *     confidence?: string,
     *     evaluation?: array{intent: string, period: ?string, date: ?string, clarification: ?string},
     *     visit_context?: array{intent?: string, pending?: string, period?: ?string, chat_topic?: string, store_topic?: string, chat_history?: list<array{turn: string, reply: string}>, social?: bool}
     * }
     */
    public function answer(string $question, ?CarbonInterface $referenceDate = null, ?array $visitContext = null, bool $routingOnly = false, ?string $flow = null): array
    {
        if (($flow ?? config('assistant.mode', 'legacy')) === 'agentic'
            && ($flow !== null || (config('services.gemini.allow_conversation', false)
                && config('services.gemini.allow_store_data', false)))) {
            return $this->agenticTurnService->answer($question, $referenceDate, $visitContext, $routingOnly);
        }

        $decision = $this->questionPolicy->evaluate($question, $referenceDate, $visitContext);
        $screened = $this->storeTurnScreen->screen($question);
        $knownBestSellerQuestion = $decision['allowed'] && $decision['intent'] === 'best_sellers';
        $interpretationFailed = false;

        if (! $decision['allowed'] && $screened !== null && $screened['corrected']) {
            $decision = $this->questionPolicy->evaluate($screened['turn'], $referenceDate, $visitContext);
        }

        if (! $decision['allowed'] && ($visitContext['intent'] ?? null) === 'sales_summary'
            && ($visitContext['pending'] ?? null) === null
            && ($followUp = $this->storeTurnScreen->screenSalesFollowUp($question)) !== null) {
            $canonicalQuestion = 'Show me sales for '.$followUp['period'];
            $modelQuestion = $this->modelIntentService->suggestSalesFollowUp($question);
            $decision = $this->questionPolicy->evaluate($modelQuestion ?? $canonicalQuestion, $referenceDate);
        }

        if ($screened !== null && (($decision['model_candidate'] ?? false)
            || ($decision['allowed'] && ! $screened['corrected'] && in_array($decision['intent'], [
                'sales_summary', 'inventory_summary', 'low_stock', 'collection_dates', 'unpaid_summary',
            ], true)))) {
            $suggestion = $this->modelIntentService->suggestWithStatus($question);
            $canonicalQuestion = $suggestion['question'] ?? null;
            $interpretationFailed = $suggestion['unavailable'] ?? false;

            if ($canonicalQuestion !== null) {
                $modelDecision = $this->questionPolicy->evaluate($canonicalQuestion, $referenceDate, $visitContext);

                if ($modelDecision['allowed'] && (! $decision['allowed']
                    || ($modelDecision['intent'] === $decision['intent']
                        && $modelDecision['period'] === $decision['period']
                        && $modelDecision['date'] === $decision['date']))) {
                    $decision = $modelDecision;
                }
            }
        }

        $pendingStoreGoal = ($visitContext['pending'] ?? null) === 'store_goal';
        $pendingPeriod = $pendingStoreGoal && is_string($visitContext['period'] ?? null)
            ? ($this->storeTurnScreen->screenSalesFollowUp('what about '.$visitContext['period'])['period'] ?? null)
            : null;
        $pendingGoal = in_array($visitContext['pending'] ?? null, ['sales_goal', 'sales_period', 'unpaid_goal'], true)
            ? $visitContext['pending'] : null;

        if (($decision['model_candidate'] ?? false) && $screened === null
            && ($visitContext['pending'] ?? null) === null
            && ($visitContext['intent'] ?? null) === null
            && ($visitContext['store_topic'] ?? null) === null
            && config('services.gemini.allow_conversation', false)
            && ($chatTurn = $this->safeChatService->screenedFollowUp($question, $visitContext['chat_history'] ?? [])) !== null) {
            $decision = ['allowed' => true, 'intent' => 'general_chat', 'chat_turn' => $chatTurn];
        }

        if ((($decision['model_candidate'] ?? false) && $screened === null)
            || ($pendingStoreGoal && $decision['intent'] === 'clarification')) {
            $natural = $this->modelIntentService->interpret($question, $pendingPeriod, $pendingGoal);

            if ($natural['unavailable'] ?? false) {
                $interpretationFailed = true;
                $natural = null;
            }

            if (isset($natural['chat_turn'])) {
                $decision = ['allowed' => true, 'intent' => 'general_chat', 'chat_turn' => $natural['chat_turn']];
            } elseif ($natural !== null && $natural['question'] === null) {
                return $this->clarify('store_goal', $natural['period']);
            } elseif ($natural !== null) {
                $decision = $this->questionPolicy->evaluate($natural['question'], $referenceDate);
            } elseif ($pendingPeriod !== null && ($decision['clarification'] ?? null) === 'sales_period') {
                $decision = $this->questionPolicy->evaluate('Show me sales for '.$pendingPeriod, $referenceDate);
            }
        }

        if (! $decision['allowed']) {
            if ($interpretationFailed) {
                if ($pendingStoreGoal || $pendingGoal !== null) {
                    return $this->clarify($pendingGoal ?? 'store_goal', $pendingPeriod);
                }

                if ($screened === null && config('services.gemini.allow_conversation', false)
                    && $this->safeChatService->screenedTurn($question) !== null) {
                    return [
                        'status' => 'unavailable',
                        'message' => AssistantSafeChatService::TEMPORARY_UNAVAILABLE_MESSAGE,
                    ];
                }

                return [
                    'status' => 'unavailable',
                    'message' => "I couldn't understand that just now. You can say hi or ask something like: Show me sales for this month, Summarize inventory status, or List low-stock products.",
                ];
            }

            return [
                'status' => 'declined',
                'message' => $decision['reason'] ?? 'Sorry, I can\'t help with that one yet.',
            ];
        }

        if ($routingOnly) {
            $intent = $decision['intent'];

            if (! in_array($intent, ['local_social', 'general_chat', 'clarification', 'latest_unpaid_sale'], true)
                && ! config('services.gemini.allow_store_data', false)) {
                return ['status' => 'disabled', 'message' => 'Store numbers are paused right now, so I can\'t look that up. I\'m still happy to chat.'];
            }

            return [
                'status' => 'evaluation',
                'message' => '',
                'evaluation' => [
                    'intent' => $intent,
                    'period' => $decision['period'] ?? null,
                    'date' => $decision['date'] ?? null,
                    'clarification' => $decision['clarification'] ?? null,
                ],
                'visit_context' => match ($intent) {
                    'clarification' => ['pending' => $decision['clarification']],
                    'general_chat' => ['chat_topic' => 'thrift'],
                    'local_social' => [],
                    default => ['intent' => $intent],
                },
            ];
        }

        if ($decision['intent'] === 'local_social'
            && $decision['social_reply'] !== 'cancel_latest_pending_sale'
            && config('services.gemini.allow_conversation', false)
            && ($chatTurn = $this->safeChatService->screenedTurn($question)) !== null) {
            $decision = ['allowed' => true, 'intent' => 'general_chat', 'chat_turn' => $chatTurn, 'social_reply' => $decision['social_reply']];
        }

        if ($decision['intent'] === 'local_social') {
            if ($decision['social_reply'] === 'cancel_latest_pending_sale') {
                return ['status' => 'social', 'message' => "Okay, I won't look up a sale."];
            }

            return [
                'status' => 'social',
                'message' => $this->conversationService->reply('social', $decision['social_reply']) ?? match ($decision['social_reply']) {
                    'hi' => 'Hi! I\'m Maanyag. Happy to chat or help with a question about your store.',
                    'hello' => 'Hello! Nice to hear from you. Want to chat, or ask me about your store?',
                    'hey' => 'Hey! I\'m here for a quick chat or a question about your store.',
                    'morning' => 'Good morning! I\'m here for a quick chat or a question about your store.',
                    'afternoon' => 'Good afternoon! I\'m here for a quick chat or a question about your store.',
                    'evening' => 'Good evening! I\'m here for a quick chat or a question about your store.',
                    'thanks' => 'You\'re welcome! I\'m here if you want to ask about your store.',
                    'check_in' => 'Thanks for checking in! I\'m here and ready to help with your store questions.',
                    'help' => 'I\'m Maanyag. I can chat and answer questions about your store using your records. I can\'t change records or answer unrelated questions.',
                    'goodbye' => 'Take care! Come back whenever you have a question about your store.',
                    'joke' => 'A little store-themed joke: Why did the hanger stay calm? It knew how to hang in there.',
                    default => 'Hi! I\'m Maanyag. How can I help with your store today?',
                },
            ];
        }

        if ($decision['intent'] === 'general_chat') {
            $conversationEnabled = config('services.gemini.allow_conversation', false);
            $history = $conversationEnabled
                ? $this->safeChatService->screenedHistory($visitContext['chat_history'] ?? []) : [];

            if (count($history) >= AssistantSafeChatService::MAX_CHAT_EXCHANGES) {
                return [
                    'status' => 'general_chat',
                    'message' => 'This chat has gotten pretty long. Please start a New Chat to keep going.',
                    'visit_context' => ['chat_topic' => 'thrift', 'chat_history' => $history],
                ];
            }

            $turn = $decision['chat_turn'];
            $storeTopic = is_string($visitContext['store_topic'] ?? null) ? $visitContext['store_topic'] : null;
            $chatResult = $this->safeChatService->replyWithStatus($turn, $history, $storeTopic);

            if ($chatResult['status'] === 'unavailable') {
                return ['status' => 'unavailable', 'message' => $chatResult['message']];
            }

            $reply = $chatResult['message'];

            if ($conversationEnabled) {
                $history[] = ['turn' => $turn, 'reply' => $reply];
            }

            return [
                'status' => 'general_chat',
                'message' => $reply,
                'visit_context' => [
                    'chat_topic' => 'thrift',
                    ...($conversationEnabled ? ['chat_history' => $history] : []),
                    ...(isset($decision['social_reply']) ? ['social' => true] : []),
                ],
            ];
        }

        if ($decision['intent'] === 'clarification') {
            $topic = $decision['clarification'];

            return $this->clarify($topic, message: $this->conversationService->reply('clarification', $topic));
        }

        if ($decision['intent'] === 'latest_unpaid_sale') {
            return [
                'status' => 'answered',
                'message' => $this->latestUnpaidSaleService->answer(),
                'visit_context' => ['store_topic' => 'unpaid', 'private_detail' => true],
            ];
        }

        if (! config('services.gemini.allow_store_data', false)) {
            return [
                'status' => 'disabled',
                'message' => 'Store numbers are paused right now, so I can\'t look that up. I\'m still happy to chat.',
            ];
        }

        if ($decision['intent'] === 'current_activity') {
            $activityDate = CarbonImmutable::instance($referenceDate ?? CarbonImmutable::now('Asia/Manila'))
                ->setTimezone('Asia/Manila')->toDateString();

            return [
                'status' => 'answered',
                'message' => $this->currentActivityService->answer($referenceDate),
                'sources' => [[
                    'type' => 'recorded_activity',
                    'label' => 'Today\'s store activity',
                    'as_of' => $activityDate,
                ]],
                'answer_type' => 'fact',
                'confidence' => 'high',
                'visit_context' => ['intent' => 'current_activity'],
            ];
        }

        $adjustmentSourceDate = CarbonImmutable::instance($referenceDate ?? CarbonImmutable::today())->toDateString();

        if ($decision['intent'] === 'damaged_adjustments') {
            return [
                'status' => 'answered',
                'message' => $this->damagedAdjustmentService->answer($decision['period'], CarbonImmutable::parse($decision['date'])),
                'sources' => [[
                    'type' => 'inventory_adjustments',
                    'label' => 'Damaged-item records',
                    'as_of' => $adjustmentSourceDate,
                ]],
                'answer_type' => 'fact',
                'confidence' => 'high',
                'visit_context' => ['intent' => 'damaged_adjustments'],
            ];
        }

        if ($decision['intent'] === 'stock_adjustments') {
            return [
                'status' => 'answered',
                'message' => $this->stockAdjustmentService->answer($decision['period'], CarbonImmutable::parse($decision['date'])),
                'sources' => [[
                    'type' => 'inventory_adjustments',
                    'label' => 'Stock adjustment records',
                    'as_of' => $adjustmentSourceDate,
                ]],
                'answer_type' => 'fact',
                'confidence' => 'high',
                'visit_context' => ['intent' => 'stock_adjustments'],
            ];
        }

        $date = CarbonImmutable::parse($decision['date']);
        $intent = $decision['intent'] ?? '';
        $context = $this->contextService->build($decision['period'] ?? 'monthly', $date);
        $relevantContext = $this->contextForIntent($context, $intent);
        $allowedSources = $this->responseValidator->allowedSourcesFor($intent, $context);

        if ($intent === 'best_sellers' && ($context['best_sellers'] ?? null) === [] && count($allowedSources) === 1) {
            return [
                'status' => 'answered',
                'message' => 'There are no paid sales yet, so I can\'t rank your best sellers.',
                'sources' => $allowedSources,
                'answer_type' => 'fact',
                'confidence' => 'high',
                'visit_context' => ['intent' => $intent],
            ];
        }

        if ($knownBestSellerQuestion && $screened !== null && ($context['best_sellers'] ?? []) !== []) {
            $canonicalQuestion = $this->modelIntentService->suggest($question);

            if ($canonicalQuestion !== null) {
                $modelDecision = $this->questionPolicy->evaluate($canonicalQuestion, $referenceDate, $visitContext);

                if ($modelDecision['allowed'] && $modelDecision['intent'] === $decision['intent']
                    && $modelDecision['period'] === $decision['period']
                    && $modelDecision['date'] === $decision['date']) {
                    $decision = $modelDecision;
                }
            }
        }

        if (! config('assistant.send_store_results_to_gemini', false)
            || ! config('assistant.store_sharing_reviewed', false)) {
            return $this->verifiedFallback->answer($decision, $relevantContext, $allowedSources) ?? [
                'status' => 'unavailable',
                'message' => 'Sorry, I can\'t check your store records right now. Please try again in a moment.',
            ];
        }

        $relevantContext['allowed_sources'] = $allowedSources;
        $prompt = $this->promptBuilder->build($decision['safe_question'] ?? '', $relevantContext);

        try {
            $rawResponse = $this->geminiClient->generateText(
                $prompt['input'],
                $prompt['system_instruction'],
                AssistantResponseValidator::RESPONSE_SCHEMA,
            );
        } catch (ConnectionException|RequestException|RuntimeException|LogicException) {
            return $this->verifiedFallback->answer($decision, $relevantContext, $allowedSources)
                ?? [
                    'status' => 'unavailable',
                    'message' => 'I\'m having trouble right now. Please try again in a moment.',
                ];
        }

        $validation = $this->responseValidator->validate($rawResponse, $relevantContext, $allowedSources);

        if (! $validation['valid'] || $validation['response'] === null) {
            return $this->verifiedFallback->answer($decision, $relevantContext, $allowedSources) ?? [
                'status' => 'invalid',
                'message' => 'I couldn\'t get a reliable answer just now. Please try again.',
            ];
        }

        $response = $validation['response'];

        return [
            'status' => $response['refusal'] ? 'refused' : 'answered',
            'message' => $response['answer'],
            'sources' => $response['sources'],
            'answer_type' => $response['answer_type'],
            'confidence' => $response['confidence'],
            ...(! $response['refusal'] ? ['visit_context' => ['intent' => $intent]] : []),
        ];
    }

    /** @return array{status: 'clarification', message: string, visit_context: array{pending: string, period?: ?string}} */
    private function clarify(string $topic, ?string $period = null, ?string $message = null): array
    {
        return [
            'status' => 'clarification',
            'message' => $message ?? match ($topic) {
                'sales_goal' => 'For sales, would you like totals, transaction counts, best sellers, or unpaid balances?',
                'sales_period' => 'Which period for sales totals: today, yesterday, this week, last week, this month, last month, this year, or last year?',
                'unpaid_goal' => 'Do you want the **total of all unpaid balances**, or just the **latest unpaid sale**? I can show either one.',
                'latest_pending_sale_confirmation' => 'Do you want me to look up the **latest unpaid sale**? Reply yes to look it up, or no to cancel.',
                'store_goal' => $period !== null
                    ? 'For '.$period.', would you like sales totals or transaction counts?'
                    : 'What would you like to check: sales, inventory, low stock, best sellers, collections, or unpaid balances?',
            },
            'visit_context' => ['pending' => $topic, ...($topic === 'store_goal' ? ['period' => $period] : [])],
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function contextForIntent(array $context, string $intent): array
    {
        $payload = match ($intent) {
            'sales_summary' => $this->withScope(
                ['sales' => $context['sales'] ?? []],
                $context,
                'sales',
            ),
            'inventory_summary' => [
                'inventory' => [
                    'stats' => $context['inventory']['stats'] ?? [],
                ],
            ],
            'low_stock' => [
                'inventory' => [
                    'low_stock_products' => $context['inventory']['low_stock_products'] ?? null,
                ],
            ],
            'best_sellers' => $this->withScope(
                ['best_sellers' => $context['best_sellers'] ?? null],
                $context,
                'best_sellers',
            ),
            'collection_dates' => $this->withScope(
                ['collection_dates' => $context['collection_dates'] ?? null],
                $context,
                'collection_dates',
            ),
            'unpaid_summary' => $this->withScope(
                ['unpaid_summary' => $context['unpaid_summary'] ?? []],
                $context,
                'unpaid_summary',
            ),
            default => [],
        };

        return $this->withAsOf($payload, $context, $intent);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function withAsOf(array $payload, array $context, string $intent): array
    {
        $key = match ($intent) {
            'sales_summary' => 'sales',
            'inventory_summary', 'low_stock' => 'inventory',
            'best_sellers' => 'best_sellers',
            'unpaid_summary' => 'unpaid_summary',
            'collection_dates' => 'collection_dates',
            default => null,
        };

        if ($key === null) {
            return $payload;
        }

        $asOf = is_array($context['as_of'] ?? null) ? $context['as_of'] : [];

        if (is_string($asOf[$key] ?? null)) {
            $payload['as_of'] = [$key => $asOf[$key]];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function withScope(array $payload, array $context, string $key): array
    {
        $scopes = is_array($context['scopes'] ?? null) ? $context['scopes'] : [];
        $scope = $scopes[$key] ?? null;

        if (is_string($scope) && $scope !== '') {
            $payload['scopes'] = [$key => $scope];
        }

        return $payload;
    }
}
