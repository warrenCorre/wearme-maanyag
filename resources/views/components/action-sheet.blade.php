{{--
    A row's details and actions, sliding up from the bottom on phones and tablets. A native popover:
    tapping outside it or pressing Escape closes it, with no script of its own.
--}}
@props(['id', 'title', 'subtitle' => null])

<div id="{{ $id }}" popover role="dialog" aria-label="{{ $title }}" {{ $attributes->class(['action-sheet']) }}>
    <span class="mx-auto mt-2.5 block h-1 w-10 rounded-full bg-rose-200" aria-hidden="true"></span>
    <div class="flex items-start gap-3 px-5 pb-3 pt-2">
        <div class="min-w-0 flex-1">
            <p class="break-words font-display text-lg font-extrabold leading-snug text-slate-900">{{ $title }}</p>
            @if ($subtitle)
                <p class="mt-0.5 text-xs font-medium text-slate-500">{{ $subtitle }}</p>
            @endif
        </div>
        <button class="-mr-2 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-slate-500 transition-colors hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-2 focus-visible:outline-rose-500" type="button" popovertarget="{{ $id }}" popovertargetaction="hide" aria-label="Close">
            <x-icon name="x" class="h-5 w-5" />
        </button>
    </div>
    @isset($details)
        <dl class="mx-5 grid grid-cols-2 gap-x-4 gap-y-3 rounded-2xl bg-rose-50/60 px-4 py-3 text-sm">{{ $details }}</dl>
    @endisset
    <div class="grid gap-2 px-5 pb-5 pt-4">{{ $slot }}</div>
</div>
