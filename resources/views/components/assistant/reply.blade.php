@props([
    'status' => 'unavailable',
    'message' => '',
    'mood' => null,
    'sources' => [],
    'download' => null,
    'downloadLabel' => null,
    'link' => null,
    'suggestions' => [],
    'conversation' => null,
])

@php
    /** Maanyag's reply bubble, styled by the reply status. */
    $bold = fn (string $text): string => preg_replace('/\*\*(.+?)\*\*/su', '<strong class="font-bold text-slate-900">$1</strong>', e($text));

    /** Paragraphs, bullet lists and numbered steps, in the order Maanyag wrote them. The chat script builds the same blocks. */
    $blocks = [];
    foreach (preg_split('/\R/u', (string) $message) as $line) {
        [$type, $text] = match (true) {
            preg_match('/^- (.+)$/u', $line, $match) === 1 => ['ul', $match[1]],
            preg_match('/^\d+\. (.+)$/u', $line, $match) === 1 => ['ol', $match[1]],
            default => ['p', trim($line)],
        };
        if ($text === '') {
            continue;
        }
        if ($type !== 'p' && $blocks !== [] && end($blocks)['type'] === $type) {
            $blocks[array_key_last($blocks)]['items'][] = $text;
        } else {
            $blocks[] = ['type' => $type, 'items' => [$text]];
        }
    }
    $linkIsSafe = is_array($link) && is_string($link['url'] ?? null) && preg_match('#^/(?!/)#', $link['url']) === 1;
    [$note, $noteClasses] = match ($status) {
        'answered', 'social', 'clarification' => [null, ''],
        'general_chat' => ['Just chatting · not from your records', 'text-slate-500'],
        'declined' => ['Not supported', 'text-amber-700'],
        'refused' => ['Not enough information', 'text-amber-700'],
        'disabled' => ['Store summaries paused', 'text-slate-500'],
        'invalid' => ['Could not verify', 'text-slate-500'],
        default => ['Temporarily unavailable', 'text-slate-500'],
    };
    $mood ??= in_array($status, ['answered', 'social', 'general_chat'], true) ? 'happy' : ($status === 'clarification' ? 'thinking' : 'concerned');
    $downloadIsSafe = $status === 'answered' && is_string($download)
        && (str_starts_with($download, '/assistant/sales-report.pdf?') || str_starts_with($download, '/assistant/store-overview.pdf?') || str_starts_with($download, '/assistant/report?')
            || str_starts_with($download, '/reports/sales/export?') || str_starts_with($download, '/reports/inventory/export?'));
@endphp

<div {{ $attributes->class(['flex items-start gap-3']) }} role="status">
    <x-maanyag-avatar :mood="$mood" size="36" :animated="false" />
    <div class="min-w-0 max-w-3xl flex-1 pt-0.5">
        <p class="text-sm font-bold text-slate-900">Maanyag<span class="ml-1 text-xs font-semibold {{ $noteClasses }}">{{ $note === null ? '' : '· '.$note }}</span></p>
        <div data-assistant-answer class="mt-1.5 space-y-2.5 wrap-break-word text-[15px] font-medium leading-7 text-slate-800">
            @foreach ($blocks as $block)
                @if ($block['type'] === 'p')
                    <p>{!! $bold($block['items'][0]) !!}</p>
                @elseif ($block['type'] === 'ul')
                    <ul class="list-disc space-y-1 pl-5 marker:text-rose-400">
                        @foreach ($block['items'] as $item)
                            <li>{!! $bold($item) !!}</li>
                        @endforeach
                    </ul>
                @else
                    <ol class="list-decimal space-y-1 pl-5 marker:font-bold marker:text-rose-500">
                        @foreach ($block['items'] as $item)
                            <li>{!! $bold($item) !!}</li>
                        @endforeach
                    </ol>
                @endif
            @endforeach
        </div>
        @if ($status === 'answered' && is_array($sources))
            @foreach ($sources as $source)
                <p class="mt-3 text-xs font-medium text-slate-500">Source: {{ $source['label'] ?? '' }} · As of {{ $source['as_of'] ?? '' }}</p>
            @endforeach
        @endif
        @if ($downloadIsSafe)
            <a class="mt-3 inline-flex rounded-full border border-rose-300 bg-surface px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" href="{{ $download }}" target="_blank" rel="noopener noreferrer">{{ $downloadLabel ?? (str_starts_with($download, '/assistant/report?') ? 'Open Maanyag report' : (str_starts_with($download, '/assistant/store-overview.pdf?') ? 'Open store overview PDF' : 'Open sales PDF')) }}</a>
        @endif
        @if ($linkIsSafe)
            <a class="mt-3 inline-flex items-center gap-1.5 rounded-full border border-rose-300 bg-surface px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" href="{{ $link['url'] }}">{{ $link['label'] ?? 'Open page' }} <span aria-hidden="true">→</span></a>
        @endif
        @if (in_array($status, ['answered', 'general_chat'], true))
            <button class="-ml-1.5 mt-2 inline-flex min-h-8 items-center gap-1.5 rounded-lg px-1.5 text-xs font-semibold text-slate-500 transition hover:text-rose-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" type="button" data-assistant-copy><x-icon name="copy" class="h-3.5 w-3.5" /><span aria-live="polite">Copy</span></button>
        @endif
        @if ($suggestions !== [])
            <form class="mt-4 flex flex-wrap gap-2" method="POST" action="{{ route('assistant.ask') }}" data-assistant-question-form data-assistant-suggestions aria-label="Suggested questions">
                @csrf
                <input type="hidden" name="conversation" value="{{ $conversation }}" data-assistant-conversation-input>
                @foreach ($suggestions as $suggestion)
                    <button class="min-h-9 rounded-full border border-rose-200 bg-rose-50/60 px-3.5 py-1.5 text-left text-xs font-bold text-rose-700 transition hover:border-rose-400 hover:bg-rose-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" type="submit" name="question" value="{{ $suggestion }}">{{ $suggestion }}</button>
                @endforeach
            </form>
        @endif
    </div>
</div>
