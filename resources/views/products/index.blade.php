@extends('layouts.app')

@section('title', 'Products - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Products')
@section('page_description', 'Maintain the shared store inventory and monitor low-stock products.')

@section('header_actions')
    <div class="flex flex-wrap gap-3">
        <x-button variant="outline" icon="archive" :href="route('products.archive.index')">Archive</x-button>
        <x-button icon="plus" :href="route('products.create')">Add product</x-button>
    </div>
@endsection

@section('content')
    {{-- Phones: the three counts in one short strip; each opens its list. --}}
    <section class="grid grid-cols-3 gap-2 sm:hidden" aria-label="Stock summary">
        @foreach ([
            ['label' => 'Available', 'value' => $availableCount, 'status' => 'available', 'tone' => 'border-emerald-100 text-emerald-700'],
            ['label' => 'Low stock', 'value' => $lowStockCount - $outOfStockCount, 'status' => 'low_stock', 'tone' => 'border-amber-100 text-amber-700'],
            ['label' => 'Out of stock', 'value' => $outOfStockCount, 'status' => 'out_of_stock', 'tone' => 'border-rose-200 text-rose-700'],
        ] as $count)
            <a class="rounded-2xl border bg-surface px-3 py-2.5 shadow-card transition-colors hover:bg-rose-50 {{ $count['tone'] }}" href="{{ route('products.index', ['status' => $count['status']]) }}">
                <span class="block font-display text-xl font-extrabold tabular-nums">{{ $count['value'] }}</span>
                <span class="block text-[11px] font-semibold text-slate-500">{{ $count['label'] }}</span>
            </a>
        @endforeach
    </section>

    <section class="grid grid-cols-2 gap-3 max-sm:hidden sm:gap-4 lg:grid-cols-3">
        <x-stat-card class="max-lg:col-span-2" label="Available" :value="$availableCount" hint="Products above their low-stock alert" icon="check" tone="good" :index="0" />
        <x-stat-card label="Low stock" compact :value="$lowStockCount - $outOfStockCount" hint="At or below the alert level" icon="alert" tone="warn" :index="1" />
        <x-stat-card label="Out of stock" compact :value="$outOfStockCount" hint="Nothing left to sell" icon="package" tone="alert" :index="2" />
    </section>

    <section class="mt-4 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:mt-6 sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h2 class="mt-1 text-xl font-bold">All products</h2>
            </div>
        </div>

        @php
            $pillBase = 'shrink-0 whitespace-nowrap rounded-full border px-4 py-1.5 text-sm font-bold transition';
            $pillOn = 'border-transparent bg-rose-600 text-white';
            $pillOff = 'border-rose-200 bg-surface text-slate-800 hover:bg-slate-100';
        @endphp
        <form method="GET" action="{{ route('products.index') }}" class="mt-4 space-y-3">
            <input type="hidden" name="status" value="{{ $activeStatus }}">
            @if ($isCustomRange)
                <input type="hidden" name="range" value="custom">
            @endif
            <div class="flex flex-wrap items-center gap-2">
                <div class="max-sm:relative chip-row flex items-center gap-2 max-sm:-mx-5 max-sm:w-[calc(100%+2.5rem)] max-sm:overflow-x-auto max-sm:px-5 sm:contents">
                <a class="{{ $pillBase }} {{ $activeStatus === 'all' && ! $isCustomRange ? $pillOn : $pillOff }}" href="{{ route('products.index', $baseQuery) }}">All</a>
                <a class="{{ $pillBase }} {{ $activeStatus === 'available' ? $pillOn : $pillOff }}" href="{{ route('products.index', $baseQuery + ['status' => 'available']) }}">Available</a>
                <a class="{{ $pillBase }} {{ in_array($activeStatus, ['low_stock', 'needs_restock'], true) ? $pillOn : $pillOff }}" href="{{ route('products.index', $baseQuery + ['status' => 'low_stock']) }}">Low stock</a>
                <a class="{{ $pillBase }} {{ in_array($activeStatus, ['out_of_stock', 'needs_restock'], true) ? $pillOn : $pillOff }}" href="{{ route('products.index', $baseQuery + ['status' => 'out_of_stock']) }}">Out of stock</a>
                <a class="{{ $pillBase }} {{ $isCustomRange ? $pillOn : $pillOff }}" href="{{ route('products.index', $baseQuery + ['status' => $activeStatus, 'range' => 'custom']) }}" @if ($activeStatus !== 'all') data-adds-filter @endif>Date range</a>
                </div>
                <x-search-field :value="$filters['q'] ?? ''" placeholder="Search products..." label="Search products" />
            </div>
            @if ($isCustomRange)
                <div class="flex flex-wrap items-center gap-2 text-sm font-bold text-slate-700">
                    <label for="filter_from">Collected from</label>
                    <input class="rounded-lg border border-rose-200 px-3 py-1.5" type="date" id="filter_from" name="from" value="{{ $filters['from'] ?? '' }}">
                    <label for="filter_to">to</label>
                    <input class="rounded-lg border border-rose-200 px-3 py-1.5" type="date" id="filter_to" name="to" value="{{ $filters['to'] ?? '' }}">
                    <x-button type="submit" size="sm" variant="outline">Apply</x-button>
                </div>
            @endif
            @if ($filterErrors->any())
                <p class="rounded-xl bg-rose-50 p-3 text-sm font-bold text-rose-700" role="alert">{{ $filterErrors->first() }} Showing unfiltered results.</p>
            @endif
        </form>

        @if ($products->isEmpty())
            @if ($availableCount + $lowStockCount === 0)
                <x-empty-state mood="waving" title="No products yet">
                    No active products have been created yet.
                    <x-slot:actions><a class="rounded-full border border-rose-600 bg-rose-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-rose-700 dark:hover:bg-rose-500" href="{{ route('products.create') }}">Add product</a></x-slot:actions>
                </x-empty-state>
            @else
                <x-empty-state mood="thinking" title="Nothing found">
                    No products match these filters.
                    <x-slot:actions><a class="rounded-full border border-rose-200 bg-surface px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50" href="{{ route('products.index') }}">Clear filters</a></x-slot:actions>
                </x-empty-state>
            @endif
        @else
            {{-- Phones, tablets and small laptops: compact rows; each opens its details and actions. --}}
            <ul class="mt-4 divide-y divide-rose-100 xl:hidden" aria-label="Products">
                @foreach ($products as $product)
                    @php
                        $isOut = $product->quantity <= 0;
                        $isLowStock = $product->quantity <= $product->low_stock_threshold;
                        $collectionLabel = $product->collection_date ? ($collectionLabels[$product->collection_date->toDateString()] ?? null) : null;
                    @endphp
                    <x-list-row :saved="\App\Services\StoreActivityRecorder::wasJustSaved('product', $product->id)" :sheet="'product-sheet-'.$product->id">
                        <x-slot:media>
                            @if ($product->image)
                                <img class="h-11 w-11 shrink-0 rounded-xl border border-slate-200 object-cover" src="{{ $product->imageUrl() }}" alt="" loading="lazy">
                            @else
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-500"><x-icon name="products" /></span>
                            @endif
                        </x-slot:media>
                        {{ $product->product_name }}
                        <x-slot:subtitle>{{ $product->category->category_name }} · ₱{{ number_format((float) $product->price, 2) }}</x-slot:subtitle>
                        <x-slot:aside>
                            <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-bold {{ $isOut ? 'bg-rose-100 text-rose-700' : ($isLowStock ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700') }}">{{ $isOut ? 'Out' : $product->quantity.' left' }}<span class="sr-only">, {{ $isOut ? 'out of stock' : ($isLowStock ? 'low stock' : 'available') }}</span></span>
                        </x-slot:aside>
                        <x-slot:sheet_content>
                            <x-action-sheet :id="'product-sheet-'.$product->id" :title="$product->product_name" :subtitle="$product->product_code">
                                <x-slot:details>
                                    <div><dt class="text-xs font-semibold text-slate-500">Category</dt><dd class="font-bold text-slate-800">{{ $product->category->category_name }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-slate-500">Price</dt><dd class="font-bold text-slate-800">₱{{ number_format((float) $product->price, 2) }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-slate-500">Stock</dt><dd class="font-bold {{ $isLowStock ? 'text-rose-600' : 'text-slate-800' }}">{{ $product->quantity }} <span class="text-xs font-medium text-slate-500">· alert at {{ $product->low_stock_threshold }}</span></dd></div>
                                    <div><dt class="text-xs font-semibold text-slate-500">Collected</dt><dd class="font-bold text-slate-800">{{ $product->collection_date?->format('M d, Y') ?? 'Not recorded' }}@if ($collectionLabel)<span class="block text-xs font-medium text-slate-500">{{ $collectionLabel }}</span>@endif</dd></div>
                                </x-slot:details>
                                <x-button class="w-full" size="lg" variant="outline" icon="pencil" :href="route('products.edit', $product)">Edit</x-button>
                                <x-button class="w-full" size="lg" variant="outline" icon="sliders" :href="route('products.adjustments.create', $product)">Adjust stock</x-button>
                                <form method="POST" action="{{ route('products.archive', $product) }}" onsubmit="return confirm('Move this product to the Archive?');" data-confirm="It will be hidden from active inventory and can be restored from the Archive any time." data-confirm-title="Move to Archive?" data-confirm-label="Archive">
                                    @csrf
                                    @method('PATCH')
                                    <x-button class="w-full" size="lg" type="submit" variant="caution" icon="archive">Archive</x-button>
                                </form>
                            </x-action-sheet>
                        </x-slot:sheet_content>
                    </x-list-row>
                @endforeach
            </ul>

            <div class="relative mt-6 overflow-x-auto max-xl:hidden">
                <table class="stack-table w-full min-w-[900px] text-left text-sm">
                    <thead class="border-b border-rose-200 bg-rose-50/60 text-xs font-semibold text-rose-800/80">
                        <tr>
                            <th class="px-3 py-3">Photo</th>
                            <th class="px-3 py-3">Product name</th>
                            <th class="px-3 py-3">Category</th>
                            <th class="px-3 py-3">Collection date</th>
                            <th class="px-3 py-3">Price</th>
                            <th class="px-3 py-3">Stock</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rose-200/80">
                        @foreach ($products as $product)
                            @php($isOut = $product->quantity <= 0)
                            @php($isLowStock = $product->quantity <= $product->low_stock_threshold)
                            <tr class="transition hover:bg-rose-50/40" @if (\App\Services\StoreActivityRecorder::wasJustSaved('product', $product->id)) data-just-saved @endif>
                                <td data-label="Photo" class="px-3 py-4">
                                    @if ($product->image)
                                        <img class="h-11 w-11 rounded-xl border border-slate-200 object-cover" src="{{ $product->imageUrl() }}" alt="{{ $product->product_name }}">
                                    @else
                                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-slate-100 text-xs font-bold text-slate-500">N/A</div>
                                    @endif
                                </td>
                                <td data-label="Product name" class="px-3 py-4"><div>
                                    <p class="font-bold text-slate-900">{{ $product->product_name }}</p>
                                    <p class="text-xs font-medium text-slate-500">{{ $product->product_code }}</p></div></td>
                                <td data-label="Category" class="px-3 py-4 font-semibold text-slate-600">{{ $product->category->category_name }}</td>
                                <td data-label="Collection date" class="whitespace-nowrap px-3 py-4 font-semibold text-slate-600"><div>{{ $product->collection_date?->format('M d, Y') ?? 'Not recorded' }}@if ($product->collection_date && isset($collectionLabels[$product->collection_date->toDateString()]))<span class="block text-xs font-medium text-slate-500">{{ $collectionLabels[$product->collection_date->toDateString()] }}</span>@endif</div></td>
                                <td data-label="Price" class="px-3 py-4 font-bold text-slate-700">₱{{ number_format((float) $product->price, 2) }}</td>
                                <td data-label="Stock" class="px-3 py-4"><div><span class="font-bold {{ $isLowStock ? 'text-rose-600' : 'text-slate-700' }}">{{ $product->quantity }}</span><span class="block text-xs font-medium text-slate-500">Alert at {{ $product->low_stock_threshold }}</span></div></td>
                                <td data-label="Status" class="px-3 py-4"><x-status-badge :status="$isOut ? 'out_of_stock' : ($isLowStock ? 'low_stock' : 'available')" /></td>
                                <td data-label="Actions" class="px-3 py-4">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-icon-button icon="pencil" label="Edit" :context="$product->product_name" :href="route('products.edit', $product)" />
                                        <x-icon-button icon="sliders" label="Adjust stock" :context="$product->product_name" :href="route('products.adjustments.create', $product)" />
                                        <form method="POST" action="{{ route('products.archive', $product) }}" onsubmit="return confirm('Move this product to the Archive?');" data-confirm="It will be hidden from active inventory and can be restored from the Archive any time." data-confirm-title="Move to Archive?" data-confirm-label="Archive">
                                            @csrf
                                            @method('PATCH')
                                            <x-icon-button type="submit" icon="archive" label="Move to Archive" :context="$product->product_name" />
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $products->links() }}</div>
        @endif
    </section>
@endsection
