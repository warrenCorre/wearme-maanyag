<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssistantConversationRenameRequest;
use App\Models\AssistantConversation;
use App\Services\AssistantChatTitleService;
use App\Services\AssistantSavedChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Rename and delete the Store Owner's saved Maanyag chats, one at a time or all together.
 */
class AssistantConversationController extends Controller
{
    public function update(AssistantConversationRenameRequest $request, AssistantConversation $conversation, AssistantSavedChatService $savedChats): RedirectResponse|JsonResponse
    {
        $savedConversation = $savedChats->findFor($request->user(), $conversation->id);
        abort_if($savedConversation === null, 404);

        $savedConversation->forceFill(['title' => $request->validated('title')])->save();

        if ($request->expectsJson()) {
            return response()->json(['conversation' => ['id' => $savedConversation->id, 'title' => $savedConversation->title]]);
        }

        return redirect()->route('assistant.chats.show', $savedConversation)->with('status', 'Chat renamed.');
    }

    /**
     * Name a new chat after its topic. The page asks for this once Maanyag's answer is shown.
     */
    public function title(Request $request, AssistantConversation $conversation, AssistantSavedChatService $savedChats, AssistantChatTitleService $titles): JsonResponse
    {
        $savedConversation = $savedChats->findFor($request->user(), $conversation->id);
        abort_if($savedConversation === null, 404);

        return response()->json(['conversation' => ['id' => $savedConversation->id, 'title' => $titles->name($savedConversation)]]);
    }

    public function destroy(Request $request, AssistantConversation $conversation): RedirectResponse
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);

        $active = $request->session()->cache()->get('assistant.active_conversation');

        if (is_array($active) && ($active['id'] ?? null) === $conversation->id) {
            $this->forgetOpenChat($request);
        }

        $conversation->delete();

        return redirect()->route('assistant.index')->with('status', 'Chat deleted.');
    }

    public function clear(Request $request, AssistantSavedChatService $savedChats): RedirectResponse
    {
        $deleted = $savedChats->deleteAllFor($request->user());
        $this->forgetOpenChat($request);

        return redirect()->route('profile.settings.edit')
            ->with('status', $deleted > 0 ? 'All your saved chats were deleted.' : 'You had no saved chats.');
    }

    private function forgetOpenChat(Request $request): void
    {
        $request->session()->cache()->forget('assistant.visit_context');
        $request->session()->cache()->forget('assistant.public_chat_history');
        $request->session()->cache()->forget('assistant.active_conversation');
    }
}
