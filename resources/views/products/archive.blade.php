@extends('layouts.app')

@section('title', 'Product Archive - Wear Me Maanyag')
@section('page_title', 'Product Archive')
@section('page_description', 'Restore archived products or permanently remove only records that are safe to delete.')

@section('header_actions')
    <a class="rounded-full border border-rose-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" href="{{ route('products.index') }}">Back to Products</a>
@endsection

@section('content')
    <section class="rounded-2xl border border-rose-300 bg-rose-50 p-5 shadow-card sm:p-6">
        <p class="text-sm font-bold text-rose-700">Archive safety</p>
        <p class="mt-2 text-sm font-semibold leading-relaxed text-rose-900">Archived products are hidden from active inventory. Products referenced by sales or unpaid-payment records cannot be permanently removed.</p>
    </section>

    <section class="mt-6 rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="text-sm font-bold text-rose-600">Archived records</p>
                <h2 class="mt-1 text-xl font-bold">Archived Products</h2>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">{{ $products->count() }} archived</span>
        </div>

        @if ($products->isEmpty())
            <x-empty-state mood="sleeping" title="Nothing archived">The Archive is empty.</x-empty-state>
        @else
            <div class="mt-6 overflow-x-auto">
                <table class="stack-table w-full min-w-[900px] text-left text-sm">
                    <thead class="border-b border-rose-200 bg-rose-50/60 text-xs font-bold uppercase tracking-wider text-rose-800/70">
                        <tr>
                            <th class="px-3 py-3">Product</th>
                            <th class="px-3 py-3">Category</th>
                            <th class="px-3 py-3">Archived On</th>
                            <th class="px-3 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rose-200/80">
                        @foreach ($products as $product)
                            <tr>
                                <td data-label="Product" class="px-3 py-4">
                                    <div class="flex items-center gap-3">
                                        @if ($product->image)
                                            <img class="h-11 w-11 shrink-0 rounded-xl border border-slate-200 object-cover opacity-80 grayscale-[35%]" src="{{ asset('storage/'.$product->image) }}" alt="" loading="lazy">
                                        @endif
                                        <div class="min-w-0">
                                            <p class="font-bold text-slate-900">{{ $product->product_name }}</p>
                                            <p class="text-xs font-medium text-slate-500">{{ $product->product_code }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Category" class="px-3 py-4 font-semibold text-slate-600">{{ $product->category->category_name }}</td>
                                <td data-label="Archived On" class="px-3 py-4 text-slate-600">{{ $product->deleted_at?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') }}</td>
                                <td data-label="Actions" class="px-3 py-4">
                                    <div class="flex flex-wrap gap-2">
                                        <form method="POST" action="{{ route('products.restore', $product->id) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="rounded-lg bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-700 transition hover:bg-emerald-100" type="submit">Restore</button>
                                        </form>
                                        <form method="POST" action="{{ route('products.permanent', $product->id) }}" onsubmit="return confirm('Permanently remove this product? This cannot be undone.');" data-confirm="This product will be permanently removed. This cannot be undone." data-confirm-title="Remove permanently?" data-confirm-label="Remove permanently">
                                            @csrf
                                            @method('DELETE')
                                            <button class="rounded-lg bg-rose-50 px-3 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-100" type="submit">Remove Permanently</button>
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
@endsection
