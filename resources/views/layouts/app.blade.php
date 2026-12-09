@php
    $isOwner = auth()->user()->role === 'store_owner';
    $navigation = [
        ['label' => 'Dashboard', 'icon' => '⌂', 'route' => 'dashboard', 'pattern' => 'dashboard', 'owner' => true],
        ['label' => 'Products Management', 'icon' => '▣', 'route' => 'products.index', 'pattern' => 'products.*', 'owner' => true],
        ['label' => 'Sales Transaction', 'icon' => '▤', 'route' => 'sales', 'pattern' => 'sales', 'owner' => false],
        ['label' => 'Unpaid Transactions', 'icon' => '₱', 'route' => 'unpaid.index', 'pattern' => 'unpaid.*', 'owner' => true],
        ['label' => 'Reports', 'icon' => '▥', 'route' => 'reports.index', 'pattern' => 'reports.*', 'owner' => true],
        ['label' => 'Maanyag Assistant', 'icon' => '◌', 'route' => 'assistant.index', 'pattern' => 'assistant.*', 'owner' => true],
        ['label' => 'Cashier Management', 'icon' => '♙', 'route' => 'cashiers.index', 'pattern' => 'cashiers.*', 'owner' => true],
    ];
@endphp

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Wear Me Maanyag')</title>
    @vite('resources/css/app.css')
    @vite('resources/js/app.js')
</head>

