{{--
    Phones and tablets: one compact list row (picture, name, a line of detail, a status on the right).
    Tapping it opens the row's action sheet ("sheet"), or presses an existing button by its id ("press"),
    such as the table's Update button, so the same window opens with the same data. With neither, the row
    only shows information and is not a button. Pass saved for the row that was just added or edited.
--}}
@props(['sheet' => null, 'press' => null, 'saved' => false])

@php($isAction = $sheet || $press)

<li data-list-row @if ($saved) data-just-saved @endif>
    @if ($isAction)
        <button type="button" @if ($sheet) popovertarget="{{ $sheet }}" @endif @if ($press) data-press-for="{{ $press }}" aria-haspopup="dialog" @endif {{ $attributes->class(['group flex w-full items-center gap-3 rounded-2xl px-2 py-3 text-left transition-colors hover:bg-rose-50/70 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-rose-500']) }}>
    @else
        <div {{ $attributes->class(['flex w-full items-center gap-3 px-2 py-3']) }}>
    @endif
        {{ $media ?? '' }}
        <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-bold text-slate-900">{{ $slot }}</span>
            @isset($subtitle)
                <span class="mt-0.5 block truncate text-xs font-medium text-slate-500">{{ $subtitle }}</span>
            @endisset
        </span>
        @isset($aside)
            <span class="flex shrink-0 flex-col items-end gap-1 text-right">{{ $aside }}</span>
        @endisset
    @if ($isAction)
        <x-icon name="chevron-right" class="h-4 w-4 shrink-0 text-slate-400 transition-transform group-hover:translate-x-0.5" />
        </button>
    @else
        </div>
    @endif
    {{ $sheet_content ?? '' }}
</li>
