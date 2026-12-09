@props(['icon' => null, 'mood' => 'idle', 'title' => null])

{{-- Empty list message. Maanyag appears by default; pass an icon to show a plain icon instead. Optional title and actions slot. --}}
<div {{ $attributes->class(['mt-6 flex flex-col items-center gap-3 rounded-3xl border border-dashed border-rose-200 bg-rose-50/40 px-6 py-10 text-center']) }}>
    @if ($icon)
        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-100 text-rose-600"><x-icon :name="$icon" class="h-6 w-6" /></span>
    @else
        <x-maanyag-avatar :mood="$mood" size="72" framed aria-hidden="true" />
    @endif
    @if ($title)
        <p class="font-display text-base font-bold text-slate-900">{{ $title }}</p>
    @endif
    <p class="max-w-md text-sm font-medium text-slate-500">{{ $slot }}</p>
    @isset($actions)
        <div class="mt-1 flex flex-wrap items-center justify-center gap-2">{{ $actions }}</div>
    @endisset
</div>
