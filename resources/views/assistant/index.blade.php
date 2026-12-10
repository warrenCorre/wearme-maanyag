@extends('layouts.app')

@section('title', 'Maanyag Assistant - Wear Me Maanyag')
@section('page_title', 'Maanyag Assistant')
@section('page_description', 'Ask read-only store questions or say hi. The assistant cannot change records.')

@section('content')
    @php
        $suggestedQuestions = [
            ['label' => 'What happened in the store today?', 'question' => 'What happened in the store today?'],
            ['label' => 'Show me sales for this month.', 'question' => 'Show me sales for this month'],
            ['label' => 'How were sales last month?', 'question' => 'How were sales last month?'],
            ['label' => 'Summarize inventory status.', 'question' => 'Summarize inventory status'],
            ['label' => 'List low-stock products.', 'question' => 'List low-stock products'],
            ['label' => 'List best-selling products.', 'question' => 'List best-selling products'],
            ['label' => 'List recently collected products.', 'question' => 'List recently collected products'],
            ['label' => 'How much is still unpaid?', 'question' => 'How much is still unpaid?'],
            ['label' => 'How many damaged item adjustments?', 'question' => 'How many damaged item adjustments?'],
            ['label' => 'Summarize stock adjustments.', 'question' => 'Summarize stock adjustments'],
            ['label' => 'Summarize stock adjustments this month.', 'question' => 'Summarize stock adjustments this month'],
            ['label' => 'Show the latest unpaid sale.', 'question' => 'Show the latest unpaid sale'],
        ];
        $starterPrompts = [
            ['label' => 'Check Inventory', 'question' => 'Summarize inventory status'],
            ['label' => 'Sales Insights', 'question' => 'Show me sales for this month'],
            ['label' => 'Best Sellers', 'question' => 'List best-selling products'],
        ];
    @endphp

    <div class="grid gap-5 xl:grid-cols-[16rem_minmax(0,1fr)]">
        <aside class="order-2 space-y-4 xl:order-1" aria-label="Assistant shortcuts and limits">
            <div class="rounded-2xl border border-rose-200 bg-white p-5 shadow-card">
                <div>
                    <p class="font-display text-sm font-bold text-slate-900">This chat</p>
                    <p class="mt-0.5 text-xs font-medium text-slate-500">Chats stay in this visit only.</p>
                </div>
                <a class="mt-4 hidden items-center justify-center gap-2 rounded-xl border border-rose-600 bg-rose-600 px-4 py-3 text-sm font-bold text-white transition hover:bg-rose-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 xl:flex" href="{{ route('assistant.index') }}">
                    <span aria-hidden="true">＋</span> New Chat
                </a>
                <details class="group mt-3 rounded-xl border border-rose-100 bg-rose-50/40 px-3 py-2">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 text-xs font-bold text-rose-700 [&::-webkit-details-marker]:hidden">
                        How chat data is handled
                        <svg class="h-4 w-4 transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    </summary>
                    <p class="mt-3 text-xs font-medium leading-relaxed text-slate-500">Follow up during this visit. With conversation sharing enabled, up to 40 screened public-chat exchanges are temporarily kept and may be sent to Gemini. New Chat, returning here, or logout clears them; they also expire after 20 minutes of inactivity. No permanent chat archive.</p>
                    <p class="mt-3 text-xs font-medium leading-relaxed text-amber-900">Before enabling conversation sharing: screened, non-identifying store questions may be sent to Gemini only to choose an approved skill. Brief casual replies can reach Gemini as typed after basic privacy checks. Free-text screening can miss a private detail, including a lowercase name. Do not enter names, contacts, sale numbers, or secrets. With separate store-data sharing and a completed store-sharing review, Gemini may phrase approved aggregate summaries (sales, current inventory, aggregate unpaid) and receive them for RAG embeddings; this is allowed on the free tier, where Google may use inputs to improve its products. Product names, private skills, customer details, individual sales and unscreened history stay local. Gemini cannot directly access the database.</p>
                </details>
            </div>

            <div class="rounded-2xl border border-rose-200 bg-white p-5">
                <p class="text-xs font-bold text-rose-600">Supported questions</p>
                <div class="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-1">
                    @foreach ($suggestedQuestions as $suggestion)
                        <form method="POST" action="{{ route('assistant.ask') }}" data-assistant-question-form>
                            @csrf
                            <button class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-left text-sm font-semibold leading-snug text-slate-700 transition hover:border-rose-400 hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-rose-500" type="submit" name="question" value="{{ $suggestion['question'] }}">
                                {{ $suggestion['label'] }}
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>

            <div class="rounded-2xl border border-rose-200 bg-rose-50 p-5">
                <p class="text-xs font-bold text-rose-600">Read-only</p>
                <p class="mt-2 text-sm font-medium leading-relaxed text-slate-700">
                    The assistant can explain verified totals, but it cannot create, edit, delete, archive, or settle records.
                </p>
            </div>

            @if (! config('services.gemini.allow_store_data', false))
                <div class="rounded-2xl border border-rose-200 bg-slate-50 p-5">
                    <p class="text-xs font-bold text-rose-600">Store summaries paused</p>
                    <p class="mt-2 text-sm font-medium leading-relaxed text-slate-700">
                        Store-data sharing with Gemini is disabled until the Owner approves the account and data-handling arrangement. Greetings and brief chat still work with a local fallback; conversation sharing has a separate approval setting.
                    </p>
                </div>
            @endif
        </aside>

        <section class="order-1 flex min-w-0 flex-col overflow-hidden rounded-2xl border border-rose-200 bg-white shadow-card xl:sticky xl:top-4 xl:order-2 xl:h-[max(32rem,calc(100dvh-var(--assistant-panel-top,2rem)-1rem))] xl:self-start" data-assistant-panel aria-label="Assistant conversation">
            <header class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 bg-rose-50/70 px-5 py-5 sm:px-7">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="relative h-14 w-14 shrink-0 {{ isset($result) ? 'block' : 'hidden' }}" data-assistant-avatar aria-hidden="true">
                        @foreach (['idle', 'waving', 'thinking', 'talking', 'happy', 'concerned', 'caring', 'sleeping'] as $headerMood)
                            <x-maanyag-avatar :class="$headerMood === 'idle' ? 'h-full w-full' : 'hidden h-full w-full'" data-mood-variant="{{ $headerMood }}" :mood="$headerMood" size="56" framed />
                        @endforeach
                    </span>
                    <div>
                        <p class="flex items-center gap-1.5 text-xs font-bold text-rose-600"><span class="h-2 w-2 rounded-full bg-emerald-500" data-assistant-status-dot></span><span data-assistant-status>Online</span> · Owner assistant · Read-only</p>
                        <h2 class="mt-1 text-lg font-bold leading-tight text-slate-900 sm:text-xl">Your smart assistant, Maanyag!</h2>
                        <p class="mt-1 text-xs font-medium text-slate-600">Say hi or ask a supported store question grounded in verified records.</p>
                    </div>
                </div>
                <a class="rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-bold text-slate-900 transition hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 xl:hidden" href="{{ route('assistant.index') }}">New Chat</a>
            </header>

            <div id="assistant-messages" class="flex min-h-[28rem] flex-1 flex-col gap-6 bg-[#fcfcfb] px-5 py-7 sm:px-7 xl:min-h-0 xl:overflow-y-auto" aria-live="polite">
                @isset($result)
                    @php
                        $resultClasses = match ($result['status']) {
                            'answered' => 'border-emerald-700 bg-emerald-50 text-emerald-950',
                            'social' => 'border-emerald-700 bg-emerald-50 text-emerald-950',
                            'general_chat' => 'border-emerald-700 bg-emerald-50 text-emerald-950',
                            'clarification' => 'border-emerald-700 bg-emerald-50 text-emerald-950',
                            'declined', 'refused' => 'border-amber-700 bg-amber-50 text-amber-950',
                            default => 'border-slate-400 bg-slate-50 text-slate-800',
                        };
                        $resultLabel = match ($result['status']) {
                            'answered' => 'Answer',
                            'social' => 'Chat',
                            'general_chat' => 'General chat · not store facts',
                            'clarification' => 'Quick question',
                            'declined' => 'Not supported',
                            'refused' => 'Not enough information',
                            'disabled' => 'Store summaries paused',
                            'invalid' => 'Could not verify',
                            default => 'Temporarily unavailable',
                        };
                        $resultMood = $result['mood'] ?? 'happy';
                    @endphp

                    <div class="flex justify-end gap-3">
                        <div class="min-w-0 max-w-[85%] rounded-2xl rounded-tr-sm bg-rose-600 px-5 py-4 text-white shadow-sm sm:max-w-[75%]">
                            <p class="text-xs font-bold text-rose-200">You</p>
                            <p class="mt-2 wrap-break-word whitespace-pre-wrap text-sm font-medium leading-relaxed">{{ $question }}</p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3" role="status">
                        <x-maanyag-avatar :mood="$resultMood" size="36" :animated="false" />
                        <div class="min-w-0 max-w-[85%] rounded-2xl rounded-tl-sm border-2 px-5 py-4 sm:max-w-[75%] {{ $resultClasses }}">
                            <p class="text-xs font-bold ">Maanyag · {{ $resultLabel }}</p>
                            <p class="mt-3 wrap-break-word whitespace-pre-line text-sm font-medium leading-relaxed">{{ $result['message'] }}</p>
                            @if ($result['status'] === 'answered' && ! empty($result['sources']))
                                @foreach ($result['sources'] as $source)
                                    <p class="mt-4 border-t border-current/20 pt-3 text-xs font-semibold">Source: {{ $source['label'] }} · As of {{ $source['as_of'] }}</p>
                                @endforeach
                            @endif
                            @if ($result['status'] === 'answered' && isset($result['download']) && (str_starts_with($result['download'], '/assistant/sales-report.pdf?') || str_starts_with($result['download'], '/assistant/store-overview.pdf?') || str_starts_with($result['download'], '/assistant/report?')))
                                <a class="mt-4 inline-flex rounded-xl border border-emerald-800 bg-white px-4 py-2 text-xs font-bold text-emerald-950 hover:bg-emerald-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" href="{{ $result['download'] }}" target="_blank" rel="noopener noreferrer">{{ str_starts_with($result['download'], '/assistant/report?') ? 'Open Maanyag report' : (str_starts_with($result['download'], '/assistant/store-overview.pdf?') ? 'Open store overview PDF' : 'Open sales PDF') }}</a>
                            @endif
                        </div>
                    </div>
                @else
                    <div id="assistant-welcome" class="flex flex-1 flex-col items-center justify-center text-center">
                        <x-maanyag-avatar mood="waving" size="80" framed aria-hidden="true" />
                        <h3 class="mt-4 text-2xl font-bold tracking-tight text-slate-900">Hi! How can I help you today?</h3>
                        <p class="mt-2 max-w-md text-sm font-medium leading-relaxed text-slate-600">Ask about today, sales, inventory, best sellers, unpaid balances, or aggregate stock-adjustment or damaged-item totals. Or just say hi!</p>
                        <div class="mt-5 flex flex-wrap justify-center gap-2">
                            @foreach ($starterPrompts as $starterPrompt)
                                <form method="POST" action="{{ route('assistant.ask') }}" data-assistant-question-form>
                                    @csrf
                                    <button class="rounded-full border border-rose-500 bg-white px-4 py-2 text-xs font-bold text-rose-600 transition hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" type="submit" name="question" value="{{ $starterPrompt['question'] }}">{{ $starterPrompt['label'] }}</button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                @endisset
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

            <form method="POST" action="{{ route('assistant.ask') }}" class="border-t border-slate-200 bg-white px-5 py-5 sm:px-7" data-assistant-question-form>
                @csrf
                <label class="text-xs font-bold text-rose-600" for="question">Ask Maanyag</label>
                <div class="mt-2 flex items-end gap-2 rounded-2xl border border-rose-200 bg-white p-2 transition-[border-color,box-shadow] focus-within:border-rose-500 focus-within:shadow-[0_0_0_4px_rgb(252_207_223/0.6)]">
                    <textarea
                        class="max-h-40 min-h-11 min-w-0 flex-1 resize-none border-0 px-2 py-2.5 text-sm font-medium leading-6 text-slate-900 placeholder:text-slate-400 focus:outline-none"
                        id="question"
                        name="question"
                        rows="1"
                        maxlength="500"
                        required
                        placeholder="Say hi or ask a supported store question..."
                    >{{ old('question', \Illuminate\Support\Str::limit((string) request()->query('draft', ''), 500, '')) }}</textarea>
                    <button class="group/send flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-600 text-white transition hover:bg-rose-700 active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 aria-busy:cursor-wait aria-busy:bg-rose-400" type="submit" aria-label="Send question" data-assistant-send>
                        <svg class="h-5 w-5 transition-transform group-hover/send:translate-x-0.5 group-aria-busy/send:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h15m-6-6 6 6-6 6" /></svg>
                        <svg class="hidden h-5 w-5 animate-spin group-aria-busy/send:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9" /></svg>
                    </button>
                </div>
                <p class="mt-2 text-xs font-medium text-slate-500">Enter to send · Shift+Enter for a new line. Maximum 500 characters. Brief chat is local unless separate conversation sharing is enabled; store facts use verified skills. The latest unpaid sale is shown locally to the Owner.</p>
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

        const assistantStatusLabels = { idle: 'Online', waving: 'Online', thinking: 'Thinking…', talking: 'Replying…', happy: 'Online', concerned: 'Having trouble', caring: 'Here for you', sleeping: 'Resting' };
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

        const assistantPanel = document.querySelector('[data-assistant-panel]');
        const assistantSend = document.querySelector('[data-assistant-send]');
        const assistantHeaderAvatar = document.querySelector('[data-assistant-avatar]');

        /** Fit the chat panel to the screen from where it starts, so the message box is visible without scrolling. */
        const fitAssistantPanel = () => {
            assistantPanel?.style.setProperty('--assistant-panel-top', `${Math.round(assistantPanel.getBoundingClientRect().top + window.scrollY)}px`);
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
            const variants = document.querySelectorAll('[data-assistant-avatar] [data-mood-variant]');
            const status = document.querySelector('[data-assistant-status]');
            const dot = document.querySelector('[data-assistant-status-dot]');

            assistantMood = mood;
            variants.forEach((variant) => variant.classList.toggle('hidden', variant.dataset.moodVariant !== mood));

            if (status) {
                status.textContent = assistantStatusLabels[mood] ?? 'Online';
            }

            dot?.classList.toggle('bg-emerald-500', !['thinking', 'talking', 'concerned', 'sleeping'].includes(mood));
            dot?.classList.toggle('bg-amber-400', mood === 'thinking' || mood === 'talking');
            dot?.classList.toggle('bg-rose-500', mood === 'concerned');
            dot?.classList.toggle('bg-slate-400', mood === 'sleeping');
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
            assistantHeaderAvatar?.classList.replace('hidden', 'block');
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

                    const { result } = await response.json();
                    fillAssistantReply(exchange, result);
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
