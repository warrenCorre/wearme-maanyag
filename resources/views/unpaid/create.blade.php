@extends('layouts.app')

@php($isOnline = old('sale_type') === 'online')
@php($fieldClass = 'mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100')

@section('title', 'Record Unpaid Sale - Wear Me Maanyag')
@section('page_title', 'Record unpaid sale')
@section('page_description', 'Record a sale the customer will finish paying later. Stock is deducted right away.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="route('unpaid.index')" aria-label="Back to unpaid sales">Back</x-button>
@endsection

@section('content')
    @if ($products->isEmpty())
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900" role="alert">There are no active products with available stock. Add or restore a product before recording an unpaid sale.</div>
    @endif

    <form class="space-y-6 xl:flex xl:min-h-(--page-room) xl:flex-col short:space-y-4" method="POST" action="{{ route('unpaid.store') }}" data-guard-unsaved>
        @csrf
        {{-- New on every visit: the same form sent twice is one sale (SaleFormGuard). --}}
        <input type="hidden" name="form_key" value="{{ Str::uuid() }}">

        <section class="rounded-3xl border border-rose-100 bg-surface px-5 py-4 shadow-card sm:px-6 short:py-3">
            {{-- One row on wide screens, so the products start high on the page. --}}
            <div class="flex flex-wrap items-center gap-x-8 gap-y-3">
                <fieldset class="flex flex-wrap items-center gap-3">
                    <legend class="sr-only">Sales type</legend>
                    <span class="text-xs font-bold uppercase tracking-wide text-slate-500 max-sm:w-full" aria-hidden="true">Sales type:</span>
                    {{-- Phones: one even two-part switch, so neither choice drops onto its own line. --}}
                    <div class="grid grid-cols-2 gap-1 rounded-full border border-rose-200 bg-rose-50/60 p-1 max-sm:w-full sm:flex sm:gap-3 sm:border-0 sm:bg-transparent sm:p-0">
                        @foreach (['walk_in' => 'Walk-in sales', 'online' => 'Online sales'] as $value => $label)
                            <label class="inline-flex h-10 cursor-pointer items-center justify-center whitespace-nowrap rounded-full border border-rose-200 bg-surface px-5 text-sm font-bold text-slate-700 transition hover:border-rose-300 has-[:checked]:border-transparent has-[:checked]:bg-rose-600 has-[:checked]:text-white has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-rose-100 max-sm:border-transparent max-sm:bg-transparent max-sm:px-3">
                                <input class="sr-only" type="radio" name="sale_type" value="{{ $value }}" @checked($value === 'online' ? $isOnline : ! $isOnline)>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset data-online-section class="min-w-0 {{ $isOnline ? '' : 'hidden' }} max-sm:w-full">
                    <legend class="sr-only">Source of transaction</legend>
                    <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center sm:gap-3">
                        <span class="text-xs font-bold uppercase tracking-wide text-slate-500 max-sm:col-span-2" aria-hidden="true">Source:</span>
                        @foreach (['Facebook', 'TikTok'] as $platform)
                            <label class="flex h-10 cursor-pointer items-center justify-between gap-2.5 rounded-full border border-rose-200 bg-surface px-4 text-sm font-bold text-slate-700 transition hover:border-rose-300 has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50 has-[:checked]:text-rose-700 has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-rose-100 max-sm:justify-center max-sm:px-2">
                                <span class="flex items-center gap-2"><x-platform-logo :platform="$platform" />{{ $platform }}</span>
                                <input class="h-4 w-4 accent-rose-600 max-sm:sr-only" type="radio" name="online_platform" value="{{ $platform }}" data-online-input @checked(old('online_platform') === $platform) @required($isOnline) @disabled(! $isOnline)>
                            </label>
                        @endforeach
                    </div>
                    @error('online_platform')
                        <p class="mt-2 text-xs font-semibold text-rose-700">{{ $message }}</p>
                    @enderror
                </fieldset>
            </div>

            <div class="mt-4 border-t border-rose-100 pt-4 short:mt-3 short:pt-3">
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <h2 class="text-sm font-bold text-slate-700">Customer details</h2>
                    <p class=" text-xs font-medium text-slate-500" data-privacy-notice>Tell the customer: we keep these only to follow up this balance. Only the store owner sees contact details, and we clear them once settled and no longer needed.</p>
                </div>
                <div class="mt-3 grid gap-3 short:mt-2 md:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,2fr)]">
                    <div>
                        <label class="text-sm font-bold text-slate-700" for="customer_name">Customer name</label>
                        <input class="{{ $fieldClass }}" id="customer_name" name="customer_name" type="text" maxlength="150" value="{{ old('customer_name') }}" autocomplete="off" required>
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700" for="customer_contact">Contact number</label>
                        <input class="{{ $fieldClass }}" id="customer_contact" name="customer_contact" type="text" inputmode="tel" maxlength="20" value="{{ old('customer_contact') }}" autocomplete="off" required>
                    </div>
                    <div class="md:col-span-2 xl:col-span-1">
                        <label class="text-sm font-bold text-slate-700" for="delivery_address">Delivery address <span class="font-medium text-slate-500">(optional)</span></label>
                        <input class="{{ $fieldClass }}" id="delivery_address" name="delivery_address" type="text" maxlength="255" value="{{ old('delivery_address') }}" autocomplete="off">
                    </div>
                </div>
            </div>
        </section>

        <div class="grid items-start gap-6 short:gap-4 xl:grow xl:items-stretch xl:grid-cols-[minmax(0,1fr)_20rem] 2xl:grid-cols-[minmax(0,1fr)_22rem]">
            <x-product-picker :products="$products" :categories="$categories" name="products" />

            <aside class="min-w-0 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6 xl:flex xl:flex-col" aria-labelledby="summary-heading">
                <h2 class="text-lg font-bold" id="summary-heading">Transaction summary</h2>

                <ul class="relative mt-4 space-y-2 text-sm empty:hidden xl:min-h-20 short:min-h-12 xl:flex-1 xl:basis-0 xl:overflow-y-auto" data-summary-lines aria-live="polite"></ul>
                <p class="mt-4 text-sm font-medium text-slate-500" data-summary-empty>No products added yet. Use + to add items.</p>

                <div class="mt-4 flex items-baseline justify-between xl:mt-auto border-t border-rose-100 pt-4 short:pt-3">
                    <span class="text-sm font-bold text-slate-700">Sale total <span class="font-medium text-slate-500" data-summary-count>(0 items)</span></span>
                    <span class="font-display text-xl font-extrabold tabular-nums text-slate-900" data-summary-total>₱0.00</span>
                </div>

                <div class="mt-4">
                    <label class="text-sm font-bold text-slate-700" for="amount_paid">Paid now</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute bottom-3 left-4 text-sm font-bold text-rose-600" aria-hidden="true">₱</span>
                        <input class="{{ $fieldClass }} pl-9 text-right font-bold tabular-nums" id="amount_paid" name="amount_paid" type="number" inputmode="decimal" min="0" step="0.01" value="{{ old('amount_paid', '0.00') }}" aria-describedby="amount_paid_hint" required>
                    </div>
                    <p class="mt-1.5 text-xs font-medium text-slate-500" id="amount_paid_hint" data-summary-hint>Leave 0.00 if nothing is paid yet.</p>
                    <p class="mt-1.5 hidden text-xs font-bold text-rose-700" data-summary-warning role="alert">This covers the whole sale. <a class="underline" href="{{ route('sales.create') }}">Record it as a paid sale</a> instead.</p>
                </div>

                <div class="mt-4 flex items-baseline justify-between border-t border-rose-100 pt-4 short:pt-3">
                    <span class="text-sm font-bold text-slate-700">Balance to collect</span>
                    <span class="font-display text-2xl font-extrabold tabular-nums text-rose-700" data-summary-balance aria-live="polite">₱0.00</span>
                </div>

                <x-button class="mt-5 w-full short:mt-3" type="submit" size="lg" icon="check" data-record-sale :disabled="true">Record sale</x-button>
                <p class="mt-2 text-xs font-medium text-slate-500 short:sr-only">Prices are checked again when you record.</p>
            </aside>
        </div>
    </form>

    <script>
        (() => {
            const platformField = document.querySelector('[data-online-section]');
            const amountPaid = document.getElementById('amount_paid');
            const balance = document.querySelector('[data-summary-balance]');
            const warning = document.querySelector('[data-summary-warning]');
            const hint = document.querySelector('[data-summary-hint]');
            const recordButton = document.querySelector('[data-record-sale]');
            const formatMoney = (value) => '₱' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            let total = 0;

            document.querySelectorAll('input[name="sale_type"]').forEach((radio) => {
                radio.addEventListener('change', () => {
                    const isOnline = radio.value === 'online' && radio.checked;
                    platformField.classList.toggle('hidden', !isOnline);
                    platformField.querySelectorAll('[data-online-input]').forEach((input) => {
                        input.required = isOnline;
                        input.disabled = !isOnline;
                        input.checked = isOnline && input.checked;
                    });
                });
            });

            function refreshBalance() {
                const paid = Math.max(0, parseFloat(amountPaid.value) || 0);
                const isFullyPaid = total > 0 && paid >= total;

                balance.textContent = formatMoney(Math.max(0, total - paid));
                warning.classList.toggle('hidden', !isFullyPaid);
                hint.classList.toggle('hidden', isFullyPaid);
                recordButton.disabled = total <= 0 || isFullyPaid;
            }

            document.querySelector('[data-product-picker]').addEventListener('picker:change', (event) => {
                total = event.detail.total;
                refreshBalance();
            });
            amountPaid.addEventListener('input', refreshBalance);
        })();
    </script>
@endsection

@push('overlays')
    <x-phone-submit-bar label="Record sale" button="[data-record-sale]" total="[data-summary-balance]" caption="Balance to collect" />
@endpush
