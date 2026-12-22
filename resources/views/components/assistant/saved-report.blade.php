@props(['report' => null, 'conversation' => null])

{{-- One saved report: a click makes it again with the latest figures, the bin removes it. --}}
<li class="group/report relative" data-saved-report="{{ $report?->id }}">
    <form method="POST" action="{{ route('assistant.ask') }}" data-assistant-question-form>
        @csrf
        <input type="hidden" name="conversation" value="{{ $conversation }}" data-assistant-conversation-input>
        <button class="flex min-h-10 w-full items-center gap-2.5 rounded-lg py-2 pl-3 pr-9 text-left text-[13px] font-semibold leading-snug text-slate-600 transition-colors hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-rose-500" type="submit" name="question" value="{{ $report?->question() }}" title="Make it again with the latest figures">
            <x-icon name="bookmark" class="h-4 w-4 shrink-0 text-rose-500" />
            <span class="line-clamp-3 min-w-0 wrap-break-word" data-saved-report-name>{{ $report?->name }}</span>
        </button>
    </form>
    <form class="absolute inset-y-0 right-1 flex items-center opacity-0 transition-opacity group-focus-within/report:opacity-100 group-hover/report:opacity-100 [@media(hover:none)]:opacity-100" method="POST" action="{{ $report === null ? '#' : route('assistant.saved-reports.destroy', $report, false) }}" data-confirm="Files you already made stay in your chats." data-confirm-title="Remove this saved report?" data-confirm-label="Remove" data-saved-report-delete>
        @csrf
        @method('DELETE')
        <button class="rounded-md p-1.5 text-slate-400 transition-colors hover:bg-surface hover:text-rose-700 focus-visible:outline-2 focus-visible:outline-rose-500" type="submit" aria-label="Remove saved report" title="Remove">
            <x-icon name="trash" class="h-4 w-4" />
        </button>
    </form>
</li>
