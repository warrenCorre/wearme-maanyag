{{--
    The outline of a page that is slow to arrive, shown over the content area by initPageSkeleton() in ui.js.
    Only the pages listed here get one: anything else, such as a file, may not lead to a new page at all.
--}}
@php
    $pages = [
        'dashboard' => ['dashboard' => 'Dashboard'],
        'list' => ['products.index' => 'Products', 'products.archive.index' => 'Archived products', 'sales' => 'Sales', 'unpaid.index' => 'Unpaid sales', 'cashiers.index' => 'Cashiers', 'profile.activity' => 'Activity'],
        'split' => ['categories.index' => 'Categories', 'receipts.index' => 'Receipt Generation'],
        'report' => ['reports.index' => 'Reports'],
        'form' => [
            'products.create' => 'Add product', 'products.edit' => 'Edit product', 'products.adjustments.create' => 'Adjust stock',
            'sales.create' => auth()->user()->role === 'store_owner' ? 'New sale' : 'Sales Transaction', 'unpaid.create' => 'Record unpaid sale',
            'cashiers.create' => 'Add cashier account', 'cashiers.edit' => 'Edit cashier account',
        ],
        'cards' => ['profile.show' => 'My profile', 'profile.edit' => '', 'profile.settings.edit' => 'Settings', 'policies' => 'Policies', 'cashiers.show' => ''],
        'chat' => ['assistant.index' => 'Your smart assistant, Maanyag', 'assistant.chats.show' => 'Your smart assistant, Maanyag'],
    ];
    $addresses = fn (array $names): array => collect($names)->map(fn (string $title, string $name): array => [
        'pattern' => '^/'.preg_replace(['#/\{[^}]+\?\}#', '#\{[^}]+\}#'], ['(/[^/]+)?', '[^/]+'], Route::getRoutes()->getByName($name)->uri()).'$', 'title' => $title,
    ])->values()->all();
    $card = 'rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6';
@endphp

