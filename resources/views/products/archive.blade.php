@extends('layouts.app')

@section('title', 'Archived products - Wear Me Maanyag')
@section('page_title', 'Archived products')
@section('page_description', 'Restore archived products or permanently remove only records that are safe to delete.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="route('products.index')" aria-label="Back to products">Back</x-button>
@endsection

@section('content')
    <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="mt-1 text-xl font-bold">Archived products</h2>
                <p class="mt-1 text-sm font-medium text-slate-500">Hidden from Products and New sale.</p>
            </div>
            <span class="shrink-0 whitespace-nowrap rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">{{ $products->count() }} archived</span>
        </div>

        @if ($products->isEmpty())
            <x-empty-state mood="sleeping" title="Nothing archived">
                Products you archive wait here until you need them again.
                <x-slot:actions><x-button variant="outline" size="sm" icon="products" :href="route('products.index')">Products</x-button></x-slot:actions>
            </x-empty-state>
        @else
            {{-- Phones, tablets and small laptops: compact rows; each opens Restore and Remove. --}}
            <ul class="mt-4 divide-y divide-rose-100 xl:hidden" aria-label="Archived products">
                @foreach ($products as $product)
                    @php($archivedOn = $product->deleted_at?->copy()?->setTimezone('Asia/Manila'))
                    <x-list-row :sheet="'archive-sheet-'.$product->id">
                        <x-slot:media>
                            @if ($product->image)
                                <img class="h-11 w-11 shrink-0 rounded-xl border border-slate-200 object-cover opacity-80 grayscale-[35%]" src="{{ $product->imageUrl() }}" alt="" loading="lazy">
                            @else
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-500"><x-icon name="archive" /></span>
                            @endif
                        </x-slot:media>
                        {{ $product->product_name }}
                        <x-slot:subtitle>{{ $product->category->category_name }} · Archived {{ $archivedOn?->format('M d, Y') }}</x-slot:subtitle>
                        <x-slot:sheet_content>
                            <x-action-sheet :id="'archive-sheet-'.$product->id" :title="$product->product_name" :subtitle="$product->product_code">
                                <x-slot:details>
                                    <div><dt class="text-xs font-semibold text-slate-500">Category</dt><dd class="font-bold text-slate-800">{{ $product->category->category_name }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-slate-500">Archived on</dt><dd class="font-bold text-slate-800">{{ $archivedOn?->format('M d, Y g:i A') }}</dd></div>
                                </x-slot:details>
                                <form method="POST" action="{{ route('products.restore', $product->id) }}">
                                    @csrf
                                    @method('PATCH')
                                    <x-button class="w-full" size="lg" type="submit" variant="good" icon="restore">Restore</x-button>
                                </form>
                                <form method="POST" action="{{ route('products.permanent', $product->id) }}" onsubmit="return confirm('Permanently remove this product? This cannot be undone.');" data-confirm="This product will be permanently removed. This cannot be undone." data-confirm-title="Remove permanently?" data-confirm-label="Remove">
                                    @csrf
                                    @method('DELETE')
                                    <x-button class="w-full" size="lg" type="submit" variant="caution" icon="trash">Remove</x-button>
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
                            <th class="px-3 py-3">Product</th>
                            <th class="px-3 py-3">Category</th>
                            <th class="px-3 py-3">Archived on</th>
                            <th class="px-3 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rose-200/80">
                        @foreach ($products as $product)
                            <tr>
                                <td data-label="Product" class="px-3 py-4">
                                    <div class="flex items-center gap-3">
                                        @if ($product->image)
                                            <img class="h-11 w-11 shrink-0 rounded-xl border border-slate-200 object-cover opacity-80 grayscale-[35%]" src="{{ $product->imageUrl() }}" alt="" loading="lazy">
                                        @endif
                                        <div class="min-w-0">
                                            <p class="font-bold text-slate-900">{{ $product->product_name }}</p>
                                            <p class="text-xs font-medium text-slate-500">{{ $product->product_code }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Category" class="px-3 py-4 font-semibold text-slate-600">{{ $product->category->category_name }}</td>
                                <td data-label="Archived on" class="px-3 py-4 text-slate-600">{{ $product->deleted_at?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') }}</td>
                                <td data-label="Actions" class="px-3 py-4">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <form method="POST" action="{{ route('products.restore', $product->id) }}">
                                            @csrf
                                            @method('PATCH')
                                            <x-button type="submit" size="sm" variant="good" icon="restore">Restore</x-button>
                                        </form>
                                        <form method="POST" action="{{ route('products.permanent', $product->id) }}" onsubmit="return confirm('Permanently remove this product? This cannot be undone.');" data-confirm="This product will be permanently removed. This cannot be undone." data-confirm-title="Remove permanently?" data-confirm-label="Remove">
                                            @csrf
                                            @method('DELETE')
                                            <x-icon-button type="submit" icon="trash" label="Remove permanently" :context="$product->product_name" tone="danger" />
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="mt-6 grid gap-3 sm:gap-4 md:grid-cols-3" aria-label="What you can do here">
        @foreach ([
            ['icon' => 'restore', 'title' => 'Restore', 'text' => 'Puts the product back in Products with the same details and stock.'],
            ['icon' => 'trash', 'title' => 'Remove', 'text' => 'Deletes it for good. Only for products that were never sold or adjusted.'],
            ['icon' => 'receipt', 'title' => 'Sold before?', 'text' => 'Leave it here, so old sales and receipts keep the product name.'],
        ] as $tip)
            <div class="reveal flex items-start gap-3 rounded-2xl border border-rose-100 bg-surface p-4 shadow-card sm:p-5" style="--i: {{ $loop->index }}">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon :name="$tip['icon']" /></span>
                <div class="min-w-0">
                    <h3 class="text-sm font-bold text-slate-900">{{ $tip['title'] }}</h3>
                    <p class="mt-0.5 text-sm font-medium leading-relaxed text-slate-500">{{ $tip['text'] }}</p>
                </div>
            </div>
        @endforeach
    </section>
@endsection