<body class="min-h-screen bg-[#f8f8f6] text-slate-900">
    <div class="min-h-screen lg:flex">
        <header class="sticky top-0 z-30 flex items-center justify-between gap-3 border-b-2 border-slate-900 bg-white px-4 py-3 lg:hidden">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-full border-2 border-pink-400 bg-amber-50 text-center text-[10px] font-black leading-tight text-pink-500">WM<br>MM</div>
                <p class="text-base font-black leading-tight">Wear Me Maanyag</p>
            </div>
            <button class="rounded-xl border-2 border-slate-900 px-3 py-2 text-sm font-black" type="button" data-sidebar-open aria-controls="app-sidebar" aria-expanded="false" aria-label="Open navigation menu">Menu</button>
        </header>
        <div class="fixed inset-0 z-40 hidden bg-slate-950/60 lg:hidden" data-sidebar-overlay></div>

        <aside id="app-sidebar" class="fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] -translate-x-full overflow-y-auto border-r-2 border-slate-900 bg-white transition-transform duration-200 lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:max-w-none lg:shrink-0 lg:translate-x-0 xl:w-72 lg:w-64">
            <div class="flex min-h-full flex-col">
                <button class="m-3 ml-auto rounded-lg border-2 border-slate-900 px-3 py-1 text-xs font-black lg:hidden" type="button" data-sidebar-close aria-label="Close navigation menu">Close</button>
                <div class="border-b-2 border-slate-900 px-5 py-6">
                    <div class="flex items-center gap-3">
                        <div class="flex h-14 w-14 items-center justify-center rounded-full border-2 border-pink-400 bg-amber-50 text-center text-xs font-black leading-tight text-pink-500">
                            WM<br>MM
                        </div>
                        <div>
                            <p class="text-lg font-black leading-none tracking-tight">Wear Me</p>
                            <p class="text-lg font-black leading-none tracking-tight">Maanyag</p>
                            <p class="mt-1 text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">Thrift Store</p>
                        </div>
                    </div>
                </div>

                <div class="border-b border-slate-200 px-5 py-5">
                    <a class="flex items-center gap-3 rounded-xl transition hover:bg-slate-50" href="{{ route('profile.show') }}" title="My Profile">
                        <div class="flex h-11 w-11 items-center justify-center rounded-full bg-slate-900 text-lg font-bold text-white">
                            {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                        </div>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-slate-900">{{ auth()->user()->name }}</p>
                            <p class="text-xs font-medium capitalize text-slate-500">{{ str_replace('_', ' ', auth()->user()->role) }}</p>
                        </div>
                    </a>
                </div>

                <nav class="flex-1 space-y-1 px-3 py-5" aria-label="Main navigation">
                    @foreach ($navigation as $item)
                        @if (!$item['owner'] || $isOwner)
                            @php
                                $isActive = $item['pattern'] && request()->routeIs($item['pattern']);
                                if ($item['pattern'] === 'products.*' && request()->routeIs('categories.*')) {
                                    $isActive = true;
                                }
                            @endphp

                            @if ($item['route'])
                                <a class="group flex items-center gap-3 rounded-xl border-l-4 px-4 py-3 text-sm font-bold transition {{ $isActive ? 'border-rose-500 bg-rose-50 text-rose-600' : 'border-transparent text-slate-700 hover:border-slate-300 hover:bg-slate-50' }}" href="{{ route($item['route']) }}" @if ($isActive) aria-current="page" @endif>
                                    <span class="flex h-7 w-7 items-center justify-center rounded-lg text-lg {{ $isActive ? 'bg-rose-100' : 'bg-slate-100 group-hover:bg-white' }}">{{ $item['icon'] }}</span>
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            @else
                                <div class="flex cursor-not-allowed items-center gap-3 rounded-xl border-l-4 border-transparent px-4 py-3 text-sm font-bold text-slate-400" title="This module is coming soon">
                                    <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-slate-100 text-lg">{{ $item['icon'] }}</span>
                                    <span>{{ $item['label'] }}</span>
                                </div>
                            @endif
                        @endif
                    @endforeach

                    @if (!$isOwner)
                        <div class="flex cursor-not-allowed items-center gap-3 rounded-xl border-l-4 border-transparent px-4 py-3 text-sm font-bold text-slate-400" title="This module is currently available for Store Owners first">
                            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-slate-100 text-lg">₱</span>
                            <span>Unpaid Transactions</span>
                        </div>
                        @php($receiptActive = request()->routeIs('receipts.*'))
                        <a class="group flex items-center gap-3 rounded-xl border-l-4 px-4 py-3 text-sm font-bold transition {{ $receiptActive ? 'border-rose-500 bg-rose-50 text-rose-600' : 'border-transparent text-slate-700 hover:border-slate-300 hover:bg-slate-50' }}" href="{{ route('receipts.index') }}" @if ($receiptActive) aria-current="page" @endif>
                            <span class="flex h-7 w-7 items-center justify-center rounded-lg text-lg {{ $receiptActive ? 'bg-rose-100' : 'bg-slate-100 group-hover:bg-white' }}">R</span>
                            <span>Receipt Generation</span>
                        </a>
                    @endif
                </nav>

                <div class="border-t border-slate-200 px-4 py-4">
                    @if ($isOwner)
                        <a class="block rounded-2xl border-2 border-slate-900 bg-amber-50 p-4 transition hover:bg-amber-100" href="{{ route('assistant.index') }}">
                            <div class="flex items-center gap-2 text-slate-900">
                                <span class="text-2xl">◌</span>
                                <span class="text-sm font-black">Maanyag Assistant</span>
                            </div>
                            <p class="mt-2 text-xs font-medium leading-relaxed text-slate-600">Ask supported questions about sales, inventory, aggregate unpaid balances, and read-only stock-adjustment totals.</p>
                        </a>
                    @else
                        <div class="rounded-2xl border-2 border-slate-900 bg-amber-50 p-4">
                            <div class="flex items-center gap-2 text-slate-900">
                                <span class="text-2xl">◌</span>
                                <span class="text-sm font-black">Maanyag Assistant</span>
                            </div>
                            <p class="mt-2 text-xs font-medium leading-relaxed text-slate-600">Store Owner AI assistance is available to Store Owners.</p>
                        </div>
                    @endif

                    <form class="mt-4" method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="w-full rounded-xl border-2 border-slate-900 px-4 py-2.5 text-sm font-bold text-slate-800 transition hover:bg-slate-900 hover:text-white" type="submit">Logout</button>
                    </form>
                </div>
            </div>
        </aside>

        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-7xl px-4 py-5 sm:px-8 lg:px-6 lg:py-8 xl:px-10">
                <header class="flex flex-col gap-5 border-b-2 border-slate-900 pb-6 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-xs font-black uppercase tracking-[0.2em] text-rose-500">Wear Me Maanyag</p>
                        <h1 class="mt-2 text-3xl font-black tracking-tight sm:text-4xl">@yield('page_title')</h1>
                        @hasSection('page_description')
                            <p class="mt-2 max-w-2xl text-sm font-medium text-slate-500">@yield('page_description')</p>
                        @endif
                    </div>

                    <div class="flex flex-col gap-3 sm:items-end">
                        @yield('header_actions')
                    </div>
                </header>

                @if ($isOwner && ! request()->routeIs('assistant.*'))
                    <form class="mt-5 flex items-center gap-2" method="GET" action="{{ route('assistant.index') }}" role="search" aria-label="Ask Maanyag">
                        <label class="sr-only" for="ask-maanyag">Ask Maanyag</label>
                        <input class="min-w-0 flex-1 rounded-full border-2 border-slate-900 bg-white px-5 py-2.5 text-sm font-medium focus:outline-none focus:ring-4 focus:ring-rose-200" id="ask-maanyag" name="draft" type="text" maxlength="500" placeholder="Hi! I'm Maanyag. Ask Maanyag..." autocomplete="off">
                        <button class="rounded-full border-2 border-slate-900 bg-slate-900 px-5 py-2.5 text-sm font-black text-white transition hover:bg-rose-500" type="submit">Ask</button>
                    </form>
                @endif

                @if (session('status'))
                    <div class="mt-6 rounded-xl border-2 border-emerald-700 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status">{{ session('status') }}</div>
                @endif

                @if ($errors->any())
                    <div class="mt-6 rounded-xl border-2 border-rose-700 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800" role="alert">
                        <ul class="list-disc space-y-1 pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="mt-8">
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
