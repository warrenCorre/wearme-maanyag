@extends('layouts.app')

@section('title', 'Maanyag Assistant - Wear Me Maanyag')
@section('page_title')
    Your smart assistant, <span class="text-rose-600">Maanyag!</span>
@endsection

@section('content')
    @php
        $starterPrompts = [
            ['label' => 'Check Inventory', 'question' => 'Summarize inventory status', 'icon' => 'box'],
            ['label' => 'Sales Insights', 'question' => 'Show me sales for this month', 'icon' => 'peso'],
            ['label' => 'Best Sellers', 'question' => 'List best-selling products', 'icon' => 'star'],
        ];
        $conversation ??= null;
        $savedMessages ??= collect();
        $conversations ??= collect();
        $activeConversationId = $conversation?->id;
        $hasMessages = isset($result) || $savedMessages->isNotEmpty();
        $todayInManila = now('Asia/Manila')->startOfDay();
        $chatGroups = $conversations->groupBy(function ($chat) use ($todayInManila): string {
            $day = $chat->last_message_at->copy()->setTimezone('Asia/Manila')->startOfDay();

            return match (true) {
                $day->gte($todayInManila) => 'Today',
                $day->gte($todayInManila->copy()->subDay()) => 'Yesterday',
                $day->gte($todayInManila->copy()->subDays(7)) => 'Previous 7 days',
                default => 'Previous 30 days',
            };
        });
        $retentionDays = \App\Models\AssistantConversation::retentionDays();
    @endphp

    <div class="grid overflow-hidden rounded-3xl border border-rose-200 bg-white shadow-card xl:h-[max(32rem,calc(100dvh-var(--assistant-panel-top,2rem)-1rem))] xl:grid-cols-[17rem_minmax(0,1fr)]" data-assistant-layout>
        <aside class="order-2 flex min-h-0 flex-col border-t border-rose-100 bg-rose-50/50 xl:order-1 xl:border-r xl:border-t-0" aria-label="Maanyag chats" data-confirm-dynamic>
            <div class="px-4 pb-2 pt-5">
                <p class="text-center font-display text-lg font-extrabold uppercase tracking-[0.22em] text-slate-900">Maanyag</p>
                <a class="group/new mt-4 flex items-center gap-3 rounded-xl border border-transparent px-3 py-2.5 text-sm font-bold text-slate-800 transition-colors hover:border-rose-200 hover:bg-white hover:text-rose-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" href="{{ route('assistant.index') }}" data-assistant-new-chat>
                    <svg class="h-5 w-5 shrink-0 text-slate-700 transition-colors group-hover/new:text-rose-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" /><path d="M18.375 2.625a2.121 2.121 0 1 1 3 3L12 15l-4 1 1-4Z" /></svg>
                    New Chat
                </a>
                <p class="mt-2 px-3 text-xs font-medium leading-relaxed text-slate-500">Your chats stay here for {{ $retentionDays }} days. Pick one to continue where you left off.</p>
            </div>

            <nav class="min-h-0 flex-1 overflow-y-auto px-2 pb-3 pt-2 [scrollbar-width:thin]" aria-label="Saved chats" data-chat-list>
                @foreach ($chatGroups as $groupLabel => $groupChats)
                    <section class="mb-3 last:mb-0" data-chat-group="{{ $groupLabel }}">
                        <h3 class="px-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">{{ $groupLabel }}</h3>
                        <ul class="space-y-0.5" data-chat-group-list>
                            @foreach ($groupChats as $chat)
                                <x-assistant.chat-item :id="$chat->id" :title="$chat->title" :url="route('assistant.chats.show', $chat, false)" :active="$chat->id === $activeConversationId" />
                            @endforeach
                        </ul>
                    </section>
                @endforeach
                <p class="{{ $conversations->isEmpty() ? '' : 'hidden' }} mx-2 rounded-xl border border-dashed border-rose-200 px-3 py-6 text-center text-xs font-medium leading-relaxed text-slate-500" data-chat-empty>Your chats will show up here.</p>
            </nav>

            <details class="group border-t border-rose-100 px-4 py-3">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-2 text-xs font-bold text-rose-700 [&::-webkit-details-marker]:hidden">
                    How chats are saved
                    <svg class="h-4 w-4 transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </summary>
                <div class="mt-3 max-h-56 space-y-3 overflow-y-auto pr-1 text-xs font-medium leading-relaxed text-slate-500">
                    <p>Chats are saved to your Owner account and deleted automatically {{ $retentionDays }} days after the last message. You can rename or delete any chat.</p>
                    <p>Saved chats keep the privacy-screened version of your questions. Latest unpaid sale details and report links are never saved; ask again to see current records.</p>
                    <p>With conversation sharing enabled, up to 40 screened public-chat exchanges from the open chat may be sent to Gemini.</p>
                    <p class="text-amber-900">Before enabling conversation sharing: screened, non-identifying store questions may be sent to Gemini only to choose an approved skill. Brief casual replies can reach Gemini as typed after basic privacy checks. Free-text screening can miss a private detail, including a lowercase name. Do not enter names, contacts, sale numbers, or secrets. With separate store-data sharing and a completed store-sharing review, Gemini may phrase approved aggregate summaries (sales, current inventory, aggregate unpaid) and receive them for RAG embeddings; this is allowed on the free tier, where Google may use inputs to improve its products. Product names, private skills, customer details, individual sales and unscreened history stay local. Gemini cannot directly access the database.</p>
                    @if (! config('services.gemini.allow_store_data', false))
                        <p>Store summaries are paused until store-data sharing is approved. Greetings and brief chat still work with a local fallback.</p>
                    @endif
                </div>
            </details>
        </aside>

        <section class="order-1 flex min-h-[34rem] min-w-0 flex-col xl:order-2 xl:min-h-0" data-assistant-panel aria-label="Assistant conversation">
            <header class="{{ $hasMessages ? 'flex' : 'hidden' }} items-center justify-between gap-4 border-b border-slate-100 px-5 py-3 sm:px-7" data-assistant-header>
                <div class="flex min-w-0 items-center gap-3">
                    <span class="relative block h-10 w-10 shrink-0" data-assistant-avatar aria-hidden="true">
                        @foreach (['idle', 'waving', 'thinking', 'talking', 'happy', 'concerned', 'caring', 'sleeping'] as $headerMood)
                            <x-maanyag-avatar :class="$headerMood === 'idle' ? 'h-full w-full' : 'hidden h-full w-full'" data-mood-variant="{{ $headerMood }}" :mood="$headerMood" size="40" framed />
                        @endforeach
                    </span>
                    <h2 class="min-w-0 truncate text-base font-bold text-slate-900" data-assistant-title>{{ $conversation?->title ?? 'New chat' }}</h2>
                </div>
                <a class="shrink-0 rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-bold text-slate-900 transition hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 xl:hidden" href="{{ route('assistant.index') }}">New Chat</a>
            </header>

            <div id="assistant-messages" class="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto px-5 py-6 sm:px-8" aria-live="polite">
                @foreach ($savedMessages as $savedMessage)
                    @if ($savedMessage->role === 'owner')
                        <x-assistant.question>{{ $savedMessage->body }}</x-assistant.question>
                    @else
                        <x-assistant.reply :status="$savedMessage->status ?? 'answered'" :message="$savedMessage->body" :mood="$savedMessage->mood" :sources="$savedMessage->sources ?? []" />
                    @endif
                @endforeach

                @isset($result)
                    <x-assistant.question>{{ $question }}</x-assistant.question>
                    <x-assistant.reply :status="$result['status']" :message="$result['message']" :mood="$result['mood'] ?? 'happy'" :sources="$result['sources'] ?? []" :download="$result['download'] ?? null" />
                @endisset

                @unless ($hasMessages)
                    <div id="assistant-welcome" class="flex flex-1 flex-col">
                        <div class="flex flex-1 flex-col items-center justify-center text-center">
                            <x-maanyag-avatar mood="waving" size="80" framed aria-hidden="true" />
                            <h3 class="mt-4 text-2xl font-bold tracking-tight text-slate-900">Hi! How can I help you today?</h3>
                            <p class="mt-2 max-w-md text-sm font-medium leading-relaxed text-slate-600">Ask about today, sales, inventory, best sellers, unpaid balances, or aggregate stock-adjustment or damaged-item totals. Or just say hi!</p>
                        </div>
                        <div class="mt-6 flex flex-wrap gap-2">
                            @foreach ($starterPrompts as $starterPrompt)
                                <form method="POST" action="{{ route('assistant.ask') }}" data-assistant-question-form>
                                    @csrf
                                    <input type="hidden" name="conversation" value="{{ $activeConversationId }}" data-assistant-conversation-input>
                                    <button class="inline-flex items-center gap-1.5 rounded-full border border-rose-300 bg-white px-4 py-2 text-xs font-bold text-rose-700 transition hover:border-rose-500 hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" type="submit" name="question" value="{{ $starterPrompt['question'] }}">
                                        @if ($starterPrompt['icon'] === 'peso')
                                            <span class="text-sm font-extrabold leading-none text-rose-500" aria-hidden="true">₱</span>
                                        @elseif ($starterPrompt['icon'] === 'box')
                                            <svg class="h-3.5 w-3.5 text-rose-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8 12 3 3 8v8l9 5 9-5Z" /><path d="m3 8 9 5 9-5M12 13v8" /></svg>
                                        @else
                                            <svg class="h-3.5 w-3.5 text-rose-500" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m12 2.8 2.8 5.7 6.3.9-4.55 4.43 1.07 6.27L12 17.13 6.38 20.1l1.07-6.27L2.9 9.4l6.3-.9Z" /></svg>
                                        @endif
                                        {{ $starterPrompt['label'] }}
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                @endunless
            </div>

            <template id="assistant-typing-template">
                <div data-assistant-typing class="chat-enter flex items-end gap-3" aria-hidden="true">
                    <x-maanyag-avatar mood="thinking" size="40" />
                    <div class="flex items-center gap-1.5 rounded-2xl rounded-bl-sm border border-rose-200 bg-white px-4 py-3 shadow-sm">
                        <span class="typing-dot h-2 w-2 rounded-full bg-rose-400"></span>
                        <span class="typing-dot h-2 w-2 rounded-full bg-rose-400 [animation-delay:150ms]"></span>
                        <span class="typing-dot h-2 w-2 rounded-full bg-rose-400 [animation-delay:300ms]"></span>
                    </div>
                </div>
            </template>

            <template id="assistant-exchange-template">
                <div data-assistant-exchange class="flex flex-col gap-6">
                    <div class="chat-enter chat-enter-mine flex justify-end gap-3">
                        <div class="min-w-0 max-w-[85%] rounded-2xl rounded-tr-sm bg-rose-600 px-5 py-4 text-white shadow-sm sm:max-w-[75%]">
                            <p class="text-xs font-bold text-rose-200">You</p>
                            <p data-assistant-question class="mt-2 wrap-break-word whitespace-pre-wrap text-sm font-medium leading-relaxed"></p>
                        </div>
                    </div>
                    <div class="hidden items-start gap-3" role="status" data-assistant-reply>
                        @foreach (['happy', 'thinking', 'concerned', 'caring'] as $replyMood)
                            <x-maanyag-avatar data-reply-mood="{{ $replyMood }}" :mood="$replyMood" size="36" :animated="false" />
                        @endforeach
                        <div data-assistant-result class="min-w-0 max-w-[85%] rounded-2xl rounded-tl-sm border-2 px-5 py-4 sm:max-w-[75%]">
                            <p data-assistant-label class="text-xs font-bold "></p>
                            <p data-assistant-answer class="mt-3 wrap-break-word whitespace-pre-line text-sm font-medium leading-relaxed"></p>
                            <div data-assistant-sources></div>
                        </div>
                    </div>
                </div>
            </template>

            <template id="assistant-chat-item-template">
                <x-assistant.chat-item :active="true" />
            </template>

            <form method="POST" action="{{ route('assistant.ask') }}" class="px-5 pb-4 pt-2 sm:px-8" data-assistant-question-form>
                @csrf
                <input type="hidden" name="conversation" value="{{ $activeConversationId }}" data-assistant-conversation-input>
                <label class="sr-only" for="question">Ask Maanyag</label>
                <div class="flex items-end gap-2 rounded-[1.6rem] border border-slate-300 bg-white py-1.5 pl-5 pr-1.5 shadow-sm transition-[border-color,box-shadow] focus-within:border-rose-400 focus-within:shadow-[0_0_0_4px_rgb(252_207_223/0.55)]">
                    <textarea
                        class="max-h-32 min-h-9 min-w-0 flex-1 resize-none border-0 bg-transparent py-1.5 text-sm font-medium leading-6 text-slate-900 placeholder:text-slate-400 focus:outline-none"
                        id="question"
                        name="question"
                        rows="1"
                        maxlength="500"
                        required
                        placeholder="Ask Maanyag…"
                    >{{ old('question', \Illuminate\Support\Str::limit((string) request()->query('draft', ''), 500, '')) }}</textarea>
                    <button class="group/send flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-rose-600 transition hover:bg-rose-50 active:scale-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 aria-busy:cursor-wait aria-busy:text-rose-300" type="submit" aria-label="Send question" data-assistant-send>
                        <svg class="h-6 w-6 transition-transform group-hover/send:translate-x-0.5 group-aria-busy/send:hidden" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3.4 20.4 21.85 12.5a.55.55 0 0 0 0-1L3.4 3.6a.55.55 0 0 0-.76.62L4.6 11l9.4 1-9.4 1-1.96 6.78a.55.55 0 0 0 .76.62Z" /></svg>
                        <svg class="hidden h-5 w-5 animate-spin group-aria-busy/send:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9" /></svg>
                    </button>
                </div>
                <p class="mt-2 px-2 text-[11px] font-medium text-slate-400">Enter to send · Shift+Enter for a new line. Maanyag is read-only and cannot change records.</p>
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
        };
        fitAssistantPanel();
        window.addEventListener('resize', fitAssistantPanel);

        /** Grow the message box with its text, up to its max height. */
        const growAssistantQuestion = () => {
            assistantQuestion.style.height = 'auto';
            assistantQuestion.style.height = `${assistantQuestion.scrollHeight}px`;
        };
        assistantQuestion.addEventListener('input', growAssistantQuestion);
        growAssistantQuestion();

        const scrollAssistantToEnd = () => {
            if (getComputedStyle(assistantMessages).overflowY === 'auto') {
                assistantMessages.scrollTo({ top: assistantMessages.scrollHeight, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            } else {
                assistantMessages.lastElementChild?.scrollIntoView({ block: 'nearest' });
            }
        };

        /** While Maanyag is answering, the send button spins and the shortcut buttons pause so nothing double-sends. */
        const setAssistantBusy = (busy) => {
            assistantBusy = busy;
            assistantMessages.setAttribute('aria-busy', busy ? 'true' : 'false');
            assistantSend?.setAttribute('aria-busy', busy ? 'true' : 'false');
            document.querySelectorAll('[data-assistant-question-form] button[name="question"]').forEach((button) => {
                button.disabled = busy;
                button.classList.toggle('opacity-60', busy);
            });
        };

        const showTyping = (visible) => {
            document.querySelector('[data-assistant-typing]')?.remove();

            if (visible && typingTemplate) {
                assistantMessages.appendChild(typingTemplate.content.firstElementChild.cloneNode(true));
                scrollAssistantToEnd();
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

            const exchange = assistantTemplate.content.firstElementChild.cloneNode(true);
            exchange.querySelector('[data-assistant-question]').textContent = question;

            document.getElementById('assistant-welcome')?.remove();
            document.querySelector('[data-assistant-header]')?.classList.replace('hidden', 'flex');
            assistantMessages.appendChild(exchange);

            return exchange;
        };

        const fillAssistantReply = (exchange, result) => {
            document.querySelector('[data-assistant-typing]')?.remove();
            const statuses = {
                answered: ['Answer', 'border-emerald-700', 'bg-emerald-50', 'text-emerald-950'],
                social: ['Chat', 'border-emerald-700', 'bg-emerald-50', 'text-emerald-950'],
                general_chat: ['General chat · not store facts', 'border-emerald-700', 'bg-emerald-50', 'text-emerald-950'],
                clarification: ['Quick question', 'border-emerald-700', 'bg-emerald-50', 'text-emerald-950'],
                declined: ['Not supported', 'border-amber-700', 'bg-amber-50', 'text-amber-950'],
                refused: ['Not enough information', 'border-amber-700', 'bg-amber-50', 'text-amber-950'],
                disabled: ['Store summaries paused', 'border-slate-400', 'bg-slate-50', 'text-slate-800'],
                invalid: ['Could not verify', 'border-slate-400', 'bg-slate-50', 'text-slate-800'],
                unavailable: ['Temporarily unavailable', 'border-slate-400', 'bg-slate-50', 'text-slate-800'],
            };
            const [label, ...classes] = statuses[result.status] ?? statuses.unavailable;
            const replyMood = assistantReplyMoodFor(result);
            exchange.querySelectorAll('[data-reply-mood]').forEach((avatar) => {
                if (avatar.dataset.replyMood !== replyMood) {
                    avatar.remove();
                }
            });

            exchange.dataset.assistantStatus = result.status;
            exchange.querySelector('[data-assistant-label]').textContent = `Maanyag · ${label}`;
            exchange.querySelector('[data-assistant-answer]').textContent = result.message;
            exchange.querySelector('[data-assistant-result]').classList.add(...classes);

            if (result.status === 'answered' && Array.isArray(result.sources)) {
                const sources = exchange.querySelector('[data-assistant-sources]');

                for (const source of result.sources) {
                    const line = document.createElement('p');
                    line.className = 'mt-4 border-t border-current/20 pt-3 text-xs font-semibold';
                    line.textContent = `Source: ${source.label} · As of ${source.as_of}`;
                    sources.appendChild(line);
                }
            }

            if (result.status === 'answered' && typeof result.download === 'string'
                && (result.download.startsWith('/assistant/sales-report.pdf?')
                    || result.download.startsWith('/assistant/store-overview.pdf?')
                    || result.download.startsWith('/assistant/report?'))) {
                const link = document.createElement('a');
                link.className = 'mt-4 inline-flex rounded-xl border border-emerald-800 bg-white px-4 py-2 text-xs font-bold text-emerald-950 hover:bg-emerald-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500';
                link.href = result.download;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                link.textContent = result.download.startsWith('/assistant/report?')
                    ? 'Open Maanyag report' : (result.download.startsWith('/assistant/store-overview.pdf?')
                        ? 'Open store overview PDF' : 'Open sales PDF');
                exchange.querySelector('[data-assistant-sources]').appendChild(link);
            }

            const reply = exchange.querySelector('[data-assistant-reply]');
            reply.classList.replace('hidden', 'flex');
            reply.classList.add('chat-enter');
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
                item.classList.add('chat-enter');
            }

            let today = chatList.querySelector('[data-chat-group="Today"] [data-chat-group-list]');

            if (!today) {
                const group = document.createElement('section');
                group.className = 'mb-3 last:mb-0';
                group.dataset.chatGroup = 'Today';
                group.innerHTML = '<h3 class="px-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">Today</h3><ul class="space-y-0.5" data-chat-group-list></ul>';
                chatList.prepend(group);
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
            input.className = 'block w-full rounded-lg border border-rose-300 bg-white px-3 py-2 text-sm font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-rose-200';
            link.classList.add('hidden');
            actions.classList.add('hidden');
            item.prepend(input);
            input.focus();
            input.select();

            const showTitle = (title) => {
                titleText.textContent = title;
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

        for (const form of assistantForms) {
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
                const restoreTypedQuestion = () => {
                    if (assistantQuestion.value.trim() === '') {
                        assistantQuestion.value = question;
                        growAssistantQuestion();
                    }
                };

                setAssistantBusy(true);
                const exchange = startAssistantExchange(question);

                if (typedInBox) {
                    assistantQuestion.value = '';
                    growAssistantQuestion();
                }

                playAssistantMoods([['thinking']]);
                showTyping(true);

                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: data,
                    });

                    if (!response.ok) {
                        throw new Error('Assistant request failed');
                    }

                    const { result, conversation } = await response.json();
                    fillAssistantReply(exchange, result);

                    if (conversation) {
                        rememberAssistantConversation(conversation);
                    }
                    const talkingFor = Math.min(3500, Math.max(1200, String(result.message ?? '').length * 25));
                    playAssistantMoods([['talking', talkingFor], [assistantReplyMoodFor(result), result.mood === 'caring' ? 6000 : 3000], ['idle']]);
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
                    assistantQuestion.focus({ preventScroll: true });
                    scrollAssistantToEnd();
                }
            });
        }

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
