{{-- The button row that closes a form's card. Keep it inside the card it saves, with the main button last. --}}
<div {{ $attributes->class(['flex flex-wrap items-center justify-end gap-3 border-t border-rose-100 pt-5']) }}>
    {{ $slot }}
</div>
