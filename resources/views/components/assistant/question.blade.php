{{-- The Owner's message in a Maanyag chat: a rounded pill on the right. --}}
<div {{ $attributes->class(['flex justify-end']) }}>
    <div class="min-w-0 max-w-[85%] rounded-3xl bg-rose-600 px-5 py-3 text-white shadow-sm sm:max-w-[70%]">
        <p class="wrap-break-word whitespace-pre-wrap text-[15px] font-medium leading-relaxed">{{ $slot }}</p>
    </div>
</div>
