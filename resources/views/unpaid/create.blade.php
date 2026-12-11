@extends('layouts.app')

@section('title', 'Record Unpaid Sale - Wear Me Maanyag')
@section('page_title', 'Record Unpaid Sale')
@section('page_description', 'Record a sale the customer will finish paying later.')

@section('header_actions')
    <a class="rounded-full border border-rose-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" href="{{ route('unpaid.index') }}">Back to Unpaid</a>
@endsection

@section('content')
    @if ($products->isEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900" role="alert">There are no active products with available stock. Add or restore a product before recording an unpaid item.</div>
    @endif

    <form class="space-y-6" method="POST" action="{{ route('unpaid.store') }}">
        @csrf

        <section class="rounded-3xl border border-rose-100 bg-white p-6 shadow-card">
            <div class="border-b border-rose-100 pb-4">
                <p class="text-sm font-bold text-rose-600">Transaction details</p>
                <h2 class="mt-1 text-xl font-bold">Sale and Items</h2>
            </div>

            <div class="mt-6 grid gap-5 md:grid-cols-2">
                <fieldset>
                    <legend class="text-sm font-bold text-slate-700">Sales Type</legend>
                    <div class="mt-2 flex gap-3">
                        @foreach (['walk_in' => 'Walk-In', 'online' => 'Online'] as $value => $label)
                            <label class="flex min-h-12 flex-1 cursor-pointer items-center gap-2 rounded-xl border border-rose-200 bg-white px-4 text-sm font-bold text-slate-700 transition hover:border-rose-300 has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50 has-[:checked]:text-rose-700 has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-rose-100">
                                <input class="accent-rose-600" type="radio" name="sale_type" value="{{ $value }}" @checked(old('sale_type', 'walk_in') === $value) required>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div id="online-platform-field" class="{{ old('sale_type') === 'online' ? '' : 'hidden' }}">
                    <label class="text-sm font-bold text-slate-700" for="online_platform">Online Platform</label>
                    <select class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="online_platform" name="online_platform">
                        <option value="">Select a platform</option>
                        @foreach (['TikTok', 'Facebook', 'Messenger'] as $platform)
                            <option value="{{ $platform }}" @selected(old('online_platform') === $platform)>{{ $platform }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-2">
                    <div class="flex items-end justify-between gap-4">
                        <div>
                            <label class="text-sm font-bold text-slate-700">Items</label>
                            <p class="mt-1 text-xs font-medium text-slate-500">
                                Select one or more products included in this unpaid transaction.
                            </p>
                        </div>

                        <button
                            type="button"
                            id="add-product"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-rose-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-900 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                            {{ $products->isEmpty() ? 'disabled' : '' }}
                        >
                            <span class="mr-2 text-lg leading-none">+</span>
                            Add Product
                        </button>
                    </div>

                    <div
                        id="product-list"
                        class="mt-4 space-y-3"
                        data-product-count="0"
                    ></div>

                    <template id="product-row-template">
                        <div
                            class="product-row rounded-2xl border border-slate-200 bg-slate-50 p-4"
                        >
                            <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_180px_auto] md:items-end">
                                <div>
                                    <label class="text-sm font-bold text-slate-700">
                                        Product
                                    </label>

                                    <select
                                        class="product-select mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100"
                                        name="products[__INDEX__][product_id]"
                                        required
                                    >
                                        <option value="">Select a product</option>

                                        @foreach ($products as $product)
                                            <option
                                                value="{{ $product->id }}"
                                                data-stock="{{ $product->quantity }}"
                                                data-price="{{ number_format((float) $product->price, 2, '.', '') }}"
                                            >
                                                {{ $product->product_name }}
                                                — {{ $product->category->category_name }}
                                                ({{ $product->quantity }} available,
                                                ₱{{ number_format((float) $product->price, 2) }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label class="text-sm font-bold text-slate-700">
                                        Quantity
                                    </label>

                                    <input
                                        class="product-quantity mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100"
                                        name="products[__INDEX__][quantity]"
                                        type="number"
                                        min="1"
                                        value="1"
                                        required
                                    >
                                    <p class="product-stock mt-1 text-xs font-medium text-slate-500"></p>
                                    <p class="product-line-total mt-0.5 text-xs font-bold text-rose-700"></p>
                                </div>

                                <button
                                    type="button"
                                    class="remove-product inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-600 transition hover:border-rose-500 hover:bg-rose-50 hover:text-rose-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2"
                                    aria-label="Remove product"
                                >
                                    Remove
                                </button>
                            </div>
                        </div>
                    </template>

                    @error('products')
                        <p class="mt-2 text-sm font-bold text-rose-600">{{ $message }}</p>
                    @enderror

                    @error('products.*.product_id')
                        <p class="mt-2 text-sm font-bold text-rose-600">{{ $message }}</p>
                    @enderror

                    @error('products.*.quantity')
                        <p class="mt-2 text-sm font-bold text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="text-sm font-bold text-slate-700" for="amount_paid">Initial Amount Paid</label>
                    <div class="relative mt-2">
                        <span class="absolute left-4 top-3 text-sm font-bold text-rose-600">₱</span>
                        <input class="w-full rounded-xl border border-rose-200 bg-white py-3 pl-9 pr-4 text-sm text-slate-900 shadow-sm outline-none transition hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="amount_paid" name="amount_paid" type="number" min="0" step="0.01" value="{{ old('amount_paid', '0.00') }}" required {{ $products->isEmpty() ? 'disabled' : '' }}>
                    </div>
                    <p class="mt-1 text-xs font-medium text-slate-500">This is the initial payment for the whole sale; it must remain below the sale total.</p>
                </div>
            </div>
        </section>

        <section class="rounded-3xl border border-rose-100 bg-white p-6 shadow-card">
            <div class="border-b border-rose-100 pb-4">
                <p class="text-sm font-bold text-rose-600">Customer details</p>
                <h2 class="mt-1 text-xl font-bold">Follow-up Information</h2>
            </div>

            <div class="mt-6 grid gap-5 md:grid-cols-2">
                <div>
                    <label class="text-sm font-bold text-slate-700" for="customer_name">Customer Name</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="customer_name" name="customer_name" type="text" maxlength="150" value="{{ old('customer_name') }}" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="customer_contact">Customer Contact</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="customer_contact" name="customer_contact" type="text" maxlength="20" value="{{ old('customer_contact') }}" required>
                </div>
                <div class="md:col-span-2">
                    <label class="text-sm font-bold text-slate-700" for="delivery_address">Delivery Address (optional)</label>
                    <textarea class="mt-2 min-h-24 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="delivery_address" name="delivery_address" maxlength="255">{{ old('delivery_address') }}</textarea>
                </div>
            </div>
        </section>

        <div class="sticky bottom-4 z-10 flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-rose-100 bg-white/95 p-4 shadow-lift backdrop-blur">
            <dl class="flex flex-wrap items-center gap-x-8 gap-y-2">
                <div>
                    <dt class="text-xs font-medium text-slate-500">Sale total</dt>
                    <dd class="font-display text-xl font-extrabold tabular-nums text-slate-900" data-summary-total>₱0.00</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Paid now</dt>
                    <dd class="font-display text-xl font-extrabold tabular-nums text-emerald-700" data-summary-paid>₱0.00</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Balance to collect</dt>
                    <dd class="font-display text-xl font-extrabold tabular-nums text-rose-700" data-summary-balance>₱0.00</dd>
                </div>
            </dl>
            <div class="flex flex-col items-end gap-1">
                <p class="hidden text-xs font-bold text-rose-700" data-summary-warning role="alert">Initial payment must stay below the sale total.</p>
                <button class="inline-flex min-h-12 items-center rounded-full border border-rose-600 bg-rose-600 px-7 text-sm font-bold text-white shadow-card transition hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-50" type="submit" {{ $products->isEmpty() ? 'disabled' : '' }}>Record Unpaid Sale</button>
            </div>
        </div>
    </form>

    <script>
        const saleTypeRadios = document.querySelectorAll('input[name="sale_type"]');
        const platformField = document.getElementById('online-platform-field');
        const platformSelect = document.getElementById('online_platform');

        const productList = document.getElementById('product-list');
        const productTemplate = document.getElementById('product-row-template');
        const addProductButton = document.getElementById('add-product');

        let productIndex = 0;

        const amountPaidInput = document.getElementById('amount_paid');
        const summaryTotal = document.querySelector('[data-summary-total]');
        const summaryPaid = document.querySelector('[data-summary-paid]');
        const summaryBalance = document.querySelector('[data-summary-balance]');
        const summaryWarning = document.querySelector('[data-summary-warning]');
        const formatMoney = (value) => '₱' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function refreshSummary() {
            let total = 0;

            productList.querySelectorAll('.product-row').forEach((row) => {
                const option = row.querySelector('.product-select').selectedOptions[0];
                const quantity = Math.max(0, parseInt(row.querySelector('.product-quantity').value, 10) || 0);
                const lineTotal = row.querySelector('.product-line-total');
                const price = option && option.value !== '' ? parseFloat(option.dataset.price) || 0 : 0;
                const line = price * quantity;

                total += line;
                lineTotal.textContent = price > 0 ? `${quantity} × ${formatMoney(price)} = ${formatMoney(line)}` : '';
            });

            const paid = Math.max(0, parseFloat(amountPaidInput?.value) || 0);

            summaryTotal.textContent = formatMoney(total);
            summaryPaid.textContent = formatMoney(paid);
            summaryBalance.textContent = formatMoney(Math.max(0, total - paid));
            summaryWarning.classList.toggle('hidden', !(total > 0 && paid >= total));
        }

        amountPaidInput?.addEventListener('input', refreshSummary);

        const syncSaleType = () => {
            const isOnline = document.querySelector('input[name="sale_type"]:checked')?.value === 'online';

            platformField.classList.toggle('hidden', !isOnline);
            platformSelect.required = isOnline;

            if (!isOnline) {
                platformSelect.value = '';
            }
        };

        saleTypeRadios.forEach((radio) => radio.addEventListener('change', syncSaleType));
        syncSaleType();

        function updateProductStockMessage(row) {
            const select = row.querySelector('.product-select');
            const quantity = row.querySelector('.product-quantity');
            const stockMessage = row.querySelector('.product-stock');

            const selectedOption = select.options[select.selectedIndex];

            if (!selectedOption?.value) {
                quantity.removeAttribute('max');
                stockMessage.textContent = '';
                refreshSummary();
                return;
            }

            const stock = Number(selectedOption.dataset.stock || 0);

            quantity.max = stock;
            stockMessage.textContent = `${stock} available in stock.`;

            if (Number(quantity.value) > stock) {
                quantity.value = stock > 0 ? stock : 1;
            }

            refreshSummary();
        }

        function attachProductRowEvents(row) {
            const select = row.querySelector('.product-select');
            const removeButton = row.querySelector('.remove-product');

            select.addEventListener('change', () => {
                updateProductStockMessage(row);

                document.querySelectorAll('.product-select').forEach((otherSelect) => {
                    if (otherSelect === select) {
                        return;
                    }

                    const selectedValue = select.value;

                    [...otherSelect.options].forEach((option) => {
                        option.disabled = selectedValue !== ''
                            && option.value === selectedValue;
                    });
                });
            });

            row.querySelector('.product-quantity').addEventListener('input', () => {
                updateProductStockMessage(row);
            });

            removeButton.addEventListener('click', () => {
                const rows = productList.querySelectorAll('.product-row');

                if (rows.length === 1) {
                    return;
                }

                row.remove();
                refreshSummary();
            });
        }

        function addProductRow() {
            const fragment = productTemplate.content.cloneNode(true);
            const row = fragment.querySelector('.product-row');

            row.innerHTML = row.innerHTML.replaceAll(
                '__INDEX__',
                productIndex
            );

            productList.appendChild(fragment);

            attachProductRowEvents(productList.lastElementChild);

            productIndex++;
            refreshSummary();
        }

        addProductButton?.addEventListener('click', addProductRow);

        if (productList && productTemplate && !{{ $products->isEmpty() ? 'true' : 'false' }}) {
            addProductRow();
        }
    </script>
@endsection
