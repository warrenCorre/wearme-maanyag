@props([
    'status' => 'unavailable',
    'message' => '',
    'mood' => null,
    'sources' => [],
    'download' => null,
])

@php
    /** Maanyag's reply bubble, styled by the reply status. */
    $messageHtml = preg_replace('/\*\*(.+?)\*\*/su', '<strong class="font-extrabold">$1</strong>', e($message));
    [$label, $classes] = match ($status) {
        'answered' => ['Answer', 'border-emerald-700 bg-emerald-50 text-emerald-950'],
        'social' => ['Chat', 'border-emerald-700 bg-emerald-50 text-emerald-950'],
        'general_chat' => ['Just chatting · not from your records', 'border-emerald-700 bg-emerald-50 text-emerald-950'],
        'clarification' => ['Quick question', 'border-emerald-700 bg-emerald-50 text-emerald-950'],
        'declined' => ['Not supported', 'border-amber-700 bg-amber-50 text-amber-950'],
        'refused' => ['Not enough information', 'border-amber-700 bg-amber-50 text-amber-950'],
        'disabled' => ['Store summaries paused', 'border-slate-400 bg-slate-50 text-slate-800'],
        'invalid' => ['Could not verify', 'border-slate-400 bg-slate-50 text-slate-800'],
        default => ['Temporarily unavailable', 'border-slate-400 bg-slate-50 text-slate-800'],
    };
    $mood ??= in_array($status, ['answered', 'social', 'general_chat'], true) ? 'happy' : ($status === 'clarification' ? 'thinking' : 'concerned');
    $downloadIsSafe = $status === 'answered' && is_string($download)
        && (str_starts_with($download, '/assistant/sales-report.pdf?') || str_starts_with($download, '/assistant/store-overview.pdf?') || str_starts_with($download, '/assistant/report?'));
@endphp

<div {{ $attributes->class(['flex items-start gap-3']) }} role="status">
    <x-maanyag-avatar :mood="$mood" size="36" :animated="false" />
    <div class="min-w-0 max-w-[85%] rounded-2xl rounded-tl-sm border-2 px-5 py-4 sm:max-w-[75%] {{ $classes }}">
        <p class="text-xs font-bold">Maanyag · {{ $label }}</p>
        <p class="mt-3 wrap-break-word whitespace-pre-line text-sm font-medium leading-relaxed">{!! $messageHtml !!}</p>
        @if ($status === 'answered' && is_array($sources))
            @foreach ($sources as $source)
                <p class="mt-4 border-t border-current/20 pt-3 text-xs font-semibold">Source: {{ $source['label'] ?? '' }} · As of {{ $source['as_of'] ?? '' }}</p>
            @endforeach
        @endif
        @if ($downloadIsSafe)
            <a class="mt-4 inline-flex rounded-xl border border-emerald-800 bg-white px-4 py-2 text-xs font-bold text-emerald-950 hover:bg-emerald-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" href="{{ $download }}" target="_blank" rel="noopener noreferrer">{{ str_starts_with($download, '/assistant/report?') ? 'Open Maanyag report' : (str_starts_with($download, '/assistant/store-overview.pdf?') ? 'Open store overview PDF' : 'Open sales PDF') }}</a>
        @endif
    </div>
</div>
