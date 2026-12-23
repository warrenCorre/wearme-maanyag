@php
    $isOwner = auth()->user()->role === 'store_owner';
    $navigation = [
        ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'dashboard', 'pattern' => 'dashboard', 'owner' => true],
        ['label' => 'Products', 'icon' => 'products', 'route' => 'products.index', 'pattern' => 'products.*', 'owner' => true],
        ['label' => 'Sales', 'icon' => 'sales', 'route' => $isOwner ? 'sales' : 'sales.create', 'pattern' => $isOwner ? 'sales' : ['sales.create', 'receipts.*'], 'owner' => false],
        ['label' => 'Unpaid sales', 'icon' => 'unpaid', 'route' => 'unpaid.index', 'pattern' => 'unpaid.*', 'owner' => false],
        ['label' => 'Reports', 'icon' => 'reports', 'route' => 'reports.index', 'pattern' => 'reports.*', 'owner' => true],
        ['label' => 'Maanyag Assistant', 'icon' => 'assistant', 'route' => 'assistant.index', 'pattern' => 'assistant.*', 'owner' => true],
        ['label' => 'Cashiers', 'icon' => 'cashiers', 'route' => 'cashiers.index', 'pattern' => 'cashiers.*', 'owner' => true],
    ];
    $icon = fn (string $name, string $class = 'h-5 w-5'): string => view('components.icon', ['name' => $name, 'class' => $class])->render();

    /** Owner menu badges show where attention is needed, using the same counts as the Dashboard chips. */
    $navBadges = [];
    if ($isOwner) {
        $attention = app(\App\Services\DashboardService::class)->sidebarAttentionCounts();
        $navBadges = [
            'products.index' => $attention['needs_restock'] > 0 ? [
                'count' => $attention['needs_restock'],
                'label' => $attention['needs_restock'].' '.Str::plural('product', $attention['needs_restock']).' low or out of stock',
                'tone' => $attention['out_of_stock'] > 0 ? 'bg-rose-600 text-white' : 'bg-amber-300 text-amber-950',
            ] : null,
            'unpaid.index' => $attention['pending_unpaid'] > 0 ? [
                'count' => $attention['pending_unpaid'],
                'label' => $attention['pending_unpaid'].' unpaid '.Str::plural('balance', $attention['pending_unpaid']),
                'tone' => 'bg-rose-200 text-rose-800',
            ] : null,
        ];
    }

    /** The sidebar Maanyag card offers one question that fits the current page; the Dashboard has her own card, and the Assistant page is the chat itself. */
    $onAssistant = request()->routeIs('assistant.*');
    $assistantHints = [
        ['patterns' => ['products.adjustments.*'], 'label' => 'Summarize stock adjustments', 'question' => 'Summarize stock adjustments', 'icon' => 'sliders', 'nudge' => 'Want a quick tally of the adjustments?'],
        ['patterns' => ['products.*', 'categories.*'], 'label' => 'What is running low?', 'question' => 'List low-stock products', 'icon' => 'alert', 'nudge' => 'Want me to check what needs restocking?'],
        ['patterns' => ['sales', 'sales.*'], 'label' => 'How are sales this month?', 'question' => 'Show me sales for this month', 'icon' => 'trend', 'nudge' => 'Curious how this month is going?'],
        ['patterns' => ['unpaid.*'], 'label' => 'How much is still unpaid?', 'question' => 'How much is still unpaid?', 'icon' => 'peso', 'nudge' => 'Want the unpaid total in one line?'],
        ['patterns' => ['reports.*'], 'label' => 'What sells best?', 'question' => 'List best-selling products', 'icon' => 'tag', 'nudge' => 'Want to see what sells best?'],
    ];
    $assistantHint = null;
    if ($isOwner && ! $onAssistant && ! request()->routeIs('dashboard')) {
        $assistantHint = collect($assistantHints)->first(fn (array $hint): bool => request()->routeIs(...$hint['patterns']))
            ?? ['label' => 'What happened in the store today?', 'question' => 'What happened in the store today?', 'icon' => 'activity', 'nudge' => 'Want a quick look at today?'];
    }
    $manilaHour = now('Asia/Manila')->hour;
    $maanyagGreeting = $manilaHour < 12 ? 'Good morning' : ($manilaHour < 18 ? 'Good afternoon' : 'Good evening');
    /** No speech bubble on the Assistant page: the chat itself is already Maanyag talking. */
    $maanyagNudge = match (true) {
        $onAssistant => null,
        $assistantHint !== null => $assistantHint['nudge'],
        default => 'Ask me about sales, stock, or unpaid balances.',
    };
