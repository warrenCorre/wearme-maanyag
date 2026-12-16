{{--
    Phones: a slim bar fixed to the bottom of the screen that presses the form's real button ("button", a
    selector), so long forms can be saved without scrolling to the end. It copies that button's on/off state
    and, when "total" is given, the running total, and it steps aside whenever the real button is on screen.
--}}
@props(['label', 'button', 'total' => null, 'caption' => 'Total'])

<div class="phone-submit-bar fixed inset-x-0 bottom-0 z-30 border-t border-rose-100 bg-surface/95 px-4 pb-[calc(0.75rem+env(safe-area-inset-bottom))] pt-3 shadow-lift backdrop-blur sm:hidden" data-phone-submit="{{ $button }}" @if ($total) data-phone-submit-total="{{ $total }}" @endif>
    <div class="mx-auto flex max-w-md items-center gap-3">
        @if ($total)
            <div class="min-w-0 flex-1">
                <p class="text-[11px] font-semibold text-slate-500">{{ $caption }}</p>
                <p class="truncate font-display text-lg font-extrabold tabular-nums text-rose-700" data-phone-submit-figure>₱0.00</p>
            </div>
        @endif
        <x-button :class="$total ? 'shrink-0' : 'w-full'" size="lg" icon="check" data-phone-submit-press>{{ $label }}</x-button>
    </div>
</div>
