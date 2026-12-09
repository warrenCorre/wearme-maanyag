@php
    $isOwner = auth()->user()->role === 'store_owner';
    $icons = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'products' => '<path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23Z"/>',
        'sales' => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
        'unpaid' => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'reports' => '<path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
        'assistant' => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3Z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8L19 15Z"/>',
        'cashiers' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'receipt' => '<path d="M4 2v20l3-2 2 2 3-2 3 2 2-2 3 2V2l-3 2-2-2-3 2-3-2-2 2-3-2Z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
    ];
    $navigation = [
        ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'dashboard', 'pattern' => 'dashboard', 'owner' => true],
        ['label' => 'Products Management', 'icon' => 'products', 'route' => 'products.index', 'pattern' => 'products.*', 'owner' => true],
        ['label' => 'Sales Transaction', 'icon' => 'sales', 'route' => 'sales', 'pattern' => 'sales', 'owner' => false],
        ['label' => 'Unpaid Transactions', 'icon' => 'unpaid', 'route' => 'unpaid.index', 'pattern' => 'unpaid.*', 'owner' => true],
        ['label' => 'Reports', 'icon' => 'reports', 'route' => 'reports.index', 'pattern' => 'reports.*', 'owner' => true],
        ['label' => 'Maanyag Assistant', 'icon' => 'assistant', 'route' => 'assistant.index', 'pattern' => 'assistant.*', 'owner' => true],
        ['label' => 'Cashier Management', 'icon' => 'cashiers', 'route' => 'cashiers.index', 'pattern' => 'cashiers.*', 'owner' => true],
    ];
    $icon = fn (string $name, string $class = 'h-5 w-5'): string => '<svg class="'.$class.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$icons[$name].'</svg>';
@endphp

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Wear Me Maanyag')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/webp" href="{{ asset('images/wear-me-maanyag-logo.webp') }}">
    @vite('resources/css/app.css')
    @vite('resources/js/app.js')
    @if ($errors->any())
        <script>window.maanyagFormErrors = {!! Js::from($errors->messages()) !!};</script>
    @endif
</head>

