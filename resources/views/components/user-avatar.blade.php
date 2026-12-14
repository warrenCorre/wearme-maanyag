@props(['user', 'initials' => null])

{{-- A person's photo, or their initial when they have none. The name is always written beside it, so it stays decorative. --}}
<span {{ $attributes->class(['flex shrink-0 items-center justify-center overflow-hidden rounded-full']) }} aria-hidden="true">
    @if ($user->photoUrl())
        <img class="h-full w-full object-cover" src="{{ $user->photoUrl() }}" alt="" width="512" height="512" decoding="async">
    @else
        {{ $initials ?? mb_strtoupper(mb_substr($user->name, 0, 1)) }}
    @endif
</span>
