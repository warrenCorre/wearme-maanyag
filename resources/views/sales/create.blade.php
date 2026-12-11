@extends('layouts.app')

@section('title', 'New Sale - Wear Me Maanyag')
@section('page_title', 'New Sale')
@section('page_description', 'Record a paid sale. Stock is checked and deducted automatically.')

@section('header_actions')
    <a class="rounded-full border border-rose-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" href="{{ route('sales') }}">Back to Sales</a>
@endsection

@section('content')
    @if ($products->isEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900" role="alert">There are no active products with available stock. Add or restore a product before recording a sale.</div>
    @endif

    <form class="space-y-6" method="POST" action="{{ route('sales.store') }}">
        @csrf
        <input type="hidden" name="payment_status" value="paid">

        <section class="rounded-3xl border border-rose-100 bg-white p-6 shadow-card">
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
                            <input class="accent-rose-600" type="radio" name="sale_type" value="walk_in" checked>
                            Walk-In
                        </label>
                        <label class="flex min-h-12 flex-1 cursor-pointer items-center gap-2 rounded-xl border border-rose-200 bg-white px-4 text-sm font-bold text-slate-700 transition hover:border-rose-300 has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50 has-[:checked]:text-rose-700 has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-rose-100">
                            <input class="accent-rose-600" type="radio" name="sale_type" value="online">
                            Online
                        </label>
                    </div>
                </fieldset>

                <div id="online-platform-field" class="hidden">
                    <label class="text-sm font-bold text-slate-700" for="online_platform">Online Platform</label>
                    <select class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="online_platform" name="online_platform">
                        <option value="">Select a platform</option>
                        <option value="TikTok">TikTok</option>
                        <option value="Facebook">Facebook</option>
                        <option value="Messenger">Messenger</option>
                    </select>
                </div>
            </div>
        </section>

        <section class="rounded-3xl border border-rose-100 bg-white p-6 shadow-card">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-rose-100 pb-4">
                <div>
                    <p class="text-sm font-bold text-rose-600">Shared inventory</p>
                    <h2 class="mt-1 text-lg font-bold">Products in this sale</h2>
                </div>
                <button class="rounded-full border border-rose-200 px-3 py-2 text-xs font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" id="add-item" type="button" {{ $products->isEmpty() ? 'disabled' : '' }}>Add Item +</button>
            </div>

            <div class="mt-5 space-y-3" id="sale-items">
                <div class="grid gap-3 rounded-2xl border border-rose-100 bg-rose-50/40 p-4 md:grid-cols-[minmax(0,1fr)_150px_130px_auto]" data-sale-item>
                    <div>
                        <label class="text-xs font-bold text-slate-500" for="product_0">Product</label>
                        <select class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="product_0" name="items[0][product_id]" required {{ $products->isEmpty() ? 'disabled' : '' }}>
                            <option value="">Select a product</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" data-price="{{ $product->price }}" data-stock="{{ $product->quantity }}">{{ $product->product_name }} — {{ $product->category->category_name }} ({{ $product->quantity }} available)</option>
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
            <button class="inline-flex min-h-12 items-center gap-2 rounded-full border border-rose-600 bg-rose-600 px-7 text-sm font-bold text-white shadow-card transition hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-50" type="submit" {{ $products->isEmpty() ? 'disabled' : '' }}>Record Paid Sale</button>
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

        document.querySelectorAll('input[name="sale_type"]').forEach((radio) => {
            radio.addEventListener('change', () => {
                const isOnline = radio.value === 'online' && radio.checked;
                platformField.classList.toggle('hidden', !isOnline);
                platformSelect.required = isOnline;
                if (!isOnline) platformSelect.value = '';
            });
        });
    </script>
@endsection
