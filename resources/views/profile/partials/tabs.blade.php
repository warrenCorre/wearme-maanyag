@php
    $tabs = array_filter([
        ['label' => 'Profile', 'route' => 'profile.show', 'icon' => 'user-check', 'shown' => true],
        ['label' => 'My settings', 'route' => 'profile.settings.edit', 'icon' => 'sliders', 'shown' => true],
        ['label' => 'Store settings', 'route' => 'profile.store.edit', 'icon' => 'tag', 'shown' => auth()->user()->isStoreOwner()],
    ], fn (array $tab): bool => $tab['shown']);
@endphp

<nav class="mb-5 flex flex-wrap gap-2" aria-label="Profile sections">
    @foreach ($tabs as $tab)
        @php($isCurrent = request()->routeIs($tab['route']))
        <a class="inline-flex h-10 items-center gap-2 rounded-full border px-4 text-sm font-bold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 {{ $isCurrent ? 'border-rose-600 bg-rose-600 text-white shadow-card' : 'border-rose-200 bg-white text-slate-700 hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700' }}" href="{{ route($tab['route']) }}" @if ($isCurrent) aria-current="page" @endif>
            <x-icon :name="$tab['icon']" class="h-4 w-4" />{{ $tab['label'] }}
        </a>
    @endforeach
</nav>
