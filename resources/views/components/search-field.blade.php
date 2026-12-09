@props(['name' => 'q', 'value' => '', 'placeholder' => 'Search...', 'label' => 'Search'])

<div class="ml-auto flex w-full items-center gap-2 sm:w-[26rem]" role="search">
    <div class="relative min-w-0 flex-1">
        <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-rose-500" />
        <input class="w-full rounded-full border border-rose-300 bg-white py-2.5 pl-11 pr-4 text-sm font-medium text-slate-900 shadow-sm outline-none transition placeholder:text-slate-500 hover:border-rose-400 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="search" name="{{ $name }}" value="{{ $value }}" maxlength="100" placeholder="{{ $placeholder }}" aria-label="{{ $label }}">
    </div>
    <button class="shrink-0 rounded-full border border-rose-600 bg-rose-600 px-5 py-2.5 text-sm font-bold text-white shadow-card transition hover:bg-rose-700 focus-visible:ring-2 focus-visible:ring-rose-400" type="submit">Search</button>
</div>
