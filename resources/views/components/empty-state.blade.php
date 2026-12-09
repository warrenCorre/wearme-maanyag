@props(['icon' => 'inbox'])

<div {{ $attributes->class(['mt-6 flex flex-col items-center gap-3 rounded-3xl border border-dashed border-rose-200 bg-rose-50/40 px-6 py-10 text-center']) }}>
    <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-100 text-rose-600"><x-icon :name="$icon" class="h-6 w-6" /></span>
    <p class="max-w-md text-sm font-medium text-slate-500">{{ $slot }}</p>
</div>
