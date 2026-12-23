@extends('layouts.app')

@php($isOwner = auth()->user()->role === 'store_owner')
@php($isOnline = old('sale_type') === 'online')
@php($fieldClass = 'w-full rounded-xl border border-rose-200 bg-surface px-4 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100')

@section('title', ($isOwner ? 'New sale' : 'Sales Transaction').' - Wear Me Maanyag')
@section('page_title', $isOwner ? 'New sale' : 'Sales Transaction')
@section('page_description', 'Record a paid sale. Stock is checked and deducted automatically.')

@section('header_actions')
    @if ($isOwner)
        <x-button variant="outline" icon="arrow-left" :href="route('sales')" aria-label="Back to sales">Back</x-button>
    @else
        {{-- Cashiers reach receipts from here; they have no separate menu item. --}}
        <x-button variant="outline" icon="receipt" :href="route('receipts.index')">Receipts</x-button>
    @endif
@endsection

@section('content')
    @if ($products->isEmpty())
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900" role="alert">There are no active products with available stock. Add or restore a product before recording a sale.</div>
    @endif

    <form class="space-y-6 xl:flex xl:min-h-(--page-room) xl:flex-col short:space-y-4" method="POST" action="{{ route('sales.store') }}" id="sale-form" data-guard-unsaved>
        @csrf
        {{-- New on every visit: the same form sent twice is one sale (SaleFormGuard). --}}
        <input type="hidden" name="form_key" value="{{ Str::uuid() }}">
        <input type="hidden" name="payment_status" value="paid">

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

            <div data-online-section class="mt-4 border-t border-rose-100 pt-4 {{ $isOnline ? '' : 'hidden' }}">
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <h2 class="text-sm font-bold text-slate-700">Customer details</h2>
                    <p class="text-xs font-medium text-slate-500">Needed to ship the order. Tell the customer: we keep these only to deliver this order, and only the store owner sees them.</p>
                </div>
                <div class="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,2fr)]">
                    <div>
                        <label class="sr-only" for="customer_name">Customer name</label>
                        <input class="{{ $fieldClass }}" id="customer_name" name="customer_name" type="text" maxlength="150" placeholder="Customer name" value="{{ old('customer_name') }}" data-online-input @required($isOnline) @disabled(! $isOnline)>
                    </div>
                    <div>
                        <label class="sr-only" for="customer_contact">Contact number</label>
                        <input class="{{ $fieldClass }}" id="customer_contact" name="customer_contact" type="text" maxlength="20" placeholder="Contact number" value="{{ old('customer_contact') }}" data-online-input @required($isOnline) @disabled(! $isOnline)>
                    </div>
                    <div class="md:col-span-2 xl:col-span-1">
                        <label class="sr-only" for="delivery_address">Delivery address</label>
                        <input class="{{ $fieldClass }}" id="delivery_address" name="delivery_address" type="text" maxlength="255" placeholder="Delivery address" value="{{ old('delivery_address') }}" data-online-input @required($isOnline) @disabled(! $isOnline)>
                    </div>
                </div>
            </div>
        </section>

        <div class="grid items-start gap-6 short:gap-4 xl:grow xl:items-stretch xl:grid-cols-[minmax(0,1fr)_20rem] 2xl:grid-cols-[minmax(0,1fr)_22rem]">
            <x-product-picker :products="$products" :categories="$categories" name="items" />

            <aside class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6 xl:flex xl:flex-col" aria-labelledby="summary-heading">
                <h2 class="text-lg font-bold" id="summary-heading">Transaction summary</h2>

                <ul class="relative mt-4 space-y-2 text-sm empty:hidden xl:min-h-20 xl:flex-1 xl:basis-0 xl:overflow-y-auto" data-summary-lines aria-live="polite"></ul>
                <p class="mt-4 text-sm font-medium text-slate-500" data-summary-empty>No products added yet. Use + to add items.</p>

                @if ($picks->isNotEmpty())
                    <div class="mt-4 short:mt-3 short:[form:has([value=online]:checked)_&]:hidden" data-quick-picks>
                        <p class="text-xs font-bold text-slate-500">{{ $isOwner ? 'Best sellers' : 'You often sell' }}</p>
                        <ul class="mt-2 space-y-2 short:space-y-1.5">
                            @foreach ($picks as $pick)
                                <li>
                                    <button class="group flex w-full items-center gap-2.5 rounded-xl border border-rose-100 bg-rose-50/40 p-2 text-left short:py-1 transition hover:border-rose-300 hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" type="button" data-quick-add="{{ $pick->id }}" aria-label="Add one {{ $pick->product_name }}">
                                        @if ($pick->image)
                                            <img class="h-8 w-8 shrink-0 rounded-lg object-cover" src="{{ $pick->imageUrl() }}" alt="" width="32" height="32" loading="lazy">
                                        @endif
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate text-sm font-bold leading-tight text-slate-900">{{ $pick->product_name }}</span>
                                            <span class="block text-xs font-medium tabular-nums text-slate-500">₱{{ number_format((float) $pick->price, 2) }}</span>
                                        </span>
                                        <x-icon name="plus" class="h-4 w-4 shrink-0 text-rose-600 transition-transform group-hover:scale-125" />
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="mt-4 flex items-baseline justify-between xl:mt-auto border-t border-rose-100 pt-4">
                    <span class="text-sm font-bold text-slate-700">Total <span class="font-medium text-slate-500" data-summary-count>(0 items)</span></span>
                    <span class="font-display text-2xl font-extrabold tabular-nums text-rose-700" data-summary-total aria-live="polite">₱0.00</span>
                </div>

                <x-button class="mt-5 w-full short:mt-3" type="submit" size="lg" icon="check" data-record-sale :disabled="true">Record sale</x-button>
                <p class="mt-2 text-xs font-medium text-slate-500">Prices are checked again when you record.</p>

                <div class="mt-4 border-t border-rose-100 pt-4 short:mt-3 short:pt-3" @if ($recordedSale) data-recorded-sale @endif>
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">After recording</p>
                    @if ($recordedSale)
                        <div class="mt-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3">
                            <p class="text-sm font-bold text-emerald-800">Sale {{ $recordedSale->transaction_no }} recorded</p>
                            <p class="mt-0.5 font-display text-xl font-extrabold tabular-nums text-emerald-900">₱{{ number_format((float) $recordedSale->total_amount, 2) }}</p>
                        </div>
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            <x-button size="sm" icon="printer" :href="route('receipts.index', $recordedSale)" aria-label="Print receipt">Print</x-button>
                            <x-button size="sm" variant="outline" icon="download" :href="route('receipts.download', $recordedSale)" aria-label="Download receipt">Download</x-button>
                        </div>
                    @else
                        <div class="mt-3 grid grid-cols-2 gap-2 short:mt-2">
                            <x-button size="sm" variant="outline" icon="printer" :disabled="true" aria-label="Print receipt">Print</x-button>
                            <x-button size="sm" variant="outline" icon="download" :disabled="true" aria-label="Download receipt">Download</x-button>
                        </div>
                        <p class="mt-2 text-xs font-medium text-slate-500 short:sr-only">Available once the sale is recorded.</p>
                    @endif
                </div>
            </aside>
        </div>
    </form>

    <script>
        (() => {
            const onlineSections = document.querySelectorAll('[data-online-section]');
            document.querySelectorAll('input[name="sale_type"]').forEach((radio) => {
                radio.addEventListener('change', () => {
                    const isOnline = radio.value === 'online' && radio.checked;
                    onlineSections.forEach((section) => {
                        section.classList.toggle('hidden', !isOnline);
                        section.querySelectorAll('[data-online-input]').forEach((input) => {
                            input.required = isOnline;
                            input.disabled = !isOnline;
                            if (!isOnline && input.type === 'radio') {
                                input.checked = false;
                            }
                        });
                    });
                });
            });
        })();
    </script>
@endsection

@push('overlays')
    <x-phone-submit-bar label="Record sale" button="[data-record-sale]" total="[data-summary-total]" />
@endpush
