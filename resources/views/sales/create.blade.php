@extends('layouts.app')

@php($isOwner = auth()->user()->role === 'store_owner')
@php($isOnline = old('sale_type') === 'online')

@section('title', ($isOwner ? 'New Sale' : 'Sales Transaction').' - Wear Me Maanyag')
@section('page_title', $isOwner ? 'New Sale' : 'Sales Transaction')
@section('page_description', 'Record a paid sale. Stock is checked and deducted automatically.')

@section('header_actions')
    @if ($isOwner)
        <x-button variant="outline" icon="arrow-left" :href="route('sales')">Back to sales</x-button>
    @endif
@endsection

@section('content')
    @if ($recordedSale)
        <section class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-emerald-200 bg-emerald-50 p-5 shadow-card sm:p-6" data-recorded-sale>
            <div>
                <p class="text-sm font-bold text-emerald-800">Sale {{ $recordedSale->transaction_no }} recorded</p>
                <p class="mt-1 font-display text-2xl font-extrabold tabular-nums text-emerald-900">₱{{ number_format((float) $recordedSale->total_amount, 2) }}</p>
                <p class="mt-1 text-xs font-medium text-emerald-800">After recording: print or download the customer's receipt.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <x-button icon="receipt" :href="route('receipts.index', $recordedSale)">Print receipt</x-button>
                <x-button variant="outline" :href="route('receipts.download', $recordedSale)">Download receipt</x-button>
            </div>
        </section>
    @endif

    @if ($products->isEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900" role="alert">There are no active products with available stock. Add or restore a product before recording a sale.</div>
    @endif

    <form class="space-y-6" method="POST" action="{{ route('sales.store') }}">
        @csrf
        <input type="hidden" name="payment_status" value="paid">

        <section class="rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6">
            <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="receipt" /></div>
                <div>
                    <h2 class="text-lg font-bold">Sale details</h2>
                    <p class="text-xs font-medium text-slate-500">For online orders, pick the platform the customer used.</p>
                </div>
            </div>

            <div class="mt-6 grid gap-5 md:grid-cols-2">
                <fieldset>
                    <legend class="text-sm font-bold text-slate-700">Sale Type</legend>
                    <div class="mt-2 flex gap-3">
                        <label class="flex min-h-12 flex-1 cursor-pointer items-center gap-2 rounded-xl border border-rose-200 bg-white px-4 text-sm font-bold text-slate-700 transition hover:border-rose-300 has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50 has-[:checked]:text-rose-700 has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-rose-100">
                            <input class="accent-rose-600" type="radio" name="sale_type" value="walk_in" @checked(! $isOnline)>
                            Walk-in
                        </label>
                        <label class="flex min-h-12 flex-1 cursor-pointer items-center gap-2 rounded-xl border border-rose-200 bg-white px-4 text-sm font-bold text-slate-700 transition hover:border-rose-300 has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50 has-[:checked]:text-rose-700 has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-rose-100">
                            <input class="accent-rose-600" type="radio" name="sale_type" value="online" @checked($isOnline)>
                            Online
                        </label>
                    </div>
                </fieldset>

                <div id="online-platform-field" class="{{ $isOnline ? '' : 'hidden' }}">
                    <label class="text-sm font-bold text-slate-700" for="online_platform">Online Platform</label>
                    <select class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="online_platform" name="online_platform" @required($isOnline)>
                        <option value="">Select a platform</option>
                        @foreach (['TikTok', 'Facebook', 'Messenger'] as $platform)
                            <option value="{{ $platform }}" @selected(old('online_platform') === $platform)>{{ $platform }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div id="online-customer-fields" class="mt-6 border-t border-rose-100 pt-5 {{ $isOnline ? '' : 'hidden' }}">
                <h3 class="text-sm font-bold text-slate-700">Customer details</h3>
                <p class="mt-1 text-xs font-medium text-slate-500">Needed to ship the order. Tell the customer: we keep these only to deliver this order, and only the store owner sees them.</p>
                <div class="mt-4 grid gap-5 md:grid-cols-2">
                    <div>
                        <label class="text-sm font-bold text-slate-700" for="customer_name">Customer Name</label>
                        <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="customer_name" name="customer_name" type="text" maxlength="150" value="{{ old('customer_name') }}" data-online-input @required($isOnline) @disabled(! $isOnline)>
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700" for="customer_contact">Contact Number</label>
                        <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="customer_contact" name="customer_contact" type="text" maxlength="20" value="{{ old('customer_contact') }}" data-online-input @required($isOnline) @disabled(! $isOnline)>
                    </div>
                    <div class="md:col-span-2">
                        <label class="text-sm font-bold text-slate-700" for="delivery_address">Delivery Address</label>
                        <textarea class="min-h-20 mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="delivery_address" name="delivery_address" maxlength="255" data-online-input @required($isOnline) @disabled(! $isOnline)>{{ old('delivery_address') }}</textarea>
                    </div>
                </div>
            </div>
        </section>

        <section class="rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-rose-100 pb-4">
                <div>
                    <h2 class="mt-1 text-lg font-bold">Products in this sale</h2>
                </div>
                <x-button id="add-item" size="sm" variant="outline" icon="plus" :disabled="$products->isEmpty()">Add item</x-button>
            </div>

            <div class="mt-4 flex flex-wrap gap-3">
                <div class="min-w-56 flex-1">
                    <label class="sr-only" for="product-search">Search products</label>
                    <input class="w-full rounded-xl border border-rose-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="product-search" type="search" placeholder="Search products..." autocomplete="off">
                </div>
                <div class="w-56">
                    <label class="sr-only" for="product-category">Category</label>
                    <select class="w-full rounded-xl border border-rose-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="product-category">
                        <option value="">All categories</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->category_name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="mt-5 space-y-3" id="sale-items">
                <div class="grid gap-3 rounded-2xl border border-rose-100 bg-rose-50/40 p-4 md:grid-cols-[minmax(0,1fr)_150px_130px_auto]" data-sale-item>
                    <div>
                        <label class="text-xs font-bold text-slate-500" for="product_0">Product</label>
                        <select class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="product_0" name="items[0][product_id]" required {{ $products->isEmpty() ? 'disabled' : '' }}>
                            <option value="">Select a product</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" data-price="{{ $product->price }}" data-stock="{{ $product->quantity }}" data-category="{{ $product->category_id }}" data-name="{{ mb_strtolower($product->product_name.' '.$product->product_code) }}">{{ $product->product_name }} — {{ $product->category->category_name }} ({{ $product->quantity }} available)</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="text-xs font-bold text-slate-500" for="quantity_0">Quantity</label>
                        <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="quantity_0" name="items[0][quantity]" type="number" min="1" value="1" required {{ $products->isEmpty() ? 'disabled' : '' }}>
                        <p class="mt-1.5 hidden text-xs font-semibold text-rose-700" data-stock-warning role="status"></p>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-slate-500">Line total</p>
                        <p class="mt-2 flex min-h-12 items-center font-display text-base font-extrabold tabular-nums text-slate-900" data-line-total aria-live="polite">—</p>
                    </div>
                    <button class="self-end rounded-full bg-rose-50 px-4 py-3 text-xs font-bold text-rose-700 transition hover:bg-rose-100" data-remove-item type="button" hidden>Remove</button>
                </div>
            </div>

            <p class="mt-4 text-xs font-medium text-slate-500">Totals shown here are a preview. The server recalculates each product price and total from the database at submission time.</p>
        </section>

        <div class="sticky bottom-4 z-10 flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-rose-100 bg-white/95 p-4 shadow-lift backdrop-blur">
            <div>
                <p class="text-xs font-medium text-slate-500" data-summary-count>0 items</p>
                <p class="font-display text-2xl font-extrabold tabular-nums text-rose-700" data-summary-total>₱0.00</p>
            </div>
            <x-button type="submit" size="lg" icon="check" :disabled="$products->isEmpty()">Record paid sale</x-button>
        </div>
    </form>

    <script>
        const saleItems = document.getElementById('sale-items');
        const addItemButton = document.getElementById('add-item');
        let itemIndex = 1;

        const summaryTotal = document.querySelector('[data-summary-total]');
        const summaryCount = document.querySelector('[data-summary-count]');
        const formatMoney = (value) => '₱' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function refreshSummary() {
            let total = 0;
            let units = 0;

            saleItems.querySelectorAll('[data-sale-item]').forEach((row) => {
                const option = row.querySelector('select').selectedOptions[0];
                const quantityInput = row.querySelector('input[type="number"]');
                const quantity = Math.max(0, parseInt(quantityInput.value, 10) || 0);
                const warning = row.querySelector('[data-stock-warning]');
                const lineTotal = row.querySelector('[data-line-total]');
                const hasProduct = option && option.value !== '';
                const price = hasProduct ? parseFloat(option.dataset.price) || 0 : 0;
                const stock = hasProduct ? parseInt(option.dataset.stock, 10) || 0 : 0;

                if (hasProduct) {
                    quantityInput.max = stock;
                    total += price * quantity;
                    units += quantity;
                } else {
                    quantityInput.removeAttribute('max');
                }

                lineTotal.textContent = hasProduct ? formatMoney(price * quantity) : '—';

                const overStock = hasProduct && quantity > stock;
                warning.classList.toggle('hidden', !overStock);
                warning.textContent = overStock ? `Only ${stock} in stock.` : '';
            });

            summaryTotal.textContent = formatMoney(total);
            summaryCount.textContent = units === 1 ? '1 item' : `${units} items`;
        }

        saleItems.addEventListener('input', refreshSummary);
        saleItems.addEventListener('change', refreshSummary);

        function updateRemoveButtons() {
            const rows = saleItems.querySelectorAll('[data-sale-item]');
            rows.forEach((row) => {
                row.querySelector('[data-remove-item]').hidden = rows.length === 1;
            });
        }

        addItemButton?.addEventListener('click', () => {
            const firstRow = saleItems.querySelector('[data-sale-item]');
            const newRow = firstRow.cloneNode(true);

            newRow.innerHTML = newRow.innerHTML.replaceAll('[0]', `[${itemIndex}]`).replaceAll('product_0', `product_${itemIndex}`).replaceAll('quantity_0', `quantity_${itemIndex}`);
            newRow.querySelector('select').value = '';
            newRow.querySelector('input').value = 1;
            newRow.querySelector('[data-remove-item]').hidden = false;
            saleItems.appendChild(newRow);
            itemIndex += 1;
            updateRemoveButtons();
            refreshSummary();
            newRow.querySelector('select').focus();
        });

        saleItems.addEventListener('click', (event) => {
            const removeButton = event.target.closest('[data-remove-item]');
            if (removeButton) {
                removeButton.closest('[data-sale-item]').remove();
                updateRemoveButtons();
                refreshSummary();
            }
        });

        refreshSummary();

        const platformField = document.getElementById('online-platform-field');
        const platformSelect = document.getElementById('online_platform');
        const customerFields = document.getElementById('online-customer-fields');

        document.querySelectorAll('input[name="sale_type"]').forEach((radio) => {
            radio.addEventListener('change', () => {
                const isOnline = radio.value === 'online' && radio.checked;
                platformField.classList.toggle('hidden', !isOnline);
                customerFields.classList.toggle('hidden', !isOnline);
                platformSelect.required = isOnline;
                if (!isOnline) platformSelect.value = '';
                customerFields.querySelectorAll('[data-online-input]').forEach((input) => {
                    input.required = isOnline;
                    input.disabled = !isOnline;
                });
            });
        });

        const productSearch = document.getElementById('product-search');
        const productCategory = document.getElementById('product-category');

        // Narrow every product dropdown to matching items; a product already chosen in a row stays visible there.
        function filterProducts() {
            const term = (productSearch?.value ?? '').trim().toLowerCase();
            const category = productCategory?.value ?? '';

            saleItems.querySelectorAll('select').forEach((select) => {
                Array.from(select.options).forEach((option) => {
                    if (option.value === '' || option.selected) {
                        option.hidden = false;
                        return;
                    }
                    const matchesTerm = term === '' || (option.dataset.name ?? '').includes(term);
                    const matchesCategory = category === '' || option.dataset.category === category;
                    option.hidden = !(matchesTerm && matchesCategory);
                });
            });
        }

        productSearch?.addEventListener('input', filterProducts);
        productCategory?.addEventListener('change', filterProducts);
        addItemButton?.addEventListener('click', filterProducts);
    </script>
@endsection
