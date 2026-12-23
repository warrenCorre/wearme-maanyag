@extends('layouts.app')

@section('title', 'Maanyag Assistant - Wear Me Maanyag')
@section('page_title')
    Your smart assistant, <span class="text-rose-600">Maanyag!</span>
@endsection
@section('bar_title')
    <span class="text-[15px] sm:text-lg">Your smart assistant, <span class="text-rose-600">Maanyag</span></span>
@endsection

{{-- Android: the page itself gets shorter when the keyboard opens. iPhones need the script below. --}}
@section('viewport', 'width=device-width, initial-scale=1.0, interactive-widget=resizes-content')

@section('content')
    @php
        $starterPrompts = [
            ['label' => 'Generate report', 'question' => 'Make a PDF sales report for this month', 'icon' => 'file-text'],
            ['label' => 'Check inventory', 'question' => 'How is my inventory?', 'icon' => 'package'],
            ['label' => 'Sales insights', 'question' => 'How are sales this month?', 'icon' => 'peso'],
            ['label' => 'Unpaid sales', 'question' => 'How much is still unpaid?', 'icon' => 'unpaid'],
            ['label' => 'Restock first', 'question' => 'What should I restock first?', 'icon' => 'trend'],
            ['label' => 'Best sellers', 'question' => 'What sells best?', 'icon' => 'tag'],
            ['label' => 'Slow items', 'question' => "What isn't selling?", 'icon' => 'clock'],
            ['label' => 'Sales tips', 'question' => 'Any tips to sell more?', 'icon' => 'activity'],
            ['label' => 'Write caption', 'question' => 'Write a short caption for my best seller', 'icon' => 'pencil'],
        ];
        $conversation ??= null;
        $savedMessages ??= collect();
        $conversations ??= collect();
        $savedReports ??= collect();
        $isSavedReport ??= false;
        $reportIsSaved = fn (?array $options): bool => $options !== null && $savedReports->contains(fn ($report): bool => $report->options == \Illuminate\Support\Arr::except($options, 'notes'));
        $activeConversationId = $conversation?->id;
        $hasMessages = isset($result) || $savedMessages->isNotEmpty();
        $todayInManila = now('Asia/Manila')->startOfDay();
        $chatGroups = $conversations->groupBy(
            fn ($chat): string => $chat->last_message_at->gte($todayInManila) ? 'Today' : 'Recents'
        );
        $retentionDays = \App\Models\AssistantConversation::retentionDays();
    @endphp

    {{-- overflow-clip, not hidden: it rounds the corners without stopping the message box from sticking on phones. --}}
    {{-- Laptops: chats beside the conversation. Below that, a full-screen chat like a phone app; the chats slide in from the side (see app.css). --}}
    <div class="grid grid-cols-1 overflow-clip rounded-3xl border border-rose-200 bg-surface shadow-card lg:h-[max(32rem,calc(100dvh-var(--assistant-panel-top,2rem)-1rem))] xl:grid-cols-[17rem_minmax(0,1fr)]" data-assistant-layout>
        <aside id="assistant-chats" class="order-2 flex min-h-0 flex-col border-t border-rose-100 bg-rose-50/50 xl:order-1 xl:border-r xl:border-t-0" aria-label="Maanyag chats" data-assistant-chats>
            <div class="chat-list-head relative px-4 pb-2 pt-5">
                <button class="absolute right-3 top-3.5 flex h-10 w-10 items-center justify-center rounded-xl text-slate-500 transition-colors hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-2 focus-visible:outline-rose-500 xl:hidden" type="button" popovertarget="assistant-chats" popovertargetaction="hide" aria-label="Close chats">
                    <x-icon name="x" class="h-5 w-5" />
                </button>
                <p class="text-center font-display text-lg font-extrabold uppercase tracking-[0.22em] text-slate-900">Maanyag</p>
                <a class="group/new mt-4 flex items-center gap-3 rounded-xl border border-transparent px-3 py-2.5 text-sm font-bold text-slate-800 transition-colors hover:border-rose-200 hover:bg-surface hover:text-rose-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" href="{{ route('assistant.index') }}" data-assistant-new-chat>
                    <svg class="h-5 w-5 shrink-0 text-slate-700 transition-colors group-hover/new:text-rose-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" /><path d="M18.375 2.625a2.121 2.121 0 1 1 3 3L12 15l-4 1 1-4Z" /></svg>
                    New Chat
                </a>
                <p class="mt-2 px-3 text-xs font-medium leading-relaxed text-slate-500">Your chats stay here for {{ $retentionDays }} days. Pick one to continue where you left off.</p>
            </div>

            <nav class="scroll-fade relative min-h-0 flex-1 overflow-y-auto px-2 pb-3 pt-2 [scrollbar-width:thin]" aria-label="Saved chats" data-chat-list data-scroll-fade>
                <section class="{{ $savedReports->isEmpty() ? 'hidden' : '' }} mb-3" data-saved-reports>
                    <h3 class="chat-group-title px-3 pb-1.5 pt-1 text-[11px] font-bold uppercase tracking-wider text-slate-500">Saved reports</h3>
                    <ul class="space-y-0.5" data-saved-report-list>
                        @foreach ($savedReports as $savedReport)
                            <x-assistant.saved-report :report="$savedReport" :conversation="$activeConversationId" />
                        @endforeach
                    </ul>
                </section>
                @foreach ($chatGroups as $groupLabel => $groupChats)
                    <section class="mb-3 last:mb-0" data-chat-group="{{ $groupLabel }}">
                        <h3 class="chat-group-title px-3 pb-1.5 pt-1 text-[11px] font-bold uppercase tracking-wider text-slate-500">{{ $groupLabel }}</h3>
                        <ul class="space-y-0.5" data-chat-group-list>
                            @foreach ($groupChats as $chat)
                                <x-assistant.chat-item :id="$chat->id" :title="$chat->title" :url="route('assistant.chats.show', $chat, false)" :active="$chat->id === $activeConversationId" />
                            @endforeach
                        </ul>
                    </section>
                @endforeach
                <p class="{{ $conversations->isEmpty() ? '' : 'hidden' }} mx-2 rounded-xl border border-dashed border-rose-200 px-3 py-6 text-center text-xs font-medium leading-relaxed text-slate-500" data-chat-empty>Your chats will show up here.</p>
            </nav>

        </aside>

        <section class="order-1 flex min-h-0 min-w-0 flex-col xl:order-2" data-assistant-panel aria-label="Assistant conversation">
            <header class="{{ $hasMessages ? 'flex' : 'hidden' }} items-center justify-between gap-3 border-b border-slate-100 px-3 py-2 max-xl:flex sm:px-5 xl:gap-4 xl:px-7 xl:py-3" data-assistant-header>
                {{-- Below laptop width the saved chats open from here, like a phone chat app. --}}
                <button class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-rose-400 transition-colors hover:bg-rose-50 hover:text-rose-600 focus-visible:outline-2 focus-visible:outline-rose-500 xl:hidden" type="button" popovertarget="assistant-chats" aria-label="Chats" title="Chats" data-assistant-chats-open>
                    <x-icon name="chats" class="h-6 w-6" />
                </button>
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    <span class="relative block h-10 w-10 shrink-0 max-xl:hidden" data-assistant-avatar aria-hidden="true">
                        @foreach (['idle', 'waving', 'thinking', 'talking', 'happy', 'concerned', 'caring', 'sleeping'] as $headerMood)
                            <x-maanyag-avatar :class="$headerMood === 'idle' ? 'h-full w-full' : 'hidden h-full w-full'" data-mood-variant="{{ $headerMood }}" :mood="$headerMood" size="40" framed />
                        @endforeach
                    </span>
                    <h2 class="min-w-0 truncate text-base font-bold text-slate-900" data-assistant-title>{{ $conversation?->title ?? 'New chat' }}</h2>
                </div>
                <a class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-slate-700 transition-colors hover:bg-rose-50 hover:text-rose-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 xl:hidden" href="{{ route('assistant.index') }}" aria-label="New chat" title="New chat">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" /><path d="M18.375 2.625a2.121 2.121 0 1 1 3 3L12 15l-4 1 1-4Z" /></svg>
                </a>
            </header>

            <div id="assistant-messages" class="relative flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto overscroll-contain px-5 py-6 sm:px-8" aria-live="polite">
                @foreach ($savedMessages as $savedMessage)
                    @if ($savedMessage->role === 'owner')
                        <x-assistant.question>{{ $savedMessage->body }}</x-assistant.question>
                    @else
                        <x-assistant.reply :status="$savedMessage->status ?? 'answered'" :message="$savedMessage->body" :mood="$savedMessage->mood" :sources="$savedMessage->sources ?? []" :download="$savedMessage->download['url'] ?? null" :download-name="$savedMessage->download['name'] ?? null" :download-type="$savedMessage->download['type'] ?? null" :report-message="isset($savedMessage->download['options']) ? $savedMessage->id : null" :report-saved="$reportIsSaved($savedMessage->download['options'] ?? null)" />
                    @endif
                @endforeach

                @isset($result)
                    <x-assistant.question>{{ $question }}</x-assistant.question>
                    <x-assistant.reply :status="$result['status']" :message="$result['message']" :mood="$result['mood'] ?? 'happy'" :sources="$result['sources'] ?? []" :download="$result['download'] ?? null" :download-name="$result['download_name'] ?? null" :download-type="$result['download_type'] ?? null" :report-message="$reportMessageId ?? null" :report-saved="$isSavedReport" :link="$result['link'] ?? null" :suggestions="$result['suggestions'] ?? []" :conversation="$activeConversationId" />
                @endisset

                @unless ($hasMessages)
                    <div id="assistant-welcome" class="flex flex-1 flex-col">
                        <div class="flex flex-1 flex-col items-center justify-center text-center">
                            <x-maanyag-avatar mood="waving" size="80" framed aria-hidden="true" />
                            <h3 class="mt-4 text-2xl font-bold tracking-tight text-slate-900">Hi! How can I help you today?</h3>
                            {{-- Phones get the short version, so the starters fit on one screen. --}}
                            <p class="mt-2 max-w-md text-sm font-medium leading-relaxed text-slate-600 max-sm:hidden">Just ask the way you normally talk. I can check your sales, stock, prices and unpaid balances, or show you where things are.</p>
                            <p class="mt-2 max-w-xs text-sm font-medium leading-relaxed text-slate-600 sm:hidden">Ask about your sales, stock, prices or unpaid balances.</p>
                            @if (! config('services.gemini.allow_store_data', false))
                                <p class="mt-3 rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Store numbers are paused right now, but you can still chat with me.</p>
                            @endif
                        </div>
                        {{-- Always three by three and equally wide: the icon sits beside the label, or above it on phones. --}}
                        <form class="chat-starters mx-auto mt-6 grid w-full max-w-2xl grid-cols-3 gap-2 sm:gap-2.5" method="POST" action="{{ route('assistant.ask') }}" data-assistant-question-form aria-label="Suggested questions">
                            @csrf
                            <input type="hidden" name="conversation" value="{{ $activeConversationId }}" data-assistant-conversation-input>
                            @foreach ($starterPrompts as $starterPrompt)
                                <button class="flex min-h-11 items-center justify-center gap-2 rounded-full border border-rose-300 bg-surface px-4 text-sm font-bold text-rose-700 max-sm:flex-col max-sm:gap-1.5 max-sm:rounded-2xl max-sm:px-1 max-sm:py-3 max-sm:text-xs transition hover:border-rose-400 hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" type="submit" name="question" value="{{ $starterPrompt['question'] }}">
                                    <x-icon :name="$starterPrompt['icon']" class="h-4 w-4" />
                                    {{ $starterPrompt['label'] }}
                                </button>
                            @endforeach
                        </form>
                    </div>
                @endunless
            </div>

            {{-- Screen readers hear what the dots show. It sits outside the message list, which stays quiet while a reply is on its way. --}}
            <p class="sr-only" role="status" data-assistant-progress></p>

            <template id="assistant-typing-template">
                <div data-assistant-typing class="chat-enter flex items-start gap-3">
                    <x-maanyag-avatar mood="thinking" size="36" aria-hidden="true" />
                    <div class="pt-0.5">
                        <p class="text-sm font-bold text-slate-900">Maanyag</p>
                        <span class="reply-dots mt-1.5 text-rose-500" aria-hidden="true"><i></i><i></i><i></i></span>
                        <p class="mt-1.5 hidden text-xs font-medium text-slate-500" data-assistant-wait aria-hidden="true"></p>
                    </div>
                </div>
            </template>

            <template id="assistant-exchange-template">
                <div data-assistant-exchange class="flex flex-col gap-6">
                    <div class="chat-enter chat-enter-mine flex justify-end">
                        <div class="min-w-0 max-w-[85%] rounded-3xl bg-rose-600 px-5 py-3 text-white shadow-sm sm:max-w-[70%]">
                            <p data-assistant-question class="wrap-break-word whitespace-pre-wrap text-[15px] font-medium leading-relaxed"></p>
                        </div>
                    </div>
                    <div class="hidden items-start gap-3" role="status" data-assistant-reply>
                        @foreach (['happy', 'thinking', 'concerned', 'caring'] as $replyMood)
                            <x-maanyag-avatar data-reply-mood="{{ $replyMood }}" :mood="$replyMood" size="36" :animated="false" />
                        @endforeach
                        <div data-assistant-result class="min-w-0 max-w-3xl flex-1 pt-0.5">
                            <p class="text-sm font-bold text-slate-900">Maanyag<span data-assistant-label class="ml-1 text-xs font-semibold"></span></p>
                            <div data-assistant-answer class="mt-1.5 space-y-2.5 wrap-break-word text-[15px] font-medium leading-7 text-slate-800"></div>
                            <div data-assistant-files></div>
                            <div data-assistant-sources></div>
                            <button class="-ml-1.5 mt-2 hidden min-h-8 items-center gap-1.5 rounded-lg px-1.5 text-xs font-semibold text-slate-500 transition hover:text-rose-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" type="button" data-assistant-copy><x-icon name="copy" class="h-3.5 w-3.5" /><span aria-live="polite">Copy</span></button>
                            <div class="mt-4 hidden flex-wrap gap-2" data-assistant-suggestions role="group" aria-label="Suggested questions"></div>
                        </div>
                    </div>
                </div>
            </template>

            <template id="assistant-file-template">
                <x-assistant.file />
            </template>

            <template id="assistant-saved-report-template">
                <x-assistant.saved-report />
            </template>

            <template id="assistant-chat-item-template">
                <x-assistant.chat-item :active="true" />
            </template>

            <form method="POST" action="{{ route('assistant.ask') }}" class="px-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] pt-2 sm:px-8 sm:pb-4" data-assistant-question-form>
                @csrf
                <input type="hidden" name="conversation" value="{{ $activeConversationId }}" data-assistant-conversation-input>
                <label class="sr-only" for="question">Ask Maanyag</label>
                <div class="flex items-end gap-2 rounded-[1.6rem] border border-slate-300 bg-surface py-1.5 pl-5 pr-1.5 shadow-sm transition-[border-color,box-shadow] focus-within:border-rose-400 focus-within:shadow-[0_0_0_4px_rgb(252_207_223/0.55)]">
                    <textarea
                        class="max-h-32 min-h-9 min-w-0 flex-1 resize-none border-0 bg-transparent py-1.5 text-sm pointer-coarse:py-2.5 font-medium leading-6 text-slate-900 placeholder:text-slate-400 focus:outline-none"
                        id="question"
                        name="question"
                        rows="1"
                        enterkeyhint="send"
                        maxlength="500"
                        required
                        placeholder="Ask Maanyag…"
                    >{{ old('question', \Illuminate\Support\Str::limit((string) request()->query('draft', ''), 500, '')) }}</textarea>
                    <button class="group/send flex h-9 w-9 shrink-0 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded-full text-rose-600 transition hover:bg-rose-50 active:scale-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 aria-busy:cursor-wait aria-busy:text-rose-300" type="submit" aria-label="Send question" data-assistant-send>
                        <svg class="h-6 w-6 transition-transform group-hover/send:translate-x-0.5 group-aria-busy/send:hidden" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3.4 20.4 21.85 12.5a.55.55 0 0 0 0-1L3.4 3.6a.55.55 0 0 0-.76.62L4.6 11l9.4 1-9.4 1-1.96 6.78a.55.55 0 0 0 .76.62Z" /></svg>
                        <svg class="hidden h-5 w-5 animate-spin group-aria-busy/send:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9" /></svg>
                    </button>
                </div>
                <p class="chat-note mt-2 px-2 text-[11px] font-medium text-slate-500 max-sm:hidden">Maanyag only reads your records. Please don't type customer names, phone numbers or passwords; it may not catch them all.</p>
                <p class="chat-note mt-1.5 px-2 text-[11px] font-medium text-slate-500 sm:hidden">Don't type customer details or passwords.</p>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        const assistantQuestion = document.getElementById('question');

        assistantQuestion.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' || event.shiftKey || event.ctrlKey || event.metaKey || event.altKey || event.isComposing || event.keyCode === 229) {
                return;
            }

            event.preventDefault();

            if (!event.repeat && assistantQuestion.value.trim() !== '') {
                assistantQuestion.form.requestSubmit();
            }
        });

        // The send key of some Android keyboards arrives as a new line instead of Enter.
        assistantQuestion.addEventListener('beforeinput', (event) => {
            if (!window.matchMedia('(pointer: coarse)').matches || !['insertLineBreak', 'insertParagraph'].includes(event.inputType)) {
                return;
            }

            event.preventDefault();

            if (assistantQuestion.value.trim() !== '') {
                assistantQuestion.form.requestSubmit();
            }
        });

        const assistantMessages = document.getElementById('assistant-messages');
        const assistantTemplate = document.getElementById('assistant-exchange-template');
        const assistantForms = document.querySelectorAll('[data-assistant-question-form]');
        let assistantBusy = false;
        let assistantMoodTimer = null;

        let assistantMood = 'idle';
        let assistantSleepTimer = null;
        const assistantSleepAfter = 90000;

        const assistantReplyMoods = ['happy', 'thinking', 'concerned', 'caring'];
        const assistantReplyMoodFor = (result) => {
            if (assistantReplyMoods.includes(result.mood)) {
                return result.mood;
            }

            return ['answered', 'social', 'general_chat'].includes(result.status)
                ? 'happy'
                : (result.status === 'clarification' ? 'thinking' : 'concerned');
        };
        const typingTemplate = document.getElementById('assistant-typing-template');

        const assistantLayout = document.querySelector('[data-assistant-layout]');
        const assistantSend = document.querySelector('[data-assistant-send]');

        /** Fit the chat list and chat panel to the screen from where they start, so the message box is visible without scrolling. */
        const fitAssistantPanel = () => {
            if (!assistantLayout) {
                return;
            }

            // offsetTop ignores the page's entrance slide; the page wrapper's bottom padding beyond the 1rem gap is reserved too.
            let top = 0;
            for (let element = assistantLayout; element; element = element.offsetParent) {
                top += element.offsetTop;
            }

            let pagePadding = 0;
            for (let element = assistantLayout.parentElement; element && pagePadding === 0; element = element.parentElement) {
                pagePadding = parseFloat(getComputedStyle(element).paddingBottom) || 0;
            }

            assistantLayout.style.setProperty('--assistant-panel-top', `${Math.round(top + Math.max(0, pagePadding - 16))}px`);
            // Phones and tablets: the chat runs to the bottom edge of the screen.
            assistantLayout.style.setProperty('--assistant-top-exact', `${Math.round(top)}px`);
        };
        fitAssistantPanel();
        window.addEventListener('resize', fitAssistantPanel);

        // Pressing Send must not take the cursor out of the box first: the keyboard layout would close under the finger and the tap would miss.
        // The same goes for a press beside the text, so the keyboard stays open while Send still waits for words.
        assistantQuestion.parentElement.addEventListener('mousedown', (event) => {
            if (event.target !== assistantQuestion) {
                event.preventDefault();
            }
        });

        /**
         * Phones and tablets: keep the message box just above the on-screen keyboard. iPhones and iPads lay the
         * keyboard over the page and slide the page up behind it, so the chat follows the part that is really visible.
         */
        const onTouchScreen = window.matchMedia('(pointer: coarse)');
        const visibleScreen = window.visualViewport;
        // Always as tall as the page's own window. Chrome on Android hides its bottom bar when the keyboard opens, and only this notices.
        const pageWindow = document.createElement('div');
        pageWindow.className = 'chat-page-window';
        pageWindow.setAttribute('aria-hidden', 'true');
        document.body.append(pageWindow);
        let tallestScreen = 0;
        let screenWidth = 0;
        const fitAboveKeyboard = () => {
            // A pinch zoom also shrinks the visible part, but the page should stay as it is then.
            if (!visibleScreen || visibleScreen.scale > 1.05) {
                return;
            }

            if (visibleScreen.width !== screenWidth) {
                screenWidth = visibleScreen.width;
                tallestScreen = 0;
            }

            // Android makes the page itself shorter; on iPhones the keyboard covers the page, and only the visible part tells.
            const isCovered = pageWindow.offsetHeight - visibleScreen.height > 100;
            const visibleHeight = isCovered ? visibleScreen.height : pageWindow.offsetHeight;
            tallestScreen = Math.max(tallestScreen, visibleHeight);

            const root = document.documentElement;
            root.toggleAttribute('data-chat-short', tallestScreen <= 704);
            root.toggleAttribute('data-chat-shorter', tallestScreen <= 608);
            root.toggleAttribute('data-chat-sideways', tallestScreen <= 480);
            const isTyping = onTouchScreen.matches && document.activeElement === assistantQuestion;
            // The height before the keyboard is unknown after a turn of the phone, so the screen's own height helps out.
            const isKeyboardOpen = isTyping && (tallestScreen - visibleHeight > 120 || visibleHeight < window.screen.height * 0.55);

            root.toggleAttribute('data-keyboard', isKeyboardOpen);
            root.toggleAttribute('data-keyboard-tight', isKeyboardOpen && visibleHeight < 380);
            root.style.setProperty('--visible-height', `${Math.round(visibleHeight)}px`);
            root.style.setProperty('--visible-top', isKeyboardOpen ? `${Math.round(visibleScreen.offsetTop)}px` : '0px');
            fitAssistantPanel();
        };
        /** The keyboard and the browser's bars slide for a moment, so measure now and again once they have settled. */
        let settleTimers = [];
        const followKeyboard = (event) => {
            // Leaving the box can be the start of a tap on something else, so nothing moves until that tap is done.
            if (event?.type !== 'blur') {
                fitAboveKeyboard();
            }
            settleTimers.forEach(clearTimeout);
            settleTimers = [150, 400, 800].map((delay) => setTimeout(fitAboveKeyboard, delay));
        };
        visibleScreen?.addEventListener('resize', followKeyboard);
        visibleScreen?.addEventListener('scroll', fitAboveKeyboard);
        window.addEventListener('resize', followKeyboard);
        assistantQuestion.addEventListener('focus', followKeyboard);
        assistantQuestion.addEventListener('blur', followKeyboard);
        new ResizeObserver(fitAboveKeyboard).observe(pageWindow);
        fitAboveKeyboard();
        window.setTimeout(() => document.documentElement.setAttribute('data-chat-glides', ''), 600);

        /** When the keyboard makes the chat shorter, the newest message stays in view, unless the Owner scrolled up. */
        let isAtNewestMessage = true;
        assistantMessages.addEventListener('scroll', () => {
            isAtNewestMessage = assistantMessages.scrollHeight - assistantMessages.scrollTop - assistantMessages.clientHeight < 80;
        }, { passive: true });
        new ResizeObserver(() => {
            if (isAtNewestMessage && !document.getElementById('assistant-welcome')) {
                assistantMessages.scrollTop = assistantMessages.scrollHeight;
            }
        }).observe(assistantMessages);

        /** Soften the edge of a list only where more of it waits past that edge. */
        document.querySelectorAll('[data-scroll-fade]').forEach((list) => {
            const markEdges = () => {
                list.toggleAttribute('data-more-above', list.scrollTop > 4);
                list.toggleAttribute('data-more-below', list.scrollHeight - list.scrollTop - list.clientHeight > 4);
            };
            list.addEventListener('scroll', markEdges, { passive: true });
            new ResizeObserver(markEdges).observe(list);
            new MutationObserver(markEdges).observe(list, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'hidden'] });
            markEdges();
        });

        /**
         * Below laptop width the saved chats become a drawer: a native popover, so a tap outside or Escape closes
         * it. On laptops it is the ordinary column again.
         */
        const assistantChats = document.querySelector('[data-assistant-chats]');
        const chatsAsDrawer = window.matchMedia('(max-width: 1279.98px)');
        const syncAssistantChats = () => {
            if (!assistantChats || typeof assistantChats.showPopover !== 'function') {
                return;
            }

            if (chatsAsDrawer.matches) {
                assistantChats.setAttribute('popover', '');
            } else {
                if (assistantChats.matches(':popover-open')) {
                    assistantChats.hidePopover();
                }
                assistantChats.removeAttribute('popover');
            }
        };
        syncAssistantChats();
        chatsAsDrawer.addEventListener('change', syncAssistantChats);
        assistantChats?.addEventListener('click', (event) => {
            if (event.target.closest('a[href]') && assistantChats.matches(':popover-open')) {
                assistantChats.hidePopover();
            }
        });

        /** Grow the message box with its text, up to its max height. */
        const growAssistantQuestion = () => {
            assistantQuestion.style.height = 'auto';
            assistantQuestion.style.height = `${assistantQuestion.scrollHeight}px`;
            // While a reply is on its way the button is the spinner, so it stays as it is.
            assistantSend.disabled = assistantQuestion.value.trim() === '' && assistantSend.getAttribute('aria-busy') !== 'true';
        };
        // Send waits for words instead, so the browser's own "Please fill out this field" is not needed.
        assistantQuestion.form.noValidate = true;
        assistantQuestion.addEventListener('input', growAssistantQuestion);
        growAssistantQuestion();

        let finishTypingReply = () => {};

        /**
         * Type a finished reply out, like a person at a keyboard. The text is already on the page, so the
         * reply keeps its paragraphs, lists and bold words; only how much of it shows changes over time.
         *
         * @returns {number} How long the typing takes, in milliseconds.
         */
        const typeOutReply = (reply, answer, extras) => {
            finishTypingReply();

            const walker = document.createTreeWalker(answer, NodeFilter.SHOW_TEXT);
            const pieces = [];

            while (walker.nextNode()) {
                const node = walker.currentNode;
                pieces.push({ node, characters: [...node.data], block: node.parentElement.closest('p, li') });
            }

            const total = pieces.reduce((sum, piece) => sum + piece.characters.length, 0);

            if (window.prefersReducedMotion() || total === 0) {
                return 0;
            }

            // About 120 characters a second; long replies speed up so nobody waits more than three seconds.
            const duration = Math.min(3000, total * 8);
            const startedAt = performance.now();
            let frame = 0;
            let caretBlock = null;

            // Screen readers wait for the whole reply instead of hearing it letter by letter.
            reply.setAttribute('aria-busy', 'true');
            extras.forEach((extra) => { extra.hidden = true; });

            const show = (count) => {
                let left = count;
                let current = null;

                for (const { node, characters, block } of pieces) {
                    const visible = Math.max(0, Math.min(left, characters.length));
                    const text = visible === characters.length ? characters.join('') : characters.slice(0, visible).join('');

                    if (node.data !== text) {
                        node.data = text;
                    }

                    if (visible > 0) {
                        current = block;
                    }

                    if (block) {
                        block.hidden = visible === 0 && block !== current;
                    }

                    left -= characters.length;
                }

                if (caretBlock !== current) {
                    caretBlock?.classList.remove('typing-caret');
                    current?.classList.add('typing-caret');
                    caretBlock = current;
                }
            };

            /** Run a change, then keep the end in view unless the Owner scrolled up to read something else. */
            const keepEndInView = (change) => {
                const atEnd = assistantMessages.scrollHeight - assistantMessages.scrollTop - assistantMessages.clientHeight < 80;
                change();

                if (atEnd) {
                    assistantMessages.scrollTop = assistantMessages.scrollHeight;
                }
            };

            finishTypingReply = () => {
                cancelAnimationFrame(frame);
                finishTypingReply = () => {};
                keepEndInView(() => {
                    show(total);
                    caretBlock?.classList.remove('typing-caret');
                    extras.forEach((extra) => {
                        extra.hidden = false;
                        extra.classList.add('chat-enter');
                    });
                });
                reply.removeAttribute('aria-busy');
            };

            const step = (now) => {
                const progress = Math.min(1, Math.max(0, now - startedAt) / duration);

                if (progress === 1) {
                    finishTypingReply();

                    return;
                }

                keepEndInView(() => show(Math.max(1, Math.floor(total * progress))));
                frame = requestAnimationFrame(step);
            };

            show(1);
            frame = requestAnimationFrame(step);

            return duration;
        };

        const scrollAssistantToEnd = () => {
            if (getComputedStyle(assistantMessages).overflowY === 'auto') {
                assistantMessages.scrollTo({ top: assistantMessages.scrollHeight, behavior: window.prefersReducedMotion() ? 'auto' : 'smooth' });
            } else {
                assistantMessages.lastElementChild?.scrollIntoView({ block: 'nearest' });
            }
        };

        /** While Maanyag is answering, the send button spins and the shortcut buttons pause so nothing double-sends. */
        const setAssistantBusy = (busy) => {
            assistantBusy = busy;
            assistantMessages.setAttribute('aria-busy', busy ? 'true' : 'false');
            assistantSend.setAttribute('aria-busy', busy ? 'true' : 'false');
            assistantSend.disabled = !busy && assistantQuestion.value.trim() === '';
            document.querySelectorAll('[data-assistant-question-form] button[name="question"]').forEach((button) => {
                button.disabled = busy;
                button.classList.toggle('opacity-60', busy);
            });
        };

        const assistantProgress = document.querySelector('[data-assistant-progress]');
        let assistantSlowTimer = null;

        const showTyping = (visible) => {
            clearTimeout(assistantSlowTimer);
            assistantProgress.textContent = visible ? 'Maanyag is preparing a reply.' : '';
            document.querySelector('[data-assistant-typing]')?.remove();

            if (visible && typingTemplate) {
                assistantMessages.appendChild(typingTemplate.content.firstElementChild.cloneNode(true));
                scrollAssistantToEnd();

                const sayStillWorking = (text) => {
                    const note = document.querySelector('[data-assistant-wait]');
                    assistantProgress.textContent = text;

                    if (note) {
                        note.textContent = text;
                        note.classList.remove('hidden');
                        scrollAssistantToEnd();
                    }
                };

                assistantSlowTimer = setTimeout(() => {
                    sayStillWorking('Still working on it…');
                    assistantSlowTimer = setTimeout(() => sayStillWorking('This one is taking longer than usual…'), 7000);
                }, 5000);
            }
        };

        const showAssistantMood = (mood) => {
            assistantMood = mood;
            document.querySelectorAll('[data-assistant-avatar] [data-mood-variant]').forEach((variant) => {
                variant.classList.toggle('hidden', variant.dataset.moodVariant !== mood);
            });
        };

        /**
         * Play moods in order, e.g. [['talking', 1500], ['happy', 3000], ['idle']].
         * A step without a duration stays until the next call.
         */
        const playAssistantMoods = (steps) => {
            clearTimeout(assistantMoodTimer);

            const [[mood, duration], ...rest] = steps;
            showAssistantMood(mood);

            if (duration && rest.length > 0) {
                assistantMoodTimer = setTimeout(() => playAssistantMoods(rest), duration);
            }
        };

        const restartAssistantSleepTimer = () => {
            clearTimeout(assistantSleepTimer);
            assistantSleepTimer = setTimeout(() => {
                if (!assistantBusy) {
                    playAssistantMoods([['sleeping']]);
                }
            }, assistantSleepAfter);
        };

        const wakeAssistant = () => {
            if (assistantMood === 'sleeping') {
                playAssistantMoods([['waving', 1600], ['idle']]);
            }

            restartAssistantSleepTimer();
        };

        for (const activity of ['pointerdown', 'keydown', 'focusin', 'wheel']) {
            document.addEventListener(activity, wakeAssistant, { passive: true });
        }

        // A reopened chat starts at its latest message, like other chat apps.
        if (!document.getElementById('assistant-welcome')) {
            assistantMessages.scrollTop = assistantMessages.scrollHeight;
        }

        playAssistantMoods(document.getElementById('assistant-welcome') ? [['waving', 2400], ['idle']] : [['idle']]);
        restartAssistantSleepTimer();

        /** Show the Owner's message at once; Maanyag's reply is filled in when it arrives. */
        const startAssistantExchange = (question) => {
            const previous = assistantMessages.lastElementChild;

            if (previous?.dataset.assistantStatus === 'unavailable'
                && previous.querySelector('[data-assistant-question]')?.textContent === question) {
                previous.remove();
            }

            finishTypingReply();

            const exchange = assistantTemplate.content.firstElementChild.cloneNode(true);
            exchange.querySelector('[data-assistant-question]').textContent = question;

            document.getElementById('assistant-welcome')?.remove();
            // Suggestions belong to the latest reply only, so older ones never pile up.
            document.querySelectorAll('#assistant-messages [data-assistant-suggestions]').forEach((suggestions) => suggestions.remove());
            document.querySelector('[data-assistant-header]')?.classList.replace('hidden', 'flex');
            assistantMessages.appendChild(exchange);

            return exchange;
        };

        const appendAssistantInline = (element, text) => {
            text.split(/\*\*(.+?)\*\*/s).forEach((part, index) => {
                if (index % 2 === 1) {
                    const bold = document.createElement('strong');
                    bold.className = 'font-bold text-slate-900';
                    bold.textContent = part;
                    element.append(bold);
                } else {
                    element.append(part);
                }
            });
        };

        /** Turn Maanyag's plain text into paragraphs, bullet lists and numbered steps, as the saved-chat view does. */
        const renderAssistantText = (container, message) => {
            container.textContent = '';
            const listClasses = {
                UL: 'list-disc space-y-1 pl-5 marker:text-rose-400',
                OL: 'list-decimal space-y-1 pl-5 marker:font-bold marker:text-rose-500',
            };

            for (const line of message.split(/\r?\n/)) {
                const bullet = line.match(/^- (.+)$/);
                const step = line.match(/^\d+\. (.+)$/);

                if (line.trim() === '') {
                    continue;
                }

                if (!bullet && !step) {
                    const paragraph = document.createElement('p');
                    appendAssistantInline(paragraph, line.trim());
                    container.append(paragraph);
                    continue;
                }

                const tag = bullet ? 'UL' : 'OL';
                let list = container.lastElementChild;

                if (list?.tagName !== tag) {
                    list = document.createElement(tag);
                    list.className = listClasses[tag];
                    container.append(list);
                }

                const item = document.createElement('li');
                appendAssistantInline(item, (bullet ?? step)[1]);
                list.append(item);
            }
        };

        const markReportSaved = (card) => {
            const button = card.querySelector('[data-report-save] button');
            button.disabled = true;
            button.title = 'Saved';
            button.setAttribute('aria-label', 'Report saved');
        };

        const fillAssistantReply = (exchange, result) => {
            document.querySelector('[data-assistant-typing]')?.remove();
            const statuses = {
                answered: [null, ''],
                social: [null, ''],
                clarification: [null, ''],
                general_chat: ['Just chatting · not from your records', 'text-slate-500'],
                declined: ['Not supported', 'text-amber-700'],
                refused: ['Not enough information', 'text-amber-700'],
                disabled: ['Store summaries paused', 'text-slate-500'],
                invalid: ['Could not verify', 'text-slate-500'],
                unavailable: ['Temporarily unavailable', 'text-slate-500'],
            };
            const [note, noteClass] = statuses[result.status] ?? statuses.unavailable;
            const replyMood = assistantReplyMoodFor(result);
            exchange.querySelectorAll('[data-reply-mood]').forEach((avatar) => {
                if (avatar.dataset.replyMood !== replyMood) {
                    avatar.remove();
                }
            });

            exchange.dataset.assistantStatus = result.status;
            const noteElement = exchange.querySelector('[data-assistant-label]');
            noteElement.textContent = note === null ? '' : `· ${note}`;
            if (noteClass !== '') {
                noteElement.classList.add(noteClass);
            }
            const answerElement = exchange.querySelector('[data-assistant-answer]');
            renderAssistantText(answerElement, String(result.message ?? ''));

            if (result.status === 'answered' && Array.isArray(result.sources)) {
                const sources = exchange.querySelector('[data-assistant-sources]');

                for (const source of result.sources) {
                    const line = document.createElement('p');
                    line.className = 'mt-3 text-xs font-medium text-slate-500';
                    line.textContent = `Source: ${source.label} · As of ${source.as_of}`;
                    sources.appendChild(line);
                }
            }

            const hasFile = result.status === 'answered' && typeof result.download === 'string'
                && (result.download.startsWith('/assistant/sales-report.pdf?')
                    || result.download.startsWith('/assistant/store-overview.pdf?')
                    || result.download.startsWith('/assistant/report?')
                    || result.download.startsWith('/assistant/custom-report?')
                    || result.download.startsWith('/reports/sales/export?')
                    || result.download.startsWith('/reports/inventory/export?'));

            if (hasFile) {
                const card = document.getElementById('assistant-file-template').content.firstElementChild.cloneNode(true);
                const name = result.download_name ?? (result.download.startsWith('/assistant/store-overview.pdf?') ? 'Store overview' : 'Report');
                const type = result.download_type ?? 'PDF';
                const link = card.querySelector('[data-file-link]');
                card.querySelector('[data-file-name]').textContent = name;
                card.querySelector('[data-file-type]').textContent = type;
                card.querySelectorAll('[data-file-icon]').forEach((icon) => icon.classList.toggle('hidden', icon.dataset.fileIcon !== type));
                link.href = result.download;
                link.setAttribute('aria-label', `Download ${name}, ${type}`);

                if (result.report) {
                    const saveForm = card.querySelector('[data-report-save]');
                    saveForm.elements.message.value = result.report.message;
                    saveForm.classList.remove('hidden');

                    if (result.report.is_saved) {
                        markReportSaved(card);
                    }
                }

                exchange.querySelector('[data-assistant-files]').appendChild(card);
            }

            if (typeof result.link?.url === 'string' && /^\/(?!\/)/.test(result.link.url)) {
                const pageLink = document.createElement('a');
                pageLink.className = 'mt-3 inline-flex items-center gap-1.5 rounded-full border border-rose-300 bg-surface px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500';
                pageLink.href = result.link.url;
                pageLink.textContent = `${result.link.label ?? 'Open page'} →`;
                exchange.querySelector('[data-assistant-sources]').appendChild(pageLink);
            }

            const suggestions = Array.isArray(result.suggestions) ? result.suggestions.filter((text) => typeof text === 'string' && text !== '') : [];
            const choices = result.status === 'unavailable' ? ['Try again', ...suggestions] : suggestions;
            const suggestionList = exchange.querySelector('[data-assistant-suggestions]');

            for (const choice of choices.slice(0, 4)) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'min-h-9 rounded-full border border-rose-200 bg-rose-50/60 px-3.5 py-1.5 text-left text-xs font-bold text-rose-700 transition hover:border-rose-400 hover:bg-rose-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500';
                button.textContent = choice;
                button.dataset.assistantSuggestion = result.status === 'unavailable' && choice === 'Try again'
                    ? exchange.querySelector('[data-assistant-question]').textContent : choice;
                suggestionList.append(button);
            }

            if (choices.length > 0) {
                suggestionList.classList.replace('hidden', 'flex');
            }

            const reply = exchange.querySelector('[data-assistant-reply]');
            reply.classList.replace('hidden', 'flex');

            const copyButton = exchange.querySelector('[data-assistant-copy]');
            const canCopy = !hasFile && (result.status === 'answered' || result.status === 'general_chat');
            copyButton.classList.toggle('hidden', !canCopy);
            copyButton.classList.toggle('inline-flex', canCopy);

            return typeOutReply(reply, answerElement, [exchange.querySelector('[data-assistant-files]'), exchange.querySelector('[data-assistant-sources]'), copyButton, suggestionList]);
        };

        let assistantConversationId = @js($activeConversationId);
        const assistantTitle = document.querySelector('[data-assistant-title]');
        const chatList = document.querySelector('[data-chat-list]');
        const chatItemTemplate = document.getElementById('assistant-chat-item-template');
        const chatActiveClasses = ['bg-rose-100', 'text-rose-800'];
        const chatIdleClasses = ['text-slate-600', 'hover:bg-rose-50', 'hover:text-rose-700'];

        /** Highlight one chat in the list, as the sidebar does for the current page. */
        const markActiveChat = (activeItem) => {
            chatList?.querySelectorAll('[data-chat-item]').forEach((item) => {
                const isActive = item === activeItem;
                const link = item.querySelector('[data-chat-link]');
                link.classList.remove(...(isActive ? chatIdleClasses : chatActiveClasses));
                link.classList.add(...(isActive ? chatActiveClasses : chatIdleClasses));
                link.toggleAttribute('aria-current', isActive);
                if (isActive) {
                    link.setAttribute('aria-current', 'page');
                }
                item.querySelector('[data-chat-actions]').classList.toggle('opacity-0', !isActive);
                item.querySelector('[data-chat-actions]').classList.toggle('opacity-100', isActive);
            });
        };

        /** After a turn is saved, keep this chat open and move it to the top of Today. */
        const rememberAssistantConversation = (conversation) => {
            const isNewChat = assistantConversationId !== conversation.id;
            assistantConversationId = conversation.id;
            document.querySelectorAll('[data-assistant-conversation-input]').forEach((input) => {
                input.value = conversation.id;
            });

            if (isNewChat) {
                assistantTitle.textContent = conversation.title;
                window.history.replaceState(null, '', conversation.url);
            } else {
                showChatTitle(conversation.id, conversation.title);
            }

            if (!chatList || !chatItemTemplate) {
                return;
            }

            let item = chatList.querySelector(`[data-chat-item="${conversation.id}"]`);

            if (!item) {
                item = chatItemTemplate.content.firstElementChild.cloneNode(true);
                item.dataset.chatItem = conversation.id;
                item.dataset.chatUrl = conversation.url;
                item.querySelector('[data-chat-link]').href = conversation.url;
                item.querySelector('[data-chat-delete]').action = conversation.url;
                item.querySelector('[data-chat-title]').textContent = conversation.title;
                item.querySelector('[data-chat-link]').title = conversation.title;
                item.classList.add('chat-enter');
            }

            let today = chatList.querySelector('[data-chat-group="Today"] [data-chat-group-list]');

            if (!today) {
                const group = document.createElement('section');
                group.className = 'mb-3 last:mb-0';
                group.dataset.chatGroup = 'Today';
                group.innerHTML = '<h3 class="chat-group-title px-3 pb-1.5 pt-1 text-[11px] font-bold uppercase tracking-wider text-slate-500">Today</h3><ul class="space-y-0.5" data-chat-group-list></ul>';
                chatList.querySelector('[data-saved-reports]').after(group);
                today = group.querySelector('[data-chat-group-list]');
            }

            const previousGroup = item.closest('[data-chat-group]');
            today.prepend(item);

            if (previousGroup && previousGroup.dataset.chatGroup !== 'Today' && !previousGroup.querySelector('[data-chat-item]')) {
                previousGroup.remove();
            }

            chatList.querySelector('[data-chat-empty]')?.classList.add('hidden');
            markActiveChat(item);
        };

        /** Show a chat's new name in the list and, when it is open, at the top. */
        const showChatTitle = (id, title) => {
            const item = chatList?.querySelector(`[data-chat-item="${id}"]`);
            const places = [item?.querySelector('[data-chat-title]'), id === assistantConversationId ? assistantTitle : null];

            item?.querySelector('[data-chat-link]').setAttribute('title', title);
            places.filter((place) => place && place.textContent !== title).forEach((place) => {
                place.textContent = title;
                place.classList.remove('title-in');
                void place.offsetWidth;
                place.classList.add('title-in');
            });
        };

        /** Name a new chat after its topic, quietly: if it fails, the chat keeps the title it has. */
        const nameChat = async ({ id, title, title_url: url }) => {
            if (!url) {
                return;
            }

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('input[name="_token"]')?.value ?? '',
                    },
                });

                if (response.ok) {
                    const named = (await response.json()).conversation.title;
                    const shown = chatList?.querySelector(`[data-chat-item="${id}"] [data-chat-title]`)?.textContent.trim();

                    // Renamed by hand while the title was on its way: keep what the Owner typed.
                    if (shown === undefined || shown === title) {
                        showChatTitle(id, named);
                    }
                }
            } catch {
                // Nothing to tell: the title is a nicety.
            }
        };

        /** Rename a chat in place: Enter or leaving the box saves, Escape cancels. */
        const renameChat = (item) => {
            const link = item.querySelector('[data-chat-link]');
            const actions = item.querySelector('[data-chat-actions]');
            const titleText = item.querySelector('[data-chat-title]');
            const originalTitle = titleText.textContent.trim();
            const input = document.createElement('input');
            let finished = false;

            input.type = 'text';
            input.maxLength = 80;
            input.value = originalTitle;
            input.setAttribute('aria-label', 'Chat title');
            input.className = 'block w-full rounded-lg border border-rose-300 bg-surface px-3 py-2 text-sm font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-rose-200';
            link.classList.add('hidden');
            actions.classList.add('hidden');
            item.prepend(input);
            input.focus();
            input.select();

            const showTitle = (title) => {
                titleText.textContent = title;
                link.title = title;
                if (Number(item.dataset.chatItem) === assistantConversationId) {
                    assistantTitle.textContent = title;
                }
            };

            const finish = async (save) => {
                if (finished) {
                    return;
                }

                finished = true;
                const title = input.value.trim();
                input.remove();
                link.classList.remove('hidden');
                actions.classList.remove('hidden');

                if (!save || title === '' || title === originalTitle) {
                    return;
                }

                showTitle(title);

                try {
                    const response = await fetch(item.dataset.chatUrl, {
                        method: 'PATCH',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': document.querySelector('input[name="_token"]')?.value ?? '',
                        },
                        body: JSON.stringify({ title }),
                    });

                    if (!response.ok) {
                        throw new Error('Rename failed');
                    }

                    showTitle((await response.json()).conversation.title);
                } catch {
                    showTitle(originalTitle);
                }
            };

            input.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    finish(true);
                } else if (event.key === 'Escape') {
                    finish(false);
                    link.focus();
                }
            });
            input.addEventListener('blur', () => finish(true));
        };

        chatList?.addEventListener('click', (event) => {
            const renameButton = event.target.closest('[data-chat-rename]');

            if (renameButton) {
                renameChat(renameButton.closest('[data-chat-item]'));
            }
        });

        const listenToQuestionForm = (form) => {
            form.addEventListener('submit', async (event) => {
                if (!window.fetch) {
                    return;
                }

                event.preventDefault();

                if (assistantBusy) {
                    return;
                }

                const data = new FormData(form);

                if (event.submitter?.name === 'question') {
                    data.set('question', event.submitter.value);
                }

                data.set('conversation', assistantConversationId ?? '');

                const question = String(data.get('question') ?? '').trim();

                if (!question) {
                    return;
                }

                const typedInBox = form === assistantQuestion.form;

                // Sending puts the phone's keyboard away, so the answer gets the whole screen.
                if (onTouchScreen.matches) {
                    assistantQuestion.blur();
                }

                const restoreTypedQuestion = () => {
                    if (assistantQuestion.value.trim() === '') {
                        assistantQuestion.value = question;
                        growAssistantQuestion();
                    }
                };

                if (assistantChats?.matches(':popover-open')) {
                    assistantChats.hidePopover();
                }

                setAssistantBusy(true);
                const exchange = startAssistantExchange(question);

                if (typedInBox) {
                    assistantQuestion.value = '';
                    growAssistantQuestion();
                }

                playAssistantMoods([['thinking']]);
                showTyping(true);
                const askedAt = performance.now();

                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: data,
                    });

                    if (!response.ok && response.status !== 429) {
                        throw new Error('Assistant request failed');
                    }

                    const { result, conversation, report } = await response.json();

                    // Instant answers still get a short beat, so the reply does not appear before the question settles.
                    await new Promise((resolve) => setTimeout(resolve, Math.max(0, 450 - (performance.now() - askedAt))));
                    if (!result) {
                        throw new Error('Assistant reply missing');
                    }
                    const typingFor = fillAssistantReply(exchange, { ...result, report });

                    if (conversation) {
                        rememberAssistantConversation(conversation);
                        nameChat(conversation);
                    }
                    playAssistantMoods([['talking', Math.max(1200, typingFor)], [assistantReplyMoodFor(result), result.mood === 'caring' ? 6000 : 3000], ['idle']]);
                    if (result.status === 'unavailable') {
                        restoreTypedQuestion();
                    }
                } catch {
                    playAssistantMoods([['concerned', 4000], ['idle']]);
                    fillAssistantReply(exchange, {
                        status: 'unavailable',
                        message: 'Sorry, I’m having trouble continuing our chat right now. Please try again in a moment.',
                    });
                    restoreTypedQuestion();
                } finally {
                    showTyping(false);
                    setAssistantBusy(false);
                    // On a phone this would open the keyboard over the answer.
                    if (!onTouchScreen.matches) {
                        assistantQuestion.focus({ preventScroll: true });
                    }
                    scrollAssistantToEnd();
                }
            });
        };
        assistantForms.forEach(listenToQuestionForm);

        /** Keep a report: the list beside the chat gets it at once, ready to be made again. */
        assistantMessages.addEventListener('submit', async (event) => {
            const form = event.target.closest('[data-report-save]');

            if (!form || !window.fetch) {
                return;
            }

            event.preventDefault();
            const card = form.closest('[data-assistant-file]');
            const note = card.querySelector('[data-report-note]');
            const button = form.querySelector('button');
            const say = (text) => {
                note.textContent = text;
                note.classList.remove('hidden');
            };
            button.disabled = true;

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form),
                });
                const body = await response.json();

                if (!response.ok) {
                    button.disabled = false;
                    say(response.status === 422 ? body.message : 'Not saved. Please try again.');

                    return;
                }

                const saved = body.saved_report;
                const section = chatList.querySelector('[data-saved-reports]');

                if (!section.querySelector(`[data-saved-report="${saved.id}"]`)) {
                    const item = document.getElementById('assistant-saved-report-template').content.firstElementChild.cloneNode(true);
                    const askForm = item.querySelector('[data-assistant-question-form]');
                    item.dataset.savedReport = saved.id;
                    item.querySelector('[data-saved-report-name]').textContent = saved.name;
                    item.querySelector('button[name="question"]').value = saved.question;
                    item.querySelector('[data-saved-report-delete]').action = saved.url;
                    item.classList.add('chat-enter');
                    listenToQuestionForm(askForm);
                    section.querySelector('[data-saved-report-list]').append(item);
                    section.classList.remove('hidden');
                }

                markReportSaved(card);
                say('Saved. Find it under Saved reports.');
            } catch {
                button.disabled = false;
                say('Not saved. Please try again.');
            }
        });

        /** Copy a reply, such as a caption, without its source line and buttons. */
        assistantMessages.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-assistant-copy]');

            if (!button) {
                return;
            }

            const label = button.querySelector('span');

            try {
                await navigator.clipboard.writeText(button.parentElement.querySelector('[data-assistant-answer]').innerText.trim());
                label.textContent = 'Copied';
            } catch {
                label.textContent = 'Not copied';
            }

            setTimeout(() => { label.textContent = 'Copy'; }, 2000);
        });

        /** A tapped suggestion is sent through the message box form, like a typed question. */
        assistantMessages.addEventListener('click', (event) => {
            const suggestion = event.target.closest('[data-assistant-suggestion]');

            if (!suggestion || assistantBusy) {
                return;
            }

            const draft = assistantQuestion.value;
            assistantQuestion.value = suggestion.dataset.assistantSuggestion;
            assistantQuestion.form.requestSubmit();
            assistantQuestion.value = draft.trim() === suggestion.dataset.assistantSuggestion.trim() ? '' : draft;
            growAssistantQuestion();
        });

        window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
                window.location.reload();
            }
        });

        // Quick questions from the Dashboard arrive as ?draft=...&ask=1: send once, then clean the URL so a refresh does not re-ask.
        if (new URLSearchParams(window.location.search).get('ask') === '1') {
            window.history.replaceState(null, '', window.location.pathname);

            if (assistantQuestion.value.trim() !== '') {
                assistantQuestion.form.requestSubmit();
            }
        }
    </script>
@endpush
