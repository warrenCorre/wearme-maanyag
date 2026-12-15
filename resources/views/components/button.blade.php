@props([
    'variant' => 'primary',
    'size' => 'md',
    'icon' => null,
    'href' => null,
    'type' => 'button',
])

@php
    /** Text button tiers: primary (one per page), outline (secondary), and meaning-coloured outlines for state changes. */
    $variants = [
        'primary' => 'border-rose-600 bg-rose-600 text-white shadow-card hover:bg-rose-700 dark:hover:bg-rose-500',
        'outline' => 'border-rose-200 bg-surface text-slate-800 hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700',
        'caution' => 'border-slate-300 bg-surface text-slate-700 hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700',
        'good' => 'border-emerald-200 bg-surface text-emerald-700 hover:border-emerald-300 hover:bg-emerald-50',
    ];
    $sizes = [
        'md' => 'h-10 px-5 text-sm',
        'sm' => 'h-9 px-3.5 text-xs',
        'lg' => 'h-12 px-7 text-sm',
    ];
    $classes = 'inline-flex shrink-0 items-center justify-center gap-2 rounded-full border font-bold transition-colors disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 '
        .($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md']);
    $iconSize = $size === 'sm' ? 'h-4 w-4' : 'h-[18px] w-[18px]';
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class([$classes]) }}>
@else
    <button type="{{ $type }}" {{ $attributes->class([$classes]) }}>
@endif
    @if ($icon)
        <x-icon :name="$icon" :class="$iconSize" />
    @endif
    {{ $slot }}
@if ($href)
    </a>
@else
    </button>
@endif
