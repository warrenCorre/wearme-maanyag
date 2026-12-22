@props(['name', 'label', 'options', 'selected', 'hint' => null, 'icons' => []])

{{-- A short list of choices where exactly one applies, shown side by side like the period buttons on Reports. Pass icons (value => icon name) to show icons, with the words kept for screen readers and as a tooltip. --}}
<fieldset {{ $attributes->class(['flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-6']) }} @if ($hint) aria-describedby="{{ $name }}-hint" @endif>
    <legend class="sr-only">{{ $label }}</legend>
    <div class="min-w-0">
        <p class="text-sm font-bold text-slate-900" aria-hidden="true">{{ $label }}</p>
        @if ($hint)
            <p class="mt-1 text-xs font-medium leading-relaxed text-slate-500" id="{{ $name }}-hint">{{ $hint }}</p>
        @endif
    </div>
    <div class="inline-flex w-fit max-w-full shrink-0 flex-wrap rounded-xl border border-rose-200 bg-rose-50/60 p-1">
        @foreach ($options as $value => $option)
            <label class="cursor-pointer">
                <input class="peer sr-only" type="radio" name="{{ $name }}" value="{{ $value }}" @checked((string) old($name, $selected) === (string) $value)>
                @if (isset($icons[$value]))
                    <span class="flex h-9 w-10 items-center justify-center rounded-lg text-slate-500 transition hover:text-rose-700 peer-checked:bg-surface peer-checked:text-rose-700 peer-checked:shadow-card peer-focus-visible:ring-2 peer-focus-visible:ring-rose-400" title="{{ $option }}"><x-icon :name="$icons[$value]" class="h-[18px] w-[18px]" /><span class="sr-only">{{ $option }}</span></span>
                @else
                    <span class="block rounded-lg px-3 py-1.5 text-sm font-bold text-slate-600 transition hover:text-rose-700 peer-checked:bg-surface peer-checked:text-rose-700 peer-checked:shadow-card peer-focus-visible:ring-2 peer-focus-visible:ring-rose-400">{{ $option }}</span>
                @endif
            </label>
        @endforeach
    </div>
</fieldset>
