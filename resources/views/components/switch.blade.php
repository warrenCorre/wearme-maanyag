@props(['name', 'label', 'checked' => false, 'hint' => null])

{{-- An on/off setting. The hidden 0 is sent when the switch is off, because browsers leave out unticked boxes. --}}
<div {{ $attributes->class(['flex items-center justify-between gap-6']) }}>
    <div class="min-w-0">
        <label class="text-sm font-bold text-slate-900" for="{{ $name }}">{{ $label }}</label>
        @if ($hint)
            <p class="mt-1 text-xs font-medium leading-relaxed text-slate-500" id="{{ $name }}-hint">{{ $hint }}</p>
        @endif
    </div>
    <input type="hidden" name="{{ $name }}" value="0">
    <label class="relative inline-flex shrink-0 cursor-pointer">
        <input class="peer sr-only" type="checkbox" role="switch" id="{{ $name }}" name="{{ $name }}" value="1" @checked((bool) old($name, $checked)) @if ($hint) aria-describedby="{{ $name }}-hint" @endif>
        <span class="h-7 w-12 rounded-full bg-slate-300 transition-colors peer-checked:bg-rose-600 peer-focus-visible:ring-2 peer-focus-visible:ring-rose-400 peer-focus-visible:ring-offset-2" aria-hidden="true"></span>
        <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-surface shadow-sm transition-transform peer-checked:translate-x-5" aria-hidden="true"></span>
    </label>
</div>