@endphp

<!DOCTYPE html>
<html lang="en" data-theme="{{ auth()->user()->preference('theme') }}" @unless (auth()->user()->preference('theme') === 'device') data-scheme="{{ auth()->user()->preference('theme') }}" @endunless @if (auth()->user()->preference('text_size') === 'large') data-text-size="large" @endif @if (auth()->user()->preference('reduce_motion')) data-motion="reduce" @endif>
<head>
    <meta charset="UTF-8">
    {{-- The sign-in page has no account to read, so this computer remembers the last theme used here. --}}
    <script>try { localStorage.setItem('wm.theme', document.documentElement.dataset.theme); } catch (error) {}</script>
    {{-- Before anything is drawn: "Device" follows the phone or computer's light or dark setting, and keeps following it if that changes. --}}
    {{-- A page change the browser cuts short rejects its transition steps; nothing waits on them, so keep them out of the console. --}}
    <script>(() => { const quiet = (event) => { const transition = event.viewTransition; if (transition) { [transition.ready, transition.finished, transition.updateCallbackDone].forEach((step) => step.catch(() => {})); } }; addEventListener('pageswap', quiet); addEventListener('pagereveal', quiet); })();</script>
    {{-- The sidebar's fold, remembered on this device; small laptops and tablets in landscape start on the icon rail until it is opened once. --}}
    <script>try { const saved = localStorage.getItem('wm.sidebar'); if (saved === 'collapsed' || (saved === null && innerWidth >= 1024 && innerWidth < 1280)) { document.documentElement.dataset.sidebar = 'collapsed'; } } catch (error) {}</script>
    <script>(() => { const root = document.documentElement; if (root.dataset.theme !== 'device') { return; } const dark = matchMedia('(prefers-color-scheme: dark)'); const apply = () => { root.dataset.scheme = dark.matches ? 'dark' : 'light'; }; apply(); dark.addEventListener('change', apply); })();</script>
    <meta name="viewport" content="@yield('viewport', 'width=device-width, initial-scale=1.0')">
    <title>@yield('title', 'Wear Me Maanyag')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/webp" href="{{ asset('images/wear-me-maanyag-logo-200.webp') }}">
    @vite('resources/css/app.css')
    @vite('resources/js/app.js')
    @if ($errors->any())
        <script>window.maanyagFormErrors = {!! Js::from($errors->messages()) !!};</script>
    @endif
    {{-- Fetch a sidebar page in the background while the pointer rests on its link, so the switch feels instant. The Dashboard is left out because a visit marks its entrance as played. --}}
    <script type="speculationrules">
        {"prefetch": [{"where": {"and": [{"selector_matches": "#app-sidebar nav a[href]"}, {"not": {"href_matches": "/dashboard"}}]}, "eagerness": "moderate"}]}
    </script>
    {{-- One answer for every script: the person's own setting, or their device's. --}}
    <script>window.prefersReducedMotion = () => document.documentElement.dataset.motion === 'reduce' || matchMedia('(prefers-reduced-motion: reduce)').matches;</script>
    @if ($maanyagNudge)
        {{-- Before first paint: if Maanyag's sidebar line is new since the last page, hold it back so ui.js can "speak" it word by word. --}}
        <script>try { if (!prefersReducedMotion() && sessionStorage.getItem('maanyag.sidebar.line') !== {!! Js::from($maanyagGreeting.'! '.$maanyagNudge) !!}) { document.documentElement.classList.add('maanyag-speaking'); } } catch (error) {}</script>
    @endif
</head>

<body class="min-h-screen text-slate-900">
    @stack('backdrop')
    <a class="skip-link" href="#main-content">Skip to main content</a>
    <div class="min-h-screen lg:flex">
        {{-- Phones and tablets: the sidebar button and the page's name; the menu slides in over the dimmed page. --}}
        <header class="sticky top-0 z-30 flex items-center gap-2 border-b border-rose-100 bg-surface/90 px-2.5 py-2 backdrop-blur sm:px-4 lg:hidden" data-app-bar>
            <button class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-rose-400 transition hover:bg-rose-50 hover:text-rose-600 focus-visible:ring-2 focus-visible:ring-rose-400" type="button" data-sidebar-open aria-controls="app-sidebar" aria-expanded="false" aria-label="Open menu" title="Open menu">
                {!! $icon('sidebar', 'h-6 w-6') !!}
            </button>
            {{-- A page can give the bar a shorter name ("bar_title") when its own title is long. --}}
            <p class="min-w-0 flex-1 truncate font-display text-lg font-extrabold tracking-tight text-slate-900" aria-hidden="true" data-bar-title>@hasSection('bar_title') @yield('bar_title') @else @yield('page_title') @endif</p>
            <a class="shrink-0 rounded-full p-1 focus-visible:outline-2 focus-visible:outline-rose-500" href="{{ request()->fullUrl() }}" title="Reload this page" data-logo-refresh>
                <img class="h-9 w-9 rounded-full ring-2 ring-surface dark:ring-rose-300" src="{{ asset('images/wear-me-maanyag-logo-200.webp') }}" alt="Wear Me Maanyag logo, reload this page" width="36" height="36">
            </a>
        </header>
        <div class="pointer-events-none fixed inset-0 z-40 bg-slate-950/40 opacity-0 transition-opacity duration-300 lg:hidden" data-sidebar-overlay></div>

        <aside id="app-sidebar" class="fixed inset-y-0 left-0 z-50 w-72 max-w-[82vw] -translate-x-full overflow-y-auto rounded-r-3xl border-r border-rose-100 bg-surface shadow-lift transition-transform duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] lg:rounded-none lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:max-w-none lg:shrink-0 lg:translate-x-0 lg:shadow-none xl:w-72 lg:w-64">
            <div class="flex min-h-full flex-col">

                <div class="sidebar-head relative px-4 pb-2.5 pt-3.5 [@media(min-height:700px)]:pb-3 [@media(min-height:700px)]:pt-5 lg:[@media(min-height:820px)]:pb-4 lg:[@media(min-height:820px)]:pt-7">
                    {{-- The logo is written into the page, so the sidebar never shows a gap while a new page loads it. --}}
                    @php
                        $sidebarLogo = 'data:image/webp;base64,'.base64_encode(file_get_contents(public_path('images/wear-me-maanyag-logo-200.webp')));
                    @endphp
                    <div class="sidebar-brand flex items-center gap-3 border-b border-rose-200 px-1.5 pb-3.5 [@media(min-height:700px)]:pb-4 lg:[@media(min-height:820px)]:pb-5">
                        {{-- The logo reloads the page, so a stuck screen can be refreshed without the browser's button. --}}
                        <a class="logo-refresh shrink-0 rounded-full focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-rose-500" href="{{ request()->fullUrl() }}" title="Reload this page" data-logo-refresh>
                        <img class="h-16 w-16 shrink-0 rounded-full shadow-md shadow-rose-200 ring-2 ring-surface dark:shadow-none dark:ring-rose-300 [@media(min-height:700px)]:h-[4.5rem] [@media(min-height:700px)]:w-[4.5rem] lg:[@media(min-height:820px)]:h-20 lg:[@media(min-height:820px)]:w-20" src="{{ $sidebarLogo }}" decoding="sync" alt="Wear Me Maanyag logo, reload this page" width="80" height="80">
                        </a>
                        <div class="rail-label min-w-0">
                            <p class="font-display text-xl font-extrabold leading-[1.1] tracking-tight text-rose-700 xl:[@media(min-height:820px)]:text-[1.375rem]">Wear Me<br>Maanyag</p>
                            <p class="mt-1 whitespace-nowrap text-[11px] font-bold uppercase tracking-[0.18em] text-slate-500">Thrift Store</p>
                        </div>
                        <button class="sidebar-toggle hidden shrink-0 items-center justify-center rounded-lg text-rose-400 transition hover:bg-rose-50 hover:text-rose-600 focus-visible:ring-2 focus-visible:ring-rose-400 lg:flex" type="button" aria-controls="app-sidebar" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar" data-sidebar-toggle>
                            {!! $icon('sidebar', 'h-5 w-5') !!}
                        </button>
                        {{-- Phones and tablets: the same button closes the slid-in menu. --}}
                        <button class="-mr-1 ml-auto flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-rose-400 transition hover:bg-rose-50 hover:text-rose-600 focus-visible:ring-2 focus-visible:ring-rose-400 lg:hidden" type="button" data-sidebar-close aria-label="Close menu" title="Close menu">
                            {!! $icon('sidebar', 'h-6 w-6') !!}
                        </button>
                    </div>
                </div>

                <div class="sidebar-profile mx-4 mt-3 border-b border-rose-200 px-2 pb-3 [@media(min-height:770px)]:mt-4 lg:[@media(min-height:820px)]:mt-5">
                    <a class="flex items-center gap-3 rounded-xl" href="{{ route('profile.show') }}" data-tip="My profile">
                        <x-user-avatar class="h-11 w-11 bg-rose-600 text-lg font-bold text-white ring-2 ring-rose-100" :user="auth()->user()" />
                        <div class="rail-label min-w-0">
                            <p class="truncate text-base font-bold leading-tight text-slate-900">{{ auth()->user()->name }}</p>
                            <p class="mt-0.5 text-xs font-semibold capitalize text-rose-700">{{ str_replace('_', ' ', auth()->user()->role) }}</p>
                        </div>
                    </a>
                </div>

                <nav class="sidebar-nav space-y-1.5 px-4 py-4 [@media(max-height:699px)]:space-y-1 [@media(max-height:769px)]:pb-2 [@media(max-height:769px)]:pt-3 lg:[@media(min-height:820px)]:space-y-2 lg:[@media(min-height:820px)]:py-5" aria-label="Main navigation">
                    @foreach ($navigation as $item)
                        @if ($item['icon'] === 'assistant')
                            @continue
                        @endif

                        @if (!$item['owner'] || $isOwner)
                            @php
                                $isActive = $item['pattern'] && request()->routeIs($item['pattern']);
                                if ($item['pattern'] === 'products.*' && request()->routeIs('categories.*')) {
                                    $isActive = true;
                                }
                            @endphp

                            <a class="group relative isolate flex items-center gap-3.5 rounded-xl px-4 py-3 [@media(max-height:699px)]:py-2.5 text-sm font-semibold transition {{ $isActive ? 'text-rose-700' : 'text-slate-600 hover:bg-rose-50 hover:text-rose-700' }}" href="{{ route($item['route']) }}" data-tip="{{ $item['label'] }}" @if ($isActive) aria-current="page" @endif>
                                @if ($isActive)
                                    <span class="absolute inset-0 -z-10 rounded-xl bg-rose-100" data-nav-pill aria-hidden="true"></span>
                                @endif
                                <span class="relative {{ $isActive ? 'text-rose-600' : 'text-slate-400 group-hover:text-rose-600' }}">
                                    {!! $icon($item['icon']) !!}
                                    @if ($badge = $navBadges[$item['route']] ?? null)
                                        <span class="absolute -right-2 -top-1.5 h-4 min-w-4 rounded-full px-1 text-center text-[10px] font-bold leading-4 shadow-sm ring-2 ring-surface {{ $badge['tone'] }}" title="{{ $badge['label'] }}" data-nav-badge>{{ $badge['count'] > 9 ? '9+' : $badge['count'] }}<span class="sr-only"> {{ $badge['label'] }}</span></span>
                                    @endif
                                </span>
                                <span class="rail-label">{{ $item['label'] }}</span>
                            </a>
                        @endif
                    @endforeach

                </nav>

                <div class="my-auto px-4 pb-4 pt-3" data-maanyag-slot="center" @if ($isOwner) data-tip="Ask Maanyag" @endif>
                    @if ($isOwner)
                        <div class="maanyag-card relative overflow-hidden rounded-2xl bg-gradient-to-br from-rose-700 via-rose-600 to-rose-400 p-2 text-white shadow-pop dark:from-berry-900 dark:via-berry-800 dark:to-berry-700 {{ $onAssistant ? 'maanyag-card--active' : '' }}" data-maanyag-sidebar>
                            <span class="maanyag-card__blob pointer-events-none absolute -right-6 -top-10 h-24 w-24 rounded-full bg-white/10" aria-hidden="true"></span>
                            <span class="maanyag-card__blob maanyag-card__blob--low pointer-events-none absolute -bottom-8 -left-6 h-20 w-20 rounded-full bg-white/[0.07]" aria-hidden="true"></span>
                            <span class="maanyag-card__glow" aria-hidden="true"></span>
                            <a class="group relative flex items-center gap-3 rounded-xl p-1.5 transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white" href="{{ route('assistant.index') }}" title="Ask Maanyag about sales, inventory, unpaid balances and stock changes." @if ($onAssistant) aria-current="page" @endif>
                                <span class="maanyag-card__avatar relative block h-10 w-10 shrink-0 [@media(min-height:700px)]:h-12 [@media(min-height:700px)]:w-12">
                                    <x-maanyag-avatar class="h-full w-full group-hover:hidden group-focus-visible:hidden" size="48" framed />
                                    <x-maanyag-avatar class="hidden h-full w-full group-hover:block group-focus-visible:block" mood="waving" size="48" framed />
                                    <span class="maanyag-card__dot absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full bg-emerald-300 ring-2 ring-rose-600" aria-hidden="true"></span>
                                </span>
                                <span class="maanyag-card__title rail-label min-w-0 flex-1">
                                    <span class="block font-display text-base font-extrabold leading-tight">Maanyag</span>
                                    <span class="block text-xs font-medium text-rose-100 dark:text-rose-950">{{ $onAssistant ? 'Chatting now' : 'Assistant · online' }}@if ($onAssistant)<span class="maanyag-chatting" aria-hidden="true"><i></i><i></i><i></i></span>@endif</span>
                                </span>
                                <svg class="maanyag-chevron rail-label h-4 w-4 shrink-0 text-rose-100 dark:text-rose-950 transition group-hover:translate-x-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6" /></svg>
                            </a>
                            @if ($maanyagNudge)
                                <p class="maanyag-bubble rail-fold relative mx-1.5 mt-1 rounded-2xl rounded-tl-sm bg-white/15 px-3 py-2 text-xs leading-snug text-white ring-1 ring-inset ring-white/25 {{ $assistantHint ? '[@media(max-height:799px)]:hidden' : '[@media(max-height:699px)]:hidden' }}" data-maanyag-nudge data-maanyag-line="{{ $maanyagGreeting }}! {{ $maanyagNudge }}">
                                    <span class="font-bold">{{ $maanyagGreeting }}!</span> {{ $maanyagNudge }}
                                </p>
                            @endif
                            @if ($assistantHint)
                                <a class="maanyag-chip rail-fold group relative mt-1.5 flex items-center gap-2 overflow-hidden rounded-xl bg-surface px-3 py-2 text-xs font-semibold text-rose-700 shadow-sm transition hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white" href="{{ route('assistant.index', ['draft' => $assistantHint['question'], 'ask' => 1]) }}" data-maanyag-hint>
                                    <span class="maanyag-chip__icon shrink-0 text-rose-500">{!! $icon($assistantHint['icon'], 'h-4 w-4') !!}</span>
                                    <span class="min-w-0 flex-1 truncate"><span class="sr-only">Ask Maanyag: </span>{{ $assistantHint['label'] }}</span>
                                    <span class="shrink-0 text-rose-500 transition group-hover:translate-x-0.5" aria-hidden="true">&rarr;</span>
                                </a>
                            @endif
                        </div>
                    @else
                        <div class="rail-fold rounded-2xl border border-dashed border-rose-200 bg-rose-50/60 p-4 text-center">
                            <x-maanyag-avatar class="mx-auto" mood="sleeping" size="44" />
                            <p class="mt-2 font-display text-base font-extrabold leading-none text-slate-700">Maanyag</p>
                            <p class="mt-1 text-xs text-slate-500">Available to the Store Owner</p>
                        </div>
                    @endif
                </div>

                <div class="sidebar-footer flex items-center gap-2 px-4 pb-4 pt-1.5">
                    <form class="min-w-0 flex-1" method="POST" action="{{ route('logout') }}" data-confirm="You'll need your email and password to sign in again." data-confirm-unsaved="What you entered on this page has not been saved and will be lost. You'll need your email and password to sign in again." data-confirm-title="Log out of Wear Me Maanyag?" data-confirm-label="Logout">
                        @csrf
                        <button class="group flex h-11 w-full items-center justify-center gap-2 rounded-full border border-rose-200 bg-rose-50 [--r:1.375rem] px-[calc(var(--r)*0.8)] text-sm font-bold text-rose-700 shadow-card transition hover:border-rose-300 hover:bg-rose-100 hover:text-rose-800 focus-visible:ring-2 focus-visible:ring-rose-400" type="submit" data-tip="Logout">
                            <span>{!! $icon('logout', 'h-[18px] w-[18px]') !!}</span>
                            <span class="rail-label">Logout</span>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <main class="min-w-0 flex-1" id="main-content" tabindex="-1" @unless (request()->routeIs('dashboard', 'assistant.*')) data-fit @endunless @hasSection('soft_nav') data-soft-nav="@yield('soft_nav')" @endif>
            <div class="mx-auto max-w-7xl px-4 py-5 sm:px-8 lg:px-6 lg:py-8 xl:px-10" data-soft-region>
                <header class="flex flex-col gap-5 pb-2 sm:flex-row sm:items-end sm:justify-between" id="page-header" data-soft-keep>
                    <div>
                        {{-- On phones and tablets the bar above already shows the name, so it is kept for screen readers only. --}}
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 max-lg:sr-only sm:text-3xl">@yield('page_title')</h1>
                        @hasSection('page_description')
                            <p class="mt-1.5 max-w-2xl text-sm text-slate-500">@yield('page_description')</p>
                        @endif
                    </div>

                    @hasSection('header_actions')
                        <div class="flex flex-wrap gap-3 sm:shrink-0 sm:justify-end">
                            @yield('header_actions')
                        </div>
                    @endif
                </header>

                @if (session('status'))
                    <div class="pointer-events-none fixed inset-x-0 bottom-4 z-[60] flex justify-center px-4 lg:bottom-6 lg:justify-end lg:px-8" data-toast-region>
                        <div class="toast-in pointer-events-auto relative flex w-full max-w-md items-start gap-3 overflow-hidden rounded-2xl border border-emerald-100 bg-surface p-4 shadow-pop" role="status" data-toast>
                            <span class="relative block h-10 w-10 shrink-0" aria-hidden="true">
                                <x-maanyag-avatar class="h-full w-full" mood="happy" size="40" />
                                <span class="absolute -bottom-1 -right-1 flex h-4 w-4 items-center justify-center rounded-full bg-emerald-500 text-white ring-2 ring-surface">{!! $icon('check', 'h-2.5 w-2.5') !!}</span>
                            </span>
                            <p class="min-w-0 flex-1 pt-1.5 text-sm font-semibold text-slate-800">{{ session('status') }}</p>
                            <button class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" type="button" data-toast-close aria-label="Dismiss message">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                            </button>
                            <span class="absolute inset-x-0 bottom-0 h-1 bg-emerald-400/80" aria-hidden="true" data-toast-progress></span>
                        </div>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mt-6 flex items-start gap-3 rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3.5 text-sm font-semibold text-rose-800 shadow-card" role="alert" aria-live="assertive">
                        <x-maanyag-avatar mood="concerned" size="40" aria-hidden="true" />
                        <div class="min-w-0">
                            <p class="font-display font-bold text-rose-900">{{ $errors->count() === 1 ? 'One thing needs fixing' : $errors->count().' things need fixing' }}</p>
                            <ul class="mt-1 list-disc space-y-1 pl-5 font-medium">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                <div class="page-enter mt-6">
                    @hasSection('soft_nav')
                        {{-- Remembers the listeners the page's own scripts add, so an in-place change can remove them (see ui.js). --}}
                        <script data-soft-once>
                            (() => {
                                const add = EventTarget.prototype.addEventListener;
                                let controller = null;

                                window.pageListeners = {
                                    begin() {
                                        controller?.abort();
                                        controller = new AbortController();
                                        const { signal } = controller;
                                        EventTarget.prototype.addEventListener = function (type, listener, options) {
                                            const settings = typeof options === 'object' && options !== null ? options : { capture: Boolean(options) };

                                            return add.call(this ?? window, type, listener, settings.signal ? settings : { ...settings, signal });
                                        };
                                    },
                                    end() {
                                        EventTarget.prototype.addEventListener = add;
                                    },
                                };
                                window.pageListeners.begin();
                            })();
                        </script>
                    @endif
                    @yield('content')
                    @hasSection('soft_nav')
                        <script data-soft-once>window.pageListeners.end();</script>
                    @endif
                </div>
            </div>
        </main>
    </div>

    <x-page-skeletons />

    <script>
        (function () {
            const sidebar = document.getElementById('app-sidebar');
            const overlay = document.querySelector('[data-sidebar-overlay]');
            const opener = document.querySelector('[data-sidebar-open]');
            if (!sidebar || !overlay || !opener) { return; }
            const closer = sidebar.querySelector('[data-sidebar-close]');
            // Off screen on phones and tablets, the closed menu stays out of reach of the Tab key.
            function syncReach() {
                sidebar.inert = window.innerWidth < 1024 && opener.getAttribute('aria-expanded') !== 'true';
            }
            function setOpen(open) {
                const wasOpen = opener.getAttribute('aria-expanded') === 'true';
                sidebar.classList.toggle('-translate-x-full', !open);
                overlay.classList.toggle('opacity-0', !open);
                overlay.classList.toggle('pointer-events-none', !open);
                opener.setAttribute('aria-expanded', String(open));
                document.body.classList.toggle('overflow-hidden', open);
                syncReach();
                if (open) { closer.focus({ preventScroll: true }); } else if (wasOpen) { opener.focus({ preventScroll: true }); }
            }
            opener.addEventListener('click', function () { setOpen(true); });
            overlay.addEventListener('click', function () { setOpen(false); });
            closer.addEventListener('click', function () { setOpen(false); });
            document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && opener.getAttribute('aria-expanded') === 'true') { setOpen(false); } });
            window.addEventListener('resize', function () { if (window.innerWidth >= 1024) { setOpen(false); } syncReach(); });
            syncReach();
        })();

        /*
         * Laptops and up: fold the sidebar into an icon rail, remembered on this device. Folding first animates
         * sizes and words (data-sidebar="collapsing"), then settles into the rail's own arrangement ("collapsed").
         * Opening switches back to the full arrangement at rail size ("expanding"), then lets everything grow.
         */
        (function () {
            const root = document.documentElement;
            const sidebar = document.getElementById('app-sidebar');
            const toggle = document.querySelector('[data-sidebar-toggle]');
            if (!sidebar || !toggle) { return; }
            const duration = 420;
            let timer = 0;
            function sync(expanded) {
                const label = expanded ? 'Collapse sidebar' : 'Expand sidebar';
                toggle.setAttribute('aria-expanded', String(expanded));
                toggle.setAttribute('aria-label', label);
                toggle.title = label;
            }
            function settle(state) {
                sidebar.classList.remove('is-moving', 'is-opening');
                if (state) { root.dataset.sidebar = state; } else { delete root.dataset.sidebar; }
            }
            sync(root.dataset.sidebar !== 'collapsed');
            toggle.addEventListener('click', function () {
                const fold = !['collapsing', 'collapsed'].includes(root.dataset.sidebar);
                window.clearTimeout(timer);
                try { localStorage.setItem('wm.sidebar', fold ? 'collapsed' : 'expanded'); } catch (error) {}
                sync(!fold);
                if (window.prefersReducedMotion()) { settle(fold ? 'collapsed' : null); return; }
                sidebar.classList.add('is-moving');
                sidebar.classList.toggle('is-opening', !fold);
                if (fold) {
                    root.dataset.sidebar = 'collapsing';
                    timer = window.setTimeout(function () { settle('collapsed'); }, duration);
                } else {
                    root.dataset.sidebar = 'expanding';
                    requestAnimationFrame(function () { requestAnimationFrame(function () { delete root.dataset.sidebar; }); });
                    timer = window.setTimeout(function () { settle(null); }, duration + 120);
                }
            });
        })();
    </script>

    {{-- Fixed bars and panels a page adds outside its animated content (a moving parent would carry them along). --}}
    @stack('overlays')
    <x-idle-logout />
    <template id="maanyag-confirm-avatar"><x-maanyag-avatar mood="concerned" size="72" framed aria-hidden="true" /></template>
    @stack('scripts')
    <x-password-toggle />
</body>
</html>
