@props([
    'status' => 'unavailable',
    'message' => '',
    'mood' => null,
    'sources' => [],
    'download' => null,
])

@php
    /** Maanyag's reply bubble, styled by the reply status. */
    $messageHtml = preg_replace('/\*\*(.+?)\*\*/su', '<strong class="font-bold text-slate-900">$1</strong>', e($message));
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
        && (str_starts_with($download, '/assistant/sales-report.pdf?') || str_starts_with($download, '/assistant/store-overview.pdf?') || str_starts_with($download, '/assistant/report?'));
@endphp

<div {{ $attributes->class(['flex items-start gap-3']) }} role="status">
    <x-maanyag-avatar :mood="$mood" size="36" :animated="false" />
    <div class="min-w-0 max-w-3xl flex-1 pt-0.5">
        <p class="text-sm font-bold text-slate-900">Maanyag<span class="ml-1 text-xs font-semibold {{ $noteClasses }}">{{ $note === null ? '' : '· '.$note }}</span></p>
        <p class="mt-1.5 wrap-break-word whitespace-pre-line text-[15px] font-medium leading-7 text-slate-800">{!! $messageHtml !!}</p>
        @if ($status === 'answered' && is_array($sources))
            @foreach ($sources as $source)
                <p class="mt-3 text-xs font-medium text-slate-500">Source: {{ $source['label'] ?? '' }} · As of {{ $source['as_of'] ?? '' }}</p>
            @endforeach
        @endif
        @if ($downloadIsSafe)
            <a class="mt-3 inline-flex rounded-full border border-rose-300 bg-white px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" href="{{ $download }}" target="_blank" rel="noopener noreferrer">{{ str_starts_with($download, '/assistant/report?') ? 'Open Maanyag report' : (str_starts_with($download, '/assistant/store-overview.pdf?') ? 'Open store overview PDF' : 'Open sales PDF') }}</a>
        @endif
    </div>
</div>
