@extends('layouts.app')

@section('title', 'Products - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Products Management')
@section('page_description', 'Maintain the shared store inventory and monitor low-stock products.')

@section('header_actions')
    <div class="flex flex-wrap gap-3">
        <a class="rounded-full border border-rose-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" href="{{ route('products.archive.index') }}">Archive</a>
        <a class="rounded-full border border-rose-600 bg-rose-600 px-5 py-2.5 text-sm font-bold text-white shadow-card transition hover:bg-rose-700 hover:shadow-lift" href="{{ route('products.create') }}">Add Product +</a>
    </div>
@endsection

@section('content')
    <section class="grid gap-4 sm:grid-cols-2">
        <x-stat-card label="Available" :value="$availableCount" hint="Products above their low-stock alert" icon="check" tone="good" :index="0" />
        <x-stat-card label="Low-stock" :value="$lowStockCount" hint="Products needing attention" icon="alert" tone="alert" :index="1" />
    </section>

    <section class="mt-6 rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-bold text-rose-600">Inventory catalog</p>
                <h2 class="mt-1 text-xl font-bold">All Products</h2>
            </div>
            <p class="text-xs font-bold text-slate-500">Search, filter and manage every item in stock.</p>
        </div>

        @php
            $pillBase = 'rounded-full border border-rose-200 px-4 py-1.5 text-sm font-bold transition';
            $pillOn = 'bg-rose-600 text-white';
            $pillOff = 'bg-white text-slate-800 hover:bg-slate-100';
        @endphp
        <form method="GET" action="{{ route('products.index') }}" class="mt-4 space-y-3">
            <input type="hidden" name="status" value="{{ $activeStatus }}">
            @if ($isCustomRange)
                <input type="hidden" name="range" value="custom">
            @endif
            <div class="flex flex-wrap items-center gap-2">
                <a class="{{ $pillBase }} {{ $activeStatus === 'all' && ! $isCustomRange ? $pillOn : $pillOff }}" href="{{ route('products.index', $baseQuery) }}">All</a>
                <a class="{{ $pillBase }} {{ $activeStatus === 'available' ? $pillOn : $pillOff }}" href="{{ route('products.index', $baseQuery + ['status' => 'available']) }}">Available</a>
                <a class="{{ $pillBase }} {{ $activeStatus === 'low_stock' ? $pillOn : $pillOff }}" href="{{ route('products.index', $baseQuery + ['status' => 'low_stock']) }}">Low-Stock</a>
                <a class="{{ $pillBase }} {{ $activeStatus === 'out_of_stock' ? $pillOn : $pillOff }}" href="{{ route('products.index', $baseQuery + ['status' => 'out_of_stock']) }}">Out of Stock</a>
                <a class="{{ $pillBase }} {{ $isCustomRange ? $pillOn : $pillOff }}" href="{{ route('products.index', $baseQuery + ['status' => $activeStatus, 'range' => 'custom']) }}">Date Range</a>
                <x-search-field :value="$filters['q'] ?? ''" placeholder="Search products..." label="Search products" />
            </div>
            @if ($isCustomRange)
                <div class="flex flex-wrap items-center gap-2 text-sm font-bold text-slate-700">
                    <label for="filter_from">Collected from</label>
                    <input class="rounded-lg border border-rose-200 px-3 py-1.5" type="date" id="filter_from" name="from" value="{{ $filters['from'] ?? '' }}">
                    <label for="filter_to">to</label>
                    <input class="rounded-lg border border-rose-200 px-3 py-1.5" type="date" id="filter_to" name="to" value="{{ $filters['to'] ?? '' }}">
                    <button class="rounded-lg border border-rose-600 bg-rose-600 px-3 py-1.5 text-xs font-bold text-white" type="submit">Apply</button>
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
                    <x-slot:actions><a class="rounded-full border border-rose-600 bg-rose-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-rose-700" href="{{ route('products.create') }}">Add your first product</a></x-slot:actions>
                </x-empty-state>
            @else
                <x-empty-state mood="thinking" title="Nothing found">
                    No products match these filters.
                    <x-slot:actions><a class="rounded-full border border-rose-200 bg-white px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50" href="{{ route('products.index') }}">Clear filters</a></x-slot:actions>
                </x-empty-state>
            @endif
        @else
            <div class="mt-6 overflow-x-auto">
                <table class="stack-table w-full min-w-[900px] text-left text-sm">
                    <thead class="border-b border-rose-200 bg-rose-50/60 text-xs font-bold uppercase tracking-wider text-rose-800/70">
                        <tr>
                            <th class="px-3 py-3">Photo</th>
                            <th class="px-3 py-3">Product Name</th>
                            <th class="px-3 py-3">Category</th>
                            <th class="px-3 py-3">Collection Date</th>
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
                            <tr class="transition hover:bg-rose-50/40">
                                <td data-label="Photo" class="px-3 py-4">
                                    @if ($product->image)
                                        <img class="h-11 w-11 rounded-xl border border-slate-200 object-cover" src="{{ asset('storage/' . $product->image) }}" alt="{{ $product->product_name }}">
                                    @else
                                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-slate-100 text-xs font-bold text-slate-400">N/A</div>
                                    @endif
                                </td>
                                <td data-label="Product Name" class="px-3 py-4">
                                    <p class="font-bold text-slate-900">{{ $product->product_name }}</p>
                                    <p class="text-xs font-medium text-slate-500">{{ $product->product_code }}</p>
                                </td>
                                <td data-label="Category" class="px-3 py-4 font-semibold text-slate-600">{{ $product->category->category_name }}</td>
                                <td data-label="Collection Date" class="px-3 py-4 font-semibold text-slate-600">{{ $product->collection_date?->toDateString() ?? 'Not recorded' }}@if ($product->collection_date && isset($collectionLabels[$product->collection_date->toDateString()]))<span class="block text-xs font-medium text-slate-500">{{ $collectionLabels[$product->collection_date->toDateString()] }}</span>@endif</td>
                                <td data-label="Price" class="px-3 py-4 font-bold text-slate-700">₱{{ number_format((float) $product->price, 2) }}</td>
                                <td data-label="Stock" class="px-3 py-4"><span class="font-bold {{ $isLowStock ? 'text-rose-600' : 'text-slate-700' }}">{{ $product->quantity }}</span><span class="block text-xs font-medium text-slate-500">Alert at {{ $product->low_stock_threshold }}</span></td>
                                <td data-label="Status" class="px-3 py-4"><span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $isOut ? 'bg-rose-100 text-rose-700' : ($isLowStock ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700') }}">{{ $isOut ? 'Out of Stock' : ($isLowStock ? 'Low-Stock' : 'Available') }}</span></td>
                                <td data-label="Actions" class="px-3 py-4">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a class="inline-flex items-center gap-1.5 rounded-full border border-rose-100 bg-white px-3 py-2 text-xs font-bold text-slate-700 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" href="{{ route('products.edit', $product) }}" title="Edit product">
                                            <x-icon name="pencil" class="h-4 w-4" />
                                            <span class="lg:sr-only">Edit</span>
                                        </a>
                                        <a class="inline-flex items-center gap-1.5 rounded-full border border-rose-100 bg-white px-3 py-2 text-xs font-bold text-slate-700 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" href="{{ route('products.adjustments.create', $product) }}" title="Adjust stock">
                                            <x-icon name="sliders" class="h-4 w-4" />
                                            <span class="lg:sr-only">Adjust Stock</span>
                                        </a>
                                        <form method="POST" action="{{ route('products.archive', $product) }}" onsubmit="return confirm('Move this product to the Archive?');" data-confirm="It will be hidden from active inventory and can be restored from the Archive any time." data-confirm-title="Move to Archive?" data-confirm-label="Move to Archive">
                                            @csrf
                                            @method('PATCH')
                                            <button class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-3 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-100" type="submit" title="Move to Archive">
                                                <x-icon name="archive" class="h-4 w-4" />
                                                <span class="lg:sr-only">Archive</span>
                                            </button>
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