<body class="min-h-screen text-slate-900">
    <div class="min-h-screen lg:flex">
        <header class="sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-rose-100 bg-white/90 px-4 py-3 backdrop-blur lg:hidden">
            <div class="flex items-center gap-3">
                <img class="h-10 w-10 shrink-0 rounded-full" src="{{ asset('images/wear-me-maanyag-logo.webp') }}" alt="Wear Me Maanyag logo" width="40" height="40">
                <p class="text-base font-bold leading-tight">Wear Me Maanyag</p>
            </div>
            <button class="rounded-xl border border-rose-200 px-3 py-2 text-sm font-bold" type="button" data-sidebar-open aria-controls="app-sidebar" aria-expanded="false" aria-label="Open navigation menu">Menu</button>
        </header>
        <div class="fixed inset-0 z-40 hidden bg-slate-950/60 lg:hidden" data-sidebar-overlay></div>

        <aside id="app-sidebar" class="fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] -translate-x-full overflow-y-auto border-r border-rose-100 bg-white shadow-lift transition-transform duration-200 lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:max-w-none lg:shrink-0 lg:translate-x-0 lg:shadow-none xl:w-72 lg:w-64">
            <div class="flex min-h-full flex-col">
                <button class="m-3 ml-auto rounded-lg border border-rose-200 px-3 py-1 text-xs font-semibold lg:hidden" type="button" data-sidebar-close aria-label="Close navigation menu">Close</button>

                <div class="px-6 pb-4 pt-5 [@media(min-height:820px)]:pb-6 [@media(min-height:820px)]:pt-8">
                    <div class="flex items-center gap-3.5">
                        <img class="h-14 w-14 shrink-0 rounded-full [@media(min-height:820px)]:h-16 [@media(min-height:820px)]:w-16" src="{{ asset('images/wear-me-maanyag-logo.webp') }}" alt="Wear Me Maanyag logo" width="64" height="64">
                        <div>
                            <p class="font-display text-base font-extrabold leading-tight text-rose-700">Wear Me<br>Maanyag</p>
                            <p class="mt-0.5 text-xs font-medium text-slate-500">Thrift Store</p>
                        </div>
                    </div>
                </div>

                <div class="mx-4 rounded-2xl bg-rose-50/70 px-4 py-3">
                    <a class="flex items-center gap-3 rounded-xl transition hover:opacity-80" href="{{ route('profile.show') }}" title="My Profile">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-rose-600 text-base font-bold text-white">
                            {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                        </div>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-slate-900">{{ auth()->user()->name }}</p>
                            <p class="text-xs font-medium capitalize text-slate-500">{{ str_replace('_', ' ', auth()->user()->role) }}</p>
                        </div>
                    </a>
                </div>

                <nav class="space-y-1 px-4 py-4 [@media(min-height:820px)]:space-y-1.5 [@media(min-height:820px)]:py-6" aria-label="Main navigation">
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

                            <a class="group flex items-center gap-3.5 rounded-xl px-4 py-2.5 [@media(max-height:739px)]:py-2 text-sm font-semibold transition [@media(min-height:820px)]:py-3 {{ $isActive ? 'bg-rose-100 text-rose-700' : 'text-slate-600 hover:bg-rose-50 hover:text-rose-700' }}" href="{{ route($item['route']) }}" @if ($isActive) aria-current="page" @endif>
                                <span class="{{ $isActive ? 'text-rose-600' : 'text-slate-400 group-hover:text-rose-600' }}">{!! $icon($item['icon']) !!}</span>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endif
                    @endforeach

                    @if (!$isOwner)
                        <div class="flex cursor-not-allowed items-center gap-3.5 rounded-xl px-4 py-2.5 [@media(max-height:739px)]:py-2 text-sm font-semibold text-slate-400 [@media(min-height:820px)]:py-3" title="This module is currently available for Store Owners first">
                            <span>{!! $icon('unpaid') !!}</span>
                            <span>Unpaid Transactions</span>
                        </div>
                        @php($receiptActive = request()->routeIs('receipts.*'))
                        <a class="group flex items-center gap-3.5 rounded-xl px-4 py-2.5 [@media(max-height:739px)]:py-2 text-sm font-semibold transition [@media(min-height:820px)]:py-3 {{ $receiptActive ? 'bg-rose-100 text-rose-700' : 'text-slate-600 hover:bg-rose-50 hover:text-rose-700' }}" href="{{ route('receipts.index') }}" @if ($receiptActive) aria-current="page" @endif>
                            <span class="{{ $receiptActive ? 'text-rose-600' : 'text-slate-400 group-hover:text-rose-600' }}">{!! $icon('receipt') !!}</span>
                            <span>Receipt Generation</span>
                        </a>
                    @endif
                </nav>

                <div class="px-4 pb-2 pt-1 [@media(min-height:820px)]:pt-3">
                    @if ($isOwner)
                        @php($onAssistant = request()->routeIs('assistant.*'))
                        <a class="group relative block overflow-hidden rounded-2xl bg-gradient-to-br from-rose-700 via-rose-600 to-rose-400 p-4 [@media(max-height:739px)]:p-3 text-center text-white shadow-pop transition hover:shadow-lift {{ $onAssistant ? 'ring-2 ring-rose-300 ring-offset-2' : '' }}" href="{{ route('assistant.index') }}" title="Ask supported questions about sales, inventory, aggregate unpaid balances, and read-only stock-adjustment totals." @if ($onAssistant) aria-current="page" @endif>
                            <span class="pointer-events-none absolute -right-8 -top-8 h-28 w-28 rounded-full bg-white/10" aria-hidden="true"></span>
                            <span class="pointer-events-none absolute -bottom-10 -left-6 h-24 w-24 rounded-full bg-white/10" aria-hidden="true"></span>
                            <span class="relative mx-auto flex h-12 w-12 [@media(max-height:739px)]:h-10 [@media(max-height:739px)]:w-10 items-center justify-center rounded-full bg-white/20 ring-2 ring-white/40 transition group-hover:scale-105">
                                {!! $icon('assistant', 'h-6 w-6') !!}
                                <span class="absolute -bottom-0.5 -right-0.5 h-3.5 w-3.5 rounded-full bg-emerald-300 ring-2 ring-rose-500" title="Online" aria-hidden="true"></span>
                            </span>
                            <span class="relative mt-2.5 [@media(max-height:739px)]:mt-1.5 block font-display text-xl font-extrabold leading-none">Maanyag</span>
                            <span class="relative mt-1.5 hidden text-xs font-medium text-rose-100 [@media(min-height:740px)]:block">Maanyag Assistant · online</span>
                            <span class="relative mt-2.5 hidden text-xs leading-relaxed text-rose-50 [@media(min-height:740px)]:block">Ask about sales, stock and unpaid balances. Read-only, always.</span>
                            <span class="relative mt-3 [@media(max-height:739px)]:mt-2 block rounded-full bg-white px-3.5 py-2 [@media(max-height:739px)]:py-1.5 text-xs font-semibold text-rose-700 transition group-hover:bg-rose-50">Chat with Maanyag</span>
                        </a>
                    @else
                        <div class="rounded-2xl border border-dashed border-rose-200 bg-rose-50/60 p-4 text-center">
                            <span class="mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-rose-100 text-rose-500">{!! $icon('assistant') !!}</span>
                            <p class="mt-2 font-display text-base font-extrabold leading-none text-slate-700">Maanyag</p>
                            <p class="mt-1 text-xs text-slate-500">Available to the Store Owner</p>
                        </div>
                    @endif
                </div>

                <div class="mt-auto px-4 pb-4 pt-2">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="group flex h-11 w-full items-center justify-center gap-2 rounded-full border border-rose-200 bg-rose-50 [--r:1.375rem] px-[calc(var(--r)*0.8)] text-sm font-bold text-rose-700 shadow-card transition hover:border-rose-300 hover:bg-rose-100 hover:text-rose-800 focus-visible:ring-2 focus-visible:ring-rose-400" type="submit">
                            <span>{!! $icon('logout', 'h-[18px] w-[18px]') !!}</span>
                            <span>Logout</span>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-7xl px-4 py-5 sm:px-8 lg:px-6 lg:py-8 xl:px-10">
                <header class="flex flex-col gap-5 pb-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">@yield('page_title')</h1>
                        @hasSection('page_description')
                            <p class="mt-1.5 max-w-2xl text-sm text-slate-500">@yield('page_description')</p>
                        @endif
                    </div>

                    <div class="flex flex-col gap-3 sm:items-end">
                        @yield('header_actions')
                    </div>
                </header>

                @if ($isOwner && ! request()->routeIs('assistant.*'))
                    <form class="mt-5" method="GET" action="{{ route('assistant.index') }}" role="search" aria-label="Ask Maanyag">
                        <label class="sr-only" for="ask-maanyag">Ask Maanyag</label>
                        <div class="rounded-full bg-gradient-to-r from-rose-600 via-rose-400 to-rose-300 p-[1.5px] shadow-card transition focus-within:shadow-pop focus-within:ring-4 focus-within:ring-rose-100">
                            <div class="flex items-center gap-3 rounded-full bg-white py-1.5 pl-1.5 pr-1.5">
                                <span class="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-rose-600 to-rose-400 text-white" aria-hidden="true">
                                    {!! $icon('assistant') !!}
                                    <span class="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full bg-emerald-400 ring-2 ring-white"></span>
                                </span>
                                <input class="min-w-0 flex-1 bg-transparent py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus-visible:outline-none" id="ask-maanyag" name="draft" type="text" maxlength="500" placeholder="Hi! I'm Maanyag. Ask Maanyag..." autocomplete="off">
                                <button class="rounded-full bg-rose-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-700" type="submit">Ask</button>
                            </div>
                        </div>
                    </form>
                @endif

                @if (session('status'))
                    <div class="mt-6 rounded-xl border border-emerald-700 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status">{{ session('status') }}</div>
                @endif

                @if ($errors->any())
                    <div class="mt-6 rounded-xl border border-rose-700 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800" role="alert" aria-live="assertive">
                        <ul class="list-disc space-y-1 pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="page-enter mt-6">
                    @yield('content')
                </div>
            </div>
        </main>
    </div>

    <script>
        (function () {
            const sidebar = document.getElementById('app-sidebar');
            const overlay = document.querySelector('[data-sidebar-overlay]');
            const opener = document.querySelector('[data-sidebar-open]');
            if (!sidebar || !overlay || !opener) { return; }
            function setOpen(open) {
                sidebar.classList.toggle('-translate-x-full', !open);
                overlay.classList.toggle('hidden', !open);
                opener.setAttribute('aria-expanded', String(open));
                document.body.classList.toggle('overflow-hidden', open);
            }
            opener.addEventListener('click', function () { setOpen(true); });
            overlay.addEventListener('click', function () { setOpen(false); });
            sidebar.querySelector('[data-sidebar-close]').addEventListener('click', function () { setOpen(false); });
            document.addEventListener('keydown', function (event) { if (event.key === 'Escape') { setOpen(false); } });
            window.addEventListener('resize', function () { if (window.innerWidth >= 1024) { setOpen(false); } });
        })();
    </script>

    @stack('scripts')
</body>
</html>
