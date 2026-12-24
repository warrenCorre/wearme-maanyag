{{--
    The product table used to record a sale: search, category filter and a quantity for each product.
    The form around it supplies the summary elements (data-summary-lines, -empty, -total, -count) and a
    data-record-sale button. It may also offer data-quick-picks with data-quick-add="product id" buttons. "picker:change" fires on the section with the new total and unit count.
--}}
@props(['products', 'categories', 'name'])

@php($oldItems = collect(old($name, [])))
@php($fieldClass = 'w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100')

<section class="min-w-0 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6 xl:flex xl:flex-col xl:min-h-80" aria-labelledby="select-products-heading" data-product-picker>
    <h2 class="text-lg font-bold" id="select-products-heading">Select products</h2>

    <div class="mt-4 flex flex-wrap gap-3">
        <div class="min-w-48 flex-1">
            <label class="sr-only" for="product-search">Search products</label>
            <input class="{{ $fieldClass }} py-2.5" id="product-search" type="search" placeholder="Search products..." autocomplete="off">
        </div>
        <div class="w-full sm:w-52">
            <label class="sr-only" for="product-category">Category</label>
            <x-select class="{{ $fieldClass }} py-2.5" id="product-category">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}">{{ $category->category_name }}</option>
                @endforeach
            </x-select>
        </div>
    </div>

    @if ($errors->has($name) || $errors->has($name.'.*'))
        <div class="mt-3 space-y-1 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700" role="alert">
            @foreach (array_merge($errors->get($name), collect($errors->get($name.'.*'))->flatten()->all()) as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif

    <div class="relative mt-4 max-h-[28rem] overflow-y-auto xl:max-h-none xl:min-h-48 xl:grow xl:basis-0 rounded-2xl border border-rose-100">
        <table class="w-full text-left text-sm">
            <thead class="sticky top-0 z-10 bg-rose-50 text-xs font-bold uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3 xl:max-2xl:px-3" scope="col">Product</th>
                    <th class="hidden px-3 py-3 text-right sm:table-cell xl:max-2xl:px-1.5" scope="col">Price</th>
                    <th class="hidden px-3 py-3 text-right sm:table-cell xl:max-2xl:px-1.5" scope="col">Stock</th>
                    <th class="px-4 py-3 text-center xl:max-2xl:px-2" scope="col">Quantity</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-rose-100" id="sale-products">
                @foreach ($products as $product)
                    @php($quantity = (int) data_get($oldItems->get($product->id), 'quantity', 0))
                    <tr class="transition data-[selected]:bg-rose-50/60" data-sale-product data-product-id="{{ $product->id }}" data-price="{{ $product->price }}" data-stock="{{ $product->quantity }}" data-category="{{ $product->category_id }}" data-name="{{ mb_strtolower($product->product_name.' '.$product->product_code) }}" data-label="{{ $product->product_name }}">
                        <td class="px-4 py-3 xl:max-2xl:px-3">
                            <div class="flex items-center gap-3 xl:max-2xl:gap-2">
                                @if ($product->image)
                                    <img class="hidden h-10 w-10 shrink-0 rounded-lg border border-slate-200 object-cover sm:block" src="{{ $product->imageUrl() }}" alt="" width="40" height="40" loading="lazy">
                                @endif
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-900">{{ $product->product_name }}</p>
                                    <p class="text-xs font-medium text-slate-500">{{ $product->category->category_name }} · {{ $product->product_code }}</p>
                                    <p class="mt-0.5 text-xs font-bold tabular-nums text-slate-700 sm:hidden">₱{{ number_format((float) $product->price, 2) }} · {{ $product->quantity }} in stock</p>
                                </div>
                            </div>
                        </td>
                        <td class="hidden px-3 py-3 text-right font-semibold tabular-nums text-slate-700 sm:table-cell xl:max-2xl:px-1.5">₱{{ number_format((float) $product->price, 2) }}</td>
                        <td class="hidden px-3 py-3 text-right font-semibold tabular-nums text-slate-700 sm:table-cell xl:max-2xl:px-1.5">{{ $product->quantity }}</td>
                        <td class="px-3 py-3 sm:px-4 xl:max-2xl:px-2">
                            <input type="hidden" name="{{ $name }}[{{ $product->id }}][product_id]" value="{{ $product->id }}" data-product-input @disabled($quantity < 1)>
                            {{-- The price on screen, never an old one, so the server can tell when it changed since. --}}
                            <input type="hidden" name="{{ $name }}[{{ $product->id }}][expected_price]" value="{{ $product->price }}" data-product-input @disabled($quantity < 1)>
                            <div class="flex items-center justify-center gap-1.5">
                                <button class="flex h-8 w-8 items-center justify-center rounded-full border border-rose-200 bg-surface text-base font-bold text-rose-700 transition hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-40" type="button" data-step="-1" aria-label="Remove one {{ $product->product_name }}">−</button>
                                <label class="sr-only" for="quantity_{{ $product->id }}">Quantity of {{ $product->product_name }}</label>
                                <input class="h-8 w-14 rounded-lg xl:max-2xl:w-11 border border-rose-200 bg-surface px-1 text-center text-sm font-bold tabular-nums text-slate-900 outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100" id="quantity_{{ $product->id }}" name="{{ $name }}[{{ $product->id }}][quantity]" type="number" inputmode="numeric" min="0" max="{{ $product->quantity }}" value="{{ $quantity }}" data-quantity-input>
                                <button class="flex h-8 w-8 items-center justify-center rounded-full border border-rose-600 bg-rose-600 text-base font-bold text-white transition hover:bg-rose-700 dark:hover:bg-rose-500 disabled:cursor-not-allowed disabled:opacity-40" type="button" data-step="1" aria-label="Add one {{ $product->product_name }}">+</button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="hidden px-4 py-6 text-center text-sm font-medium text-slate-500" data-no-match>No products match your search.</p>
    </div>
</section>

@push('scripts')
    <script>
        (() => {
            const picker = document.querySelector('[data-product-picker]');
            const rows = Array.from(picker.querySelectorAll('[data-sale-product]'));
            const summaryLines = document.querySelector('[data-summary-lines]');
            const summaryEmpty = document.querySelector('[data-summary-empty]');
            const summaryTotal = document.querySelector('[data-summary-total]');
            const summaryCount = document.querySelector('[data-summary-count]');
            const recordButton = document.querySelector('[data-record-sale]');
            const quickPicks = document.querySelector('[data-quick-picks]');
            const noMatch = document.querySelector('[data-no-match]');
            const formatMoney = (value) => '₱' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            let shownTotal = 0;
            let shownQuantities = null;
            let rolling = 0;

            /** The total rolls to its new value; screen readers hear only the final one. */
            function rollTotal(total) {
                cancelAnimationFrame(rolling);
                const live = summaryTotal.dataset.live ??= summaryTotal.getAttribute('aria-live') ?? 'off';
                const from = shownTotal;
                const started = performance.now();

                if (shownQuantities === null || from === total || window.prefersReducedMotion?.()) {
                    shownTotal = total;
                    summaryTotal.setAttribute('aria-live', live);
                    summaryTotal.textContent = formatMoney(total);

                    return;
                }

                summaryTotal.setAttribute('aria-live', 'off');
                const step = (now) => {
                    const progress = Math.min(1, Math.max(0, (now - started) / 320));
                    shownTotal = progress < 1 ? from + (total - from) * (1 - Math.pow(1 - progress, 3)) : total;

                    if (progress === 1) {
                        summaryTotal.setAttribute('aria-live', live);
                    }
                    summaryTotal.textContent = formatMoney(shownTotal);

                    if (progress < 1) {
                        rolling = requestAnimationFrame(step);
                    }
                };
                rolling = requestAnimationFrame(step);
            }

            const quantityOf = (row) => Math.max(0, parseInt(row.querySelector('[data-quantity-input]').value, 10) || 0);

            function setQuantity(row, quantity) {
                const stock = parseInt(row.dataset.stock, 10) || 0;
                const clamped = Math.min(Math.max(0, quantity), stock);
                const input = row.querySelector('[data-quantity-input]');
                input.value = clamped;
                row.querySelectorAll('[data-product-input]').forEach((field) => { field.disabled = clamped < 1; });
                row.querySelector('[data-step="-1"]').disabled = clamped < 1;
                row.querySelector('[data-step="1"]').disabled = clamped >= stock;
                row.toggleAttribute('data-selected', clamped > 0);
            }

            /** One-tap products leave the list once they are in the sale, and step aside when the sale gets longer. */
            function refreshQuickPicks(quantities) {
                if (!quickPicks) {
                    return;
                }

                const buttons = Array.from(quickPicks.querySelectorAll('[data-quick-add]'));
                buttons.forEach((button) => {
                    button.closest('li').hidden = Array.from(quantities.keys()).some((row) => row.dataset.productId === button.dataset.quickAdd);
                });
                quickPicks.hidden = quantities.size > 3 || buttons.every((button) => button.closest('li').hidden);
            }

            quickPicks?.addEventListener('click', (event) => {
                const button = event.target.closest('[data-quick-add]');
                const row = rows.find((candidate) => candidate.dataset.productId === button?.dataset.quickAdd);

                if (row) {
                    setQuantity(row, quantityOf(row) + 1);
                    refreshSummary();
                    filterProducts();
                    // The pressed button is gone now, so keyboard users continue on the next one, or on the product's quantity.
                    (quickPicks.querySelector('li:not([hidden]) [data-quick-add]:not([hidden])') ?? row.querySelector('[data-quantity-input]')).focus({ preventScroll: true });
                }
            });

            function refreshSummary() {
                let total = 0;
                let units = 0;
                const quantities = new Map();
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
                    quantities.set(row, quantity);
                    if (shownQuantities && shownQuantities.get(row) !== quantity) {
                        line.classList.add(shownQuantities.has(row) ? 'line-nod' : 'line-in');
                    }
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
                refreshQuickPicks(quantities);
                rollTotal(total);
                shownQuantities = quantities;
                summaryCount.textContent = units === 1 ? '(1 item)' : `(${units} items)`;
                recordButton.disabled = units < 1;
                picker.dispatchEvent(new CustomEvent('picker:change', { detail: { total, units } }));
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

            // Enter in the search or a quantity box must not record the sale by accident.
            picker.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' && event.target.matches('input')) {
                    event.preventDefault();
                    event.target.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });

            // Only rows with a quantity are submitted, so the server never sees empty lines.
            picker.closest('form').addEventListener('submit', () => {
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

            refreshSummary();
        })();
    </script>
@endpush
