{{-- The Owner's message bubble in a Maanyag chat. --}}
<div {{ $attributes->class(['flex justify-end gap-3']) }}>
    <div class="min-w-0 max-w-[85%] rounded-2xl rounded-tr-sm bg-rose-600 px-5 py-4 text-white shadow-sm sm:max-w-[75%]">
        <p class="text-xs font-bold text-rose-200">You</p>
        <p class="mt-2 wrap-break-word whitespace-pre-wrap text-sm font-medium leading-relaxed">{{ $slot }}</p>
    </div>
</div>
