@extends('layouts.app')

@section('title', 'Store Settings - Wear Me Maanyag')
@section('page_title', 'Store settings')
@section('page_description', 'These choices apply to the whole store. Only the Store Owner can change them.')

@section('content')
    @include('profile.partials.tabs')

    @php($inputClass = 'mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100')

    <form class="reveal rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6" method="POST" action="{{ route('profile.store.update') }}" data-guard-unsaved>
        @csrf
        @method('PATCH')

        <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="tag" /></span>
            <div>
                <h2 class="text-lg font-bold">Products and receipts</h2>
                <p class="text-xs font-medium text-slate-500">Changes are noted in the store's activity record.</p>
            </div>
        </div>

        <div class="mt-6 grid gap-6 md:grid-cols-2">
            <div>
                <label class="text-sm font-bold text-slate-700" for="default_low_stock_threshold">Low-stock alert for new products</label>
                <input class="{{ $inputClass }}" type="number" id="default_low_stock_threshold" name="default_low_stock_threshold" value="{{ old('default_low_stock_threshold', $lowStockThreshold) }}" min="0" max="100000" step="1" placeholder="No starting number" aria-describedby="default_low_stock_threshold_hint">
                <p class="mt-2 text-xs font-medium text-slate-500" id="default_low_stock_threshold_hint">Filled in for you when you add a product, and you can still change it there. Products you already have stay as they are. Leave it blank to type it each time.</p>
            </div>
            <div>
                <label class="text-sm font-bold text-slate-700" for="receipt_message">Message at the end of receipts</label>
                <input class="{{ $inputClass }}" type="text" id="receipt_message" name="receipt_message" value="{{ old('receipt_message', $receiptMessage) }}" maxlength="100" aria-describedby="receipt_message_hint">
                <p class="mt-2 text-xs font-medium text-slate-500" id="receipt_message_hint">Shown on every receipt you open, print or download from now on. Leave it blank to go back to "{{ \App\Services\StoreSettingsService::DEFAULTS['receipt_message'] }}"</p>
            </div>
        </div>

        <div class="mt-6 flex justify-end border-t border-rose-100 pt-5">
            <x-button type="submit" icon="check">Save store settings</x-button>
        </div>
    </form>
@endsection
