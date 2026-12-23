<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssistantRequest;
use App\Models\AssistantConversation;
use App\Services\Assistant\AssistantAnswerService;
use App\Services\Assistant\AssistantChatTitleService;
use App\Services\Assistant\AssistantMoodService;
use App\Services\Assistant\AssistantQuickAnswerService;
use App\Services\Assistant\AssistantSafeChatService;
use App\Services\Assistant\AssistantSavedChatService;
use App\Services\Assistant\AssistantSavedReportService;
use App\Services\Assistant\AssistantStoreChatService;
use App\Services\Assistant\AssistantTurnMemory;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AssistantController extends Controller
{
    public function index(Request $request, AssistantSavedChatService $savedChats, AssistantSavedReportService $savedReports, AssistantTurnMemory $memory): View
    {
        $memory->forget($request);

        return view('assistant.index', [
            'conversations' => $savedChats->recentFor($request->user()),
            'savedReports' => $savedReports->listFor($request->user()),
        ]);
    }

    /**
     * Reopen a saved chat and continue it where the Owner left off.
     */
    public function show(Request $request, AssistantConversation $conversation, AssistantSavedChatService $savedChats, AssistantSavedReportService $savedReports, AssistantTurnMemory $memory): View
    {
        $savedConversation = $savedChats->findFor($request->user(), $conversation->id);
        abort_if($savedConversation === null, 404);

        $memory->switchTo($request, $savedConversation->id, $savedConversation->chat_memory);

        return view('assistant.index', [
            'conversation' => $savedConversation,
            'savedMessages' => $savedConversation->messages()->get(),
            'conversations' => $savedChats->recentFor($request->user()),
            'savedReports' => $savedReports->listFor($request->user()),
        ]);
    }

    public function ask(AssistantRequest $request, AssistantAnswerService $answerService, AssistantTurnMemory $memory, AssistantMoodService $moodService, AssistantSavedChatService $savedChats, AssistantQuickAnswerService $quickAnswers, AssistantStoreChatService $storeChat, AssistantSavedReportService $savedReports, AssistantChatTitleService $chatTitles): View|JsonResponse
    {
        /** @var array{question: string, conversation?: int|string|null} $validated */
        $validated = $request->validated();
        if ($request->has('conversation')) {
            $conversation = $savedChats->findFor($request->user(), $validated['conversation'] ?? null);
            $memory->switchTo($request, $conversation?->id, $conversation?->chat_memory);
        } else {
            $openChatId = $memory->openChatId($request);
            $conversation = $openChatId === null ? null : $savedChats->findFor($request->user(), $openChatId);
        }

        $visit = $memory->visit($request);
        $chat = $memory->chat($request);
        $context = $memory->contextFor($visit, $chat);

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

        $memory->remember($request, $result, $visit, $chat);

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

        $conversation = $savedChats->record($request->user(), $conversation, $validated['question'], $result, $isPrivateDetail, $memory->chatToSave($request));
        $reportMessageId = $conversation !== null && isset($result['download_options']) ? $conversation->messages()->max('id') : null;
        $isSavedReport = $reportMessageId !== null && $savedReports->holds($request->user(), $result['download_options']);
        unset($result['download_options']);

        if ($conversation !== null) {
            $memory->keepOpen($request, $conversation->id);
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
}
