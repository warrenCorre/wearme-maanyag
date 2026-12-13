@extends('layouts.app')

@php($isOwner = auth()->user()->role === 'store_owner')
@php($isOnline = old('sale_type') === 'online')
@php($oldItems = collect(old('items', [])))
@php($fieldClass = 'w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100')

@section('title', ($isOwner ? 'New Sale' : 'Sales Transaction').' - Wear Me Maanyag')
@section('page_title', $isOwner ? 'New Sale' : 'Sales Transaction')
@section('page_description', 'Record a paid sale. Stock is checked and deducted automatically.')

@section('header_actions')
    @if ($isOwner)
        <x-button variant="outline" icon="arrow-left" :href="route('sales')">Back to sales</x-button>
    @endif
@endsection

@section('content')
    @if ($products->isEmpty())
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900" role="alert">There are no active products with available stock. Add or restore a product before recording a sale.</div>
    @endif

    <form class="space-y-6" method="POST" action="{{ route('sales.store') }}" id="sale-form">
        @csrf
        <input type="hidden" name="payment_status" value="paid">

        <section class="rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6">
            <fieldset class="flex flex-wrap items-center gap-3">
                <legend class="sr-only">Sales type</legend>
                <span class="text-xs font-bold uppercase tracking-wide text-slate-500" aria-hidden="true">Sales type:</span>
                @foreach (['walk_in' => 'Walk-In Sales', 'online' => 'Online Sales'] as $value => $label)
                    <label class="inline-flex h-10 cursor-pointer items-center rounded-full border border-rose-200 bg-white px-5 text-sm font-bold text-slate-700 transition hover:border-rose-300 has-[:checked]:border-rose-600 has-[:checked]:bg-rose-600 has-[:checked]:text-white has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-rose-100">
                        <input class="sr-only" type="radio" name="sale_type" value="{{ $value }}" @checked($value === 'online' ? $isOnline : ! $isOnline)>
                        {{ $label }}
                    </label>
                @endforeach
            </fieldset>

            <div id="online-fields" class="mt-6 space-y-6 border-t border-rose-100 pt-6 {{ $isOnline ? '' : 'hidden' }}">
                <fieldset>
                    <legend class="text-sm font-bold text-slate-700">Source of transaction</legend>
                    <div class="mt-3 grid gap-3 sm:grid-cols-3">
                        @foreach (['Facebook', 'TikTok', 'Messenger'] as $platform)
                            <label class="flex min-h-12 cursor-pointer items-center justify-between gap-3 rounded-xl border border-rose-200 bg-white px-4 text-sm font-bold text-slate-700 transition hover:border-rose-300 has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50 has-[:checked]:text-rose-700 has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-rose-100">
                                {{ $platform }}
                                <input class="h-4 w-4 accent-rose-600" type="radio" name="online_platform" value="{{ $platform }}" data-online-input @checked(old('online_platform') === $platform) @required($isOnline) @disabled(! $isOnline)>
                            </label>
                        @endforeach
                    </div>
                    @error('online_platform')
                        <p class="mt-2 text-xs font-semibold text-rose-700">{{ $message }}</p>
                    @enderror
                </fieldset>

                <div>
                    <h2 class="text-sm font-bold text-slate-700">Customer details</h2>
                    <p class="mt-1 text-xs font-medium text-slate-500">Needed to ship the order. Tell the customer: we keep these only to deliver this order, and only the store owner sees them.</p>
                    <div class="mt-3 grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="sr-only" for="customer_name">Customer name</label>
                            <input class="{{ $fieldClass }}" id="customer_name" name="customer_name" type="text" maxlength="150" placeholder="Customer name" value="{{ old('customer_name') }}" data-online-input @required($isOnline) @disabled(! $isOnline)>
                        </div>
                        <div>
                            <label class="sr-only" for="customer_contact">Contact number</label>
                            <input class="{{ $fieldClass }}" id="customer_contact" name="customer_contact" type="text" maxlength="20" placeholder="Contact number" value="{{ old('customer_contact') }}" data-online-input @required($isOnline) @disabled(! $isOnline)>
                        </div>
                        <div class="md:col-span-2">
                            <label class="sr-only" for="delivery_address">Delivery address</label>
                            <input class="{{ $fieldClass }}" id="delivery_address" name="delivery_address" type="text" maxlength="255" placeholder="Delivery address" value="{{ old('delivery_address') }}" data-online-input @required($isOnline) @disabled(! $isOnline)>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6" aria-labelledby="select-products-heading">
                <h2 class="text-lg font-bold" id="select-products-heading">Select products</h2>

                <div class="mt-4 flex flex-wrap gap-3">
                    <div class="min-w-48 flex-1">
                        <label class="sr-only" for="product-search">Search products</label>
                        <input class="{{ $fieldClass }} py-2.5" id="product-search" type="search" placeholder="Search products..." autocomplete="off">
                    </div>
                    <div class="w-full sm:w-52">
                        <label class="sr-only" for="product-category">Category</label>
                        <select class="{{ $fieldClass }} py-2.5" id="product-category">
                            <option value="">All categories</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->category_name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                @if ($errors->has('items') || $errors->has('items.*'))
                    <div class="mt-3 space-y-1 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700" role="alert">
                        @foreach (array_merge($errors->get('items'), collect($errors->get('items.*'))->flatten()->all()) as $message)
                            <p>{{ $message }}</p>
                        @endforeach
                    </div>
                @endif

                <div class="mt-4 max-h-[28rem] overflow-y-auto rounded-2xl border border-rose-100">
                    <table class="w-full text-left text-sm">
                        <thead class="sticky top-0 z-10 bg-rose-50 text-xs font-bold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3" scope="col">Product</th>
                                <th class="px-3 py-3 text-right" scope="col">Price</th>
                                <th class="px-3 py-3 text-right" scope="col">Stock</th>
                                <th class="px-4 py-3 text-center" scope="col">Quantity</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rose-100" id="sale-products">
                            @foreach ($products as $product)
                                @php($quantity = (int) data_get($oldItems->get($product->id), 'quantity', 0))
                                <tr class="transition data-[selected]:bg-rose-50/60" data-sale-product data-product-id="{{ $product->id }}" data-price="{{ $product->price }}" data-stock="{{ $product->quantity }}" data-category="{{ $product->category_id }}" data-name="{{ mb_strtolower($product->product_name.' '.$product->product_code) }}" data-label="{{ $product->product_name }}">
                                    <td class="px-4 py-3">
                                        <p class="font-bold text-slate-900">{{ $product->product_name }}</p>
                                        <p class="text-xs font-medium text-slate-500">{{ $product->category->category_name }} · {{ $product->product_code }}</p>
                                    </td>
                                    <td class="px-3 py-3 text-right font-semibold tabular-nums text-slate-700">₱{{ number_format((float) $product->price, 2) }}</td>
                                    <td class="px-3 py-3 text-right font-semibold tabular-nums text-slate-700">{{ $product->quantity }}</td>
                                    <td class="px-4 py-3">
                                        <input type="hidden" name="items[{{ $product->id }}][product_id]" value="{{ $product->id }}" data-product-input @disabled($quantity < 1)>
                                        <div class="flex items-center justify-center gap-1.5">
                                            <button class="flex h-8 w-8 items-center justify-center rounded-full border border-rose-200 bg-white text-base font-bold text-rose-700 transition hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-40" type="button" data-step="-1" aria-label="Remove one {{ $product->product_name }}">−</button>
                                            <label class="sr-only" for="quantity_{{ $product->id }}">Quantity of {{ $product->product_name }}</label>
                                            <input class="h-8 w-14 rounded-lg border border-rose-200 bg-white px-1 text-center text-sm font-bold tabular-nums text-slate-900 outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100" id="quantity_{{ $product->id }}" name="items[{{ $product->id }}][quantity]" type="number" inputmode="numeric" min="0" max="{{ $product->quantity }}" value="{{ $quantity }}" data-quantity-input>
                                            <button class="flex h-8 w-8 items-center justify-center rounded-full border border-rose-600 bg-rose-600 text-base font-bold text-white transition hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-40" type="button" data-step="1" aria-label="Add one {{ $product->product_name }}">+</button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="hidden px-4 py-6 text-center text-sm font-medium text-slate-500" data-no-match>No products match your search.</p>
                </div>
            </section>

            <aside class="rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6 lg:sticky lg:top-6" aria-labelledby="summary-heading">
                <h2 class="text-lg font-bold" id="summary-heading">Transaction summary</h2>

                <ul class="mt-4 space-y-2 text-sm" data-summary-lines aria-live="polite"></ul>
                <p class="mt-4 text-sm font-medium text-slate-500" data-summary-empty>No products added yet. Use + to add items.</p>

                <div class="mt-4 flex items-baseline justify-between border-t border-rose-100 pt-4">
                    <span class="text-sm font-bold text-slate-700">Total <span class="font-medium text-slate-500" data-summary-count>(0 items)</span></span>
                    <span class="font-display text-2xl font-extrabold tabular-nums text-rose-700" data-summary-total aria-live="polite">₱0.00</span>
                </div>

                <x-button class="mt-5 w-full" type="submit" size="lg" icon="check" data-record-sale :disabled="true">Record transaction</x-button>
                <p class="mt-2 text-xs font-medium text-slate-500">Prices and the total are checked again against the database when you record.</p>

                <div class="mt-5 border-t border-rose-100 pt-4" @if ($recordedSale) data-recorded-sale @endif>
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">After recording</p>
                    @if ($recordedSale)
                        <div class="mt-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3">
                            <p class="text-sm font-bold text-emerald-800">Sale {{ $recordedSale->transaction_no }} recorded</p>
                            <p class="mt-0.5 font-display text-xl font-extrabold tabular-nums text-emerald-900">₱{{ number_format((float) $recordedSale->total_amount, 2) }}</p>
                        </div>
                        <div class="mt-3 grid gap-2">
                            <x-button size="sm" icon="printer" :href="route('receipts.index', $recordedSale)">Print receipt</x-button>
                            <x-button size="sm" variant="outline" icon="download" :href="route('receipts.download', $recordedSale)">Download receipt</x-button>
                        </div>
                    @else
                        <div class="mt-3 grid gap-2">
                            <x-button size="sm" variant="outline" icon="printer" :disabled="true">Print receipt</x-button>
                            <x-button size="sm" variant="outline" icon="download" :disabled="true">Download receipt</x-button>
                        </div>
                        <p class="mt-2 text-xs font-medium text-slate-500">Available once the sale is recorded.</p>
                    @endif
                </div>
            </aside>
        </div>
    </form>

    <script>
        (() => {
            const rows = Array.from(document.querySelectorAll('[data-sale-product]'));
            const summaryLines = document.querySelector('[data-summary-lines]');
            const summaryEmpty = document.querySelector('[data-summary-empty]');
            const summaryTotal = document.querySelector('[data-summary-total]');
            const summaryCount = document.querySelector('[data-summary-count]');
            const recordButton = document.querySelector('[data-record-sale]');
            const noMatch = document.querySelector('[data-no-match]');
            const formatMoney = (value) => '₱' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            const quantityOf = (row) => Math.max(0, parseInt(row.querySelector('[data-quantity-input]').value, 10) || 0);

            function setQuantity(row, quantity) {
                const stock = parseInt(row.dataset.stock, 10) || 0;
                const clamped = Math.min(Math.max(0, quantity), stock);
                const input = row.querySelector('[data-quantity-input]');
                input.value = clamped;
                row.querySelector('[data-product-input]').disabled = clamped < 1;
                row.querySelector('[data-step="-1"]').disabled = clamped < 1;
                row.querySelector('[data-step="1"]').disabled = clamped >= stock;
                row.toggleAttribute('data-selected', clamped > 0);
            }

            function refreshSummary() {
                let total = 0;
                let units = 0;
                summaryLines.replaceChildren();

                rows.forEach((row) => {
                    const quantity = quantityOf(row);
                    if (quantity < 1) {
                        return;
                    }
                    const lineTotal = (parseFloat(row.dataset.price) || 0) * quantity;
                    total += lineTotal;
                    units += quantity;

                    const line = document.createElement('li');
                    line.className = 'flex items-baseline justify-between gap-3';
                    const name = document.createElement('span');
                    name.className = 'font-semibold text-slate-700';
                    name.textContent = `${row.dataset.label} ×${quantity}`;
                    const amount = document.createElement('span');
                    amount.className = 'shrink-0 font-bold tabular-nums text-slate-900';
                    amount.textContent = formatMoney(lineTotal);
                    line.append(name, amount);
                    summaryLines.append(line);
                });

                summaryEmpty.hidden = units > 0;
                summaryTotal.textContent = formatMoney(total);
                summaryCount.textContent = units === 1 ? '(1 item)' : `(${units} items)`;
                recordButton.disabled = units < 1;
            }

            rows.forEach((row) => {
                setQuantity(row, quantityOf(row));
                row.querySelectorAll('[data-step]').forEach((button) => {
                    button.addEventListener('click', () => {
                        setQuantity(row, quantityOf(row) + parseInt(button.dataset.step, 10));
                        refreshSummary();
                    });
                });
                const input = row.querySelector('[data-quantity-input]');
                input.addEventListener('input', refreshSummary);
                input.addEventListener('change', () => {
                    setQuantity(row, quantityOf(row));
                    refreshSummary();
                });
            });

            // Only rows with a quantity are submitted, so the server never sees empty lines.
            document.getElementById('sale-form').addEventListener('submit', () => {
                rows.forEach((row) => {
                    setQuantity(row, quantityOf(row));
                    row.querySelector('[data-quantity-input]').disabled = quantityOf(row) < 1;
                });
            });

            // Coming back to this page from the browser history: make every row editable again.
            window.addEventListener('pageshow', () => {
                rows.forEach((row) => {
                    row.querySelector('[data-quantity-input]').disabled = false;
                });
            });

            refreshSummary();

            const onlineFields = document.getElementById('online-fields');
            document.querySelectorAll('input[name="sale_type"]').forEach((radio) => {
                radio.addEventListener('change', () => {
                    const isOnline = radio.value === 'online' && radio.checked;
                    onlineFields.classList.toggle('hidden', !isOnline);
                    onlineFields.querySelectorAll('[data-online-input]').forEach((input) => {
                        input.required = isOnline;
                        input.disabled = !isOnline;
                        if (!isOnline && input.type === 'radio') {
                            input.checked = false;
                        }
                    });
                });
            });

            const productSearch = document.getElementById('product-search');
            const productCategory = document.getElementById('product-category');

            // Hide rows that do not match; a row already in the sale stays visible.
            function filterProducts() {
                const term = (productSearch?.value ?? '').trim().toLowerCase();
                const category = productCategory?.value ?? '';
                let visible = 0;
                rows.forEach((row) => {
                    const matches = (term === '' || row.dataset.name.includes(term)) && (category === '' || row.dataset.category === category);
                    const show = matches || quantityOf(row) > 0;
                    row.hidden = !show;
                    visible += show ? 1 : 0;
                });
                noMatch.classList.toggle('hidden', visible > 0 || rows.length === 0);
            }

            productSearch?.addEventListener('input', filterProducts);
            productCategory?.addEventListener('change', filterProducts);
        })();
    </script>
@endsection
