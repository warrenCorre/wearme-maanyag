@props([
    'icon',
    'label',
    'context' => null,
    'href' => null,
    'type' => 'button',
    'tone' => 'neutral',
])

@php
    /**
     * A quiet icon-only action for table rows. The label is the tooltip and the accessible name.
     * In a table's last column the tooltip opens to the left, so it never widens the table.
     */
    $tones = [
        'neutral' => 'hover:bg-slate-100 hover:text-slate-900',
        'danger' => 'hover:bg-red-50 hover:text-red-600',
    ];
    $classes = 'group/tip relative inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-slate-500 transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-rose-500 '.($tones[$tone] ?? $tones['neutral']);
    $accessibleName = trim($label.' '.$context);
@endphp

@if ($href)
    <a href="{{ $href }}" aria-label="{{ $accessibleName }}" {{ $attributes->class([$classes]) }}>
@else
    <button type="{{ $type }}" aria-label="{{ $accessibleName }}" {{ $attributes->class([$classes]) }}>
@endif
    <x-icon :name="$icon" class="h-[18px] w-[18px]" />
    <span aria-hidden="true" class="pointer-events-none absolute bottom-full left-1/2 z-30 mb-1.5 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-900 dark:bg-slate-200 px-2 py-1 text-[11px] font-semibold text-white opacity-0 shadow-lg transition-opacity duration-150 group-hover/tip:opacity-100 group-focus-visible/tip:opacity-100 [td:last-child_&]:left-auto [td:last-child_&]:right-0 [td:last-child_&]:translate-x-0">{{ $label }}</span>
@if ($href)
    </a>
@else
    </button>
@endif