@foreach ($pages as $shape => $names)
    <template data-page-skeleton="{{ $shape }}" data-pages="{{ json_encode($addresses($names)) }}">
        @if ($shape === 'chat')
            <div class="flex h-full flex-col">
            <p class="pb-8 text-3xl font-extrabold tracking-tight text-slate-900 max-lg:hidden" data-skeleton-title></p>
            <div class="grid min-h-0 flex-1 overflow-clip bg-surface sm:rounded-3xl sm:border sm:border-rose-200 xl:grid-cols-[17rem_minmax(0,1fr)]">
                <div class="space-y-5 border-r border-rose-100 bg-rose-50/50 p-5 max-xl:hidden">
                    <i class="bone mx-auto h-5 w-32"></i>
                    @foreach (['w-40', 'w-48', 'w-36', 'w-44', 'w-32'] as $width)
                        <i class="bone h-3.5 {{ $width }}"></i>
                    @endforeach
                </div>
                <div class="flex flex-col p-5 sm:p-8">
                    <div class="flex flex-1 flex-col items-center justify-center">
                        <i class="bone h-20 w-20 rounded-full"></i>
                        <i class="bone mt-5 h-6 w-64 max-w-full"></i>
                        <i class="bone mt-3 h-3.5 w-72 max-w-full"></i>
                    </div>
                    <i class="bone h-13 w-full rounded-full"></i>
                </div>
            </div>
            </div>
        @else
            <div class="flex items-end justify-between gap-4">
                <div class="min-w-0 flex-1">
                    <p class="text-2xl font-extrabold tracking-tight text-slate-900 max-lg:hidden sm:text-3xl" data-skeleton-title></p>
                    <i class="bone h-3.5 w-80 max-w-full lg:mt-3"></i>
                </div>
                @if (in_array($shape, ['list', 'form'], true))
                    <i class="bone h-11 w-32 rounded-full"></i>
                @endif
            </div>
            <div class="mt-6 space-y-5">
                @if ($shape === 'dashboard')
                    <div class="{{ $card }}"><i class="bone h-6 w-64 max-w-full"></i><i class="bone mt-3 h-3.5 w-80 max-w-full"></i><div class="mt-5 flex gap-2"><i class="bone h-8 w-28 rounded-full"></i><i class="bone h-8 w-28 rounded-full"></i></div></div>
                    <div class="grid gap-5 lg:grid-cols-[1.6fr_1fr]"><i class="bone h-72 rounded-3xl"></i><div class="{{ $card }} space-y-5">@foreach (['w-3/4', 'w-full', 'w-2/3', 'w-5/6'] as $width)<i class="bone h-4 {{ $width }}"></i>@endforeach</div></div>
                @endif
                @if ($shape === 'report')
                    <div class="{{ $card }} flex flex-wrap items-end justify-between gap-5"><div><i class="bone h-3.5 w-28"></i><i class="bone mt-3 h-6 w-60 max-w-full"></i></div><i class="bone h-11 w-72 max-w-full"></i></div>
                    <div class="flex gap-3"><i class="bone h-11 w-36 rounded-full"></i><i class="bone h-11 w-40 rounded-full"></i></div>
                @endif
                @if (in_array($shape, ['list', 'report'], true))
                    <div class="grid grid-cols-2 gap-5 lg:grid-cols-3">
                        @foreach (['', '', 'max-lg:hidden'] as $visibility)
                            <div class="{{ $card }} {{ $visibility }} flex items-start gap-4"><i class="bone h-11 w-11 shrink-0 rounded-2xl"></i><div class="min-w-0 flex-1"><i class="bone h-3.5 w-20 max-w-full"></i><i class="bone mt-3 h-6 w-16"></i></div></div>
                        @endforeach
                    </div>
                @endif
                @if ($shape === 'report')
                    <div class="{{ $card }}"><i class="bone h-5 w-40"></i><div class="mt-6 flex h-56 items-end gap-3 sm:gap-6">@foreach (['h-1/3', 'h-2/3', 'h-1/2', 'h-5/6', 'h-2/5', 'h-3/4', 'h-3/5'] as $height)<i class="bone flex-1 {{ $height }}"></i>@endforeach</div></div>
                @endif
                @if (in_array($shape, ['list', 'split'], true))
                    <div @class(['grid gap-5 lg:grid-cols-[1fr_1.4fr]' => $shape === 'split'])>
                        @if ($shape === 'split')
                            <div class="{{ $card }} space-y-5"><i class="bone h-5 w-36"></i><i class="bone h-11 w-full"></i><i class="bone h-11 w-full"></i><i class="bone h-11 w-32 rounded-full"></i></div>
                        @endif
                        <div class="{{ $card }}">
                            <i class="bone h-5 w-40"></i>
                            <div class="mt-5 flex flex-wrap gap-2">@foreach (['w-14', 'w-24', 'w-24', 'w-28 max-sm:hidden'] as $width)<i class="bone h-9 rounded-full {{ $width }}"></i>@endforeach</div>
                            <div class="mt-4 divide-y divide-rose-50">
                                @foreach (['w-44', 'w-56', 'w-40', 'w-52', 'w-48', 'w-36'] as $width)
                                    <div class="flex items-center gap-4 py-4"><i class="bone h-11 w-11 shrink-0 rounded-xl"></i><div class="min-w-0 flex-1"><i class="bone h-4 max-w-full {{ $width }}"></i><i class="bone mt-2.5 h-3 w-28"></i></div><i class="bone h-6 w-16 rounded-full"></i></div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
                @if ($shape === 'form')
                    <div class="grid gap-5 lg:grid-cols-[2fr_1fr]">
                        <div class="{{ $card }}">
                            <div class="flex items-center gap-4"><i class="bone h-11 w-11 rounded-2xl"></i><i class="bone h-5 w-40"></i></div>
                            <div class="mt-6 grid gap-5 sm:grid-cols-2">@foreach (range(1, 6) as $field)<div><i class="bone h-3 w-24"></i><i class="bone mt-2.5 h-11 w-full"></i></div>@endforeach</div>
                            <i class="bone mt-6 h-11 w-36 rounded-full"></i>
                        </div>
                        <div class="{{ $card }} max-lg:hidden"><i class="bone h-44 w-full rounded-2xl"></i><i class="bone mt-5 h-4 w-3/4"></i><i class="bone mt-3 h-3 w-1/2"></i></div>
                    </div>
                @endif
                @if ($shape === 'cards')
                    <div class="grid gap-5 lg:grid-cols-2">
                        @foreach (range(1, 4) as $block)
                            <div class="{{ $card }}"><div class="flex items-center gap-4"><i class="bone h-11 w-11 rounded-2xl"></i><i class="bone h-5 w-36"></i></div><div class="mt-6 space-y-4"><i class="bone h-3.5 w-full"></i><i class="bone h-3.5 w-5/6"></i><i class="bone h-3.5 w-2/3"></i></div></div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </template>
@endforeach
