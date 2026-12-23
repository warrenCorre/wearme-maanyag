@extends('layouts.app')

@section('title', ($product->exists ? 'Edit Product' : 'Add Product') . ' - Wear Me Maanyag')
@section('page_title', $product->exists ? 'Edit product' : 'Add product')
@section('page_description', $product->exists ? 'Update the details of this product. Stock changes go through Adjust Stock so history is kept.' : 'Add a new item to the store inventory.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="route('products.index')" aria-label="Back to products">Back</x-button>
@endsection

@section('content')
    @if ($categories->isEmpty())
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900" role="alert">No active product categories are available. Product creation is unavailable until categories are configured. <a class="underline" href="{{ route('categories.index') }}">Add a category</a>.</div>
    @endif

    <form method="POST" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}" enctype="multipart/form-data" data-guard-unsaved>
        @csrf
        @if ($product->exists)
            @method('PUT')
        @endif

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_18rem]">
        <section class="min-w-0 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
            <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="tag" /></div>
                <div>
                    <h2 class="text-lg font-bold">Product details</h2>
                    <p class="text-xs font-medium text-slate-500">Name, category, price and stock for this item.</p>
                </div>
            </div>

            <div class="mt-6 grid gap-5 md:grid-cols-2">
                <div>
                    <label class="text-sm font-bold text-slate-700" for="product_code">Product code / SKU</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="product_code" name="product_code" value="{{ old('product_code', $product->product_code) }}" maxlength="50" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="product_name">Product name</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="product_name" name="product_name" value="{{ old('product_name', $product->product_name) }}" maxlength="150" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="category_id">Category</label>
                    <select class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="category_id" name="category_id" required {{ $categories->isEmpty() ? 'disabled' : '' }}>
                        <option value="">Select a category</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id', $product->category_id) === (string) $category->id)>{{ $category->category_name }}</option>
                        @endforeach
                    </select>
                    <a class="mt-2 inline-flex items-center gap-1.5 rounded-full border border-rose-200 bg-surface px-3.5 py-1.5 text-xs font-bold text-rose-700 transition hover:border-rose-300 hover:bg-rose-50" href="{{ route('categories.index') }}"><x-icon name="plus" class="h-3.5 w-3.5" /> Categories</a>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="collection_date">Collection date</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="date" id="collection_date" name="collection_date" value="{{ old('collection_date', $product->collection_date?->toDateString()) }}" max="{{ today('Asia/Manila')->toDateString() }}" required>
                    <p class="mt-2 text-xs font-medium text-slate-500">Enter the actual date the store received this product.</p>
                </div>
                <div class="grid gap-5 md:col-span-2 md:grid-cols-3">
                    <div>
                        <label class="text-sm font-bold text-slate-700" for="price">Price</label>
                        <div class="mt-2 flex rounded-xl border border-rose-200 bg-surface shadow-sm transition hover:border-rose-300 focus-within:border-rose-500 focus-within:ring-4 focus-within:ring-rose-100">
                            <span class="flex items-center pl-4 text-sm font-bold text-rose-600">₱</span>
                            <input class="w-full rounded-r-xl border-0 bg-transparent px-2 py-3 text-sm text-slate-900 outline-none" type="number" id="price" name="price" value="{{ old('price', $product->price) }}" min="0" step="0.01" required>
                        </div>
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700" for="quantity">Current quantity</label>
                        @if ($product->exists)
                            <div class="mt-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm font-bold text-slate-700" id="quantity">{{ $product->quantity }}</div>
                            <p class="mt-2 text-xs font-medium text-slate-500">Use <a class="font-bold text-rose-700 underline" href="{{ route('products.adjustments.create', $product) }}">Adjust stock</a> to record a change and its reason.</p>
                        @else
                            <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="number" id="quantity" name="quantity" value="{{ old('quantity', $product->quantity) }}" min="0" required>
                        @endif
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700" for="low_stock_threshold">Low-stock alert</label>
                        <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="number" id="low_stock_threshold" name="low_stock_threshold" value="{{ old('low_stock_threshold', $product->low_stock_threshold) }}" min="0" aria-describedby="low_stock_hint" required>
                        <p class="mt-2 text-xs font-medium text-slate-500" id="low_stock_hint">You'll get a low-stock alert when the quantity reaches this number. Use 0 to be alerted only when it sells out.</p>
                    </div>
                </div>
                <div class="md:col-span-2">
                    <label class="text-sm font-bold text-slate-700" for="description">Description</label>
                    <textarea class="mt-2 min-h-28 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="description" name="description" required>{{ old('description', $product->description) }}</textarea>
                </div>
                <div class="md:col-span-2">
                    <span class="text-sm font-bold text-slate-700">Product image {{ $product->exists ? '(optional)' : '' }}</span>
                    <label class="group relative mt-2 flex cursor-pointer flex-col items-center gap-4 rounded-2xl border-2 border-dashed border-rose-200 bg-rose-50/40 p-5 text-center transition hover:border-rose-400 hover:bg-rose-50 focus-within:border-rose-500 focus-within:ring-4 focus-within:ring-rose-100 data-[dragging]:border-rose-500 data-[dragging]:bg-rose-100/60 sm:flex-row sm:text-left" for="image" data-image-drop>
                        <span class="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-rose-200 bg-surface text-rose-400 shadow-sm">
                            <img class="{{ $product->image ? '' : 'hidden' }} h-full w-full object-cover" src="{{ $product->imageUrl() ?? '' }}" alt="" data-image-preview>
                            <x-icon name="products" class="{{ $product->image ? 'hidden' : '' }} h-9 w-9" data-image-placeholder />
                        </span>
                        <span class="min-w-0">
                            <span class="block text-sm font-bold text-slate-900" data-image-name>{{ $product->image ? 'Current photo · choose a new one to replace it' : 'Drop a photo here or click to browse' }}</span>
                            <span class="mt-1 block text-xs font-medium text-slate-500">JPG, PNG, or WEBP. Maximum size: 2 MB.</span>
                            <span class="mt-2 hidden text-xs font-semibold text-rose-700" data-image-error role="alert"></span>
                            <span class="mt-3 inline-flex rounded-full border border-rose-200 bg-surface px-4 py-1.5 text-xs font-bold text-rose-700 transition group-hover:border-rose-300">Choose photo</span>
                        </span>
                        <input class="sr-only" type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" {{ $product->exists ? '' : 'required' }}>
                    </label>
                </div>
            </div>

            <x-form-actions class="mt-6">
                <x-button variant="outline" :href="route('products.index')">Cancel</x-button>
                {{-- Save comes first in the markup so that pressing Enter saves; it is only shown last. --}}
                <x-button class="order-last" type="submit" icon="check" :disabled="$categories->isEmpty()" data-primary-save>Save</x-button>
                @unless ($product->exists)
                    <x-button type="submit" variant="outline" icon="plus" name="add_another" value="1" :disabled="$categories->isEmpty()" aria-label="Save and add another">Add another</x-button>
                @endunless
            </x-form-actions>
        </section>

        {{-- A picture of the result, copied from the fields as they are filled in. Screen readers already have the fields. --}}
        <aside class="sticky top-6 max-xl:hidden" aria-hidden="true" data-product-preview>
            <div class="overflow-hidden rounded-3xl border border-rose-100 bg-surface shadow-card">
                <div class="flex aspect-square items-center justify-center bg-rose-50 text-rose-300">
                    <img class="{{ $product->image ? '' : 'hidden' }} h-full w-full object-cover" src="{{ $product->imageUrl() ?? '' }}" alt="" data-preview-image>
                    <x-icon name="products" class="{{ $product->image ? 'hidden' : '' }} h-16 w-16" data-preview-placeholder />
                </div>
                <div class="p-5">
                    <p class="text-xs font-semibold text-slate-500"><span data-preview="category">Category</span> · <span data-preview="code">Code</span></p>
                    <p class="mt-1 wrap-anywhere font-display text-lg font-bold leading-snug text-slate-900" data-preview="name">Product name</p>
                    <p class="mt-2 font-display text-xl font-extrabold tabular-nums text-rose-700" data-preview="price">₱0.00</p>
                    <div class="mt-4 flex items-center justify-between gap-3 border-t border-rose-100 pt-4">
                        <span class="whitespace-nowrap text-sm font-semibold text-slate-600" data-preview="stock">No stock yet</span>
                        @foreach (['available', 'low_stock', 'out_of_stock'] as $previewStatus)
                            <x-status-badge class="hidden!" :status="$previewStatus" data-preview-status="{{ $previewStatus }}" />
                        @endforeach
                    </div>
                </div>
            </div>
            <p class="mt-3 text-center text-xs font-medium text-slate-500">Preview</p>
        </aside>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        (() => {
            const drop = document.querySelector('[data-image-drop]');
            const input = document.getElementById('image');

            if (!drop || !input) {
                return;
            }

            const preview = drop.querySelector('[data-image-preview]');
            const placeholder = drop.querySelector('[data-image-placeholder]');
            const name = drop.querySelector('[data-image-name]');
            const error = drop.querySelector('[data-image-error]');
            const allowed = ['image/jpeg', 'image/png', 'image/webp'];

            const showFile = () => {
                const file = input.files[0];

                error.classList.add('hidden');

                if (!file) {
                    return;
                }

                if (!allowed.includes(file.type) || file.size > 2 * 1024 * 1024) {
                    error.textContent = !allowed.includes(file.type) ? 'Please choose a JPG, PNG, or WEBP image.' : 'This photo is larger than 2 MB. Please choose a smaller one.';
                    error.classList.remove('hidden');
                }

                name.textContent = `${file.name} · ${file.size < 1024 * 1024 ? `${Math.max(1, Math.round(file.size / 1024))} KB` : `${(file.size / 1024 / 1024).toFixed(1)} MB`}`;
                preview.src = URL.createObjectURL(file);
                preview.classList.remove('hidden');
                placeholder.classList.add('hidden');
                document.querySelector('[data-preview-image]').src = preview.src;
                document.querySelector('[data-preview-image]').classList.remove('hidden');
                document.querySelector('[data-preview-placeholder]').classList.add('hidden');
            };

            input.addEventListener('change', showFile);

            ['dragenter', 'dragover'].forEach((type) => drop.addEventListener(type, (event) => {
                event.preventDefault();
                drop.dataset.dragging = '';
            }));

            ['dragleave', 'drop'].forEach((type) => drop.addEventListener(type, (event) => {
                event.preventDefault();
                delete drop.dataset.dragging;
            }));

            drop.addEventListener('drop', (event) => {
                if (event.dataTransfer?.files.length) {
                    input.files = event.dataTransfer.files;
                    showFile();
                }
            });
        })();

        // The preview card repeats the fields while they are typed. Nothing is saved from it.
        (() => {
            const form = document.querySelector('[data-product-preview]').closest('form');
            const field = (name) => form.elements[name]?.value.trim() ?? '';
            const show = (part, text) => {
                form.querySelector(`[data-preview="${part}"]`).textContent = text;
            };
            const savedQuantity = @js($product->exists ? (string) $product->quantity : null);

            const render = () => {
                const category = form.elements.category_id;
                const quantity = savedQuantity ?? field('quantity');
                const units = Number(quantity);
                const status = quantity === '' ? null : (units <= 0 ? 'out_of_stock' : (units <= Number(field('low_stock_threshold')) ? 'low_stock' : 'available'));

                show('name', field('product_name') || 'Product name');
                show('code', field('product_code') || 'Code');
                show('category', category.value ? category.selectedOptions[0].textContent : 'Category');
                show('price', '₱' + Number(field('price')).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                show('stock', quantity === '' ? 'No stock yet' : `${units} in stock`);
                form.querySelectorAll('[data-preview-status]').forEach((badge) => {
                    badge.classList.toggle('hidden!', badge.dataset.previewStatus !== status);
                });
            };

            form.addEventListener('input', render);
            form.addEventListener('change', render);
            window.addEventListener('pageshow', render);
            render();
        })();
    </script>
@endpush

@push('overlays')
    <x-phone-submit-bar label="Save" button="[data-primary-save]" />
@endpush
