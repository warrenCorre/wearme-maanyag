@props(['label', 'value', 'hint' => null, 'icon' => 'tag', 'tone' => 'default', 'index' => 0, 'compact' => false])

@php
    $tones = [
        'default' => ['card' => 'border-rose-100 bg-white', 'tile' => 'bg-rose-50 text-rose-600', 'value' => 'text-slate-900'],
        'alert' => ['card' => 'border-rose-200 bg-gradient-to-br from-rose-50 to-white', 'tile' => 'bg-rose-100 text-rose-700', 'value' => 'text-rose-700'],
        'good' => ['card' => 'border-emerald-100 bg-white', 'tile' => 'bg-emerald-100 text-emerald-700', 'value' => 'text-slate-900'],
        'warn' => ['card' => 'border-amber-100 bg-white', 'tile' => 'bg-amber-100 text-amber-700', 'value' => 'text-slate-900'],
    ];
    $style = $tones[$tone] ?? $tones['default'];
    $isFigure = is_numeric($value) || str_starts_with((string) $value, '₱');
@endphp

<div {{ $attributes->class(['reveal card-lift flex min-w-0 items-start gap-4 rounded-3xl border p-5 shadow-card', 'max-sm:flex-col max-sm:gap-3 max-sm:p-4' => $compact, $style['card']]) }} style="--i: {{ $index }}">
    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl {{ $style['tile'] }}"><x-icon :name="$icon" /></span>
    <div class="min-w-0">
        <p class="text-sm font-medium text-slate-500">{{ $label }}</p>
        <p class="mt-0.5 font-display font-extrabold tabular-nums tracking-tight {{ $isFigure ? 'whitespace-nowrap text-xl 2xl:text-2xl' : 'break-words text-2xl' }} {{ $style['value'] }}" @if ($isFigure) data-count-up @endif>{{ $value }}</p>
        @if ($hint)
            <p class="mt-0.5 text-xs font-medium text-slate-500">{{ $hint }}</p>
        @endif
    </div>
</div>
