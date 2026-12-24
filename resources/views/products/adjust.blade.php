@extends('layouts.app')

@section('title', 'Adjust Stock - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Adjust stock')
@section('page_description', 'Record a non-sales stock change and keep its history.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="$back['url']" :aria-label="$back['label']">Back</x-button>
@endsection

@section('content')
    {{-- Wide screens: the form on the left, the product and its history on the right, so nothing is below the fold. --}}
    <div class="grid gap-6 short:gap-4 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)] xl:grid-rows-[auto_minmax(0,1fr)]">
    <section class="grid gap-4 sm:grid-cols-2 xl:col-start-2">
        <x-stat-card label="Product" :value="$product->product_name" :hint="$product->product_code" icon="tag" :index="0" />
        <x-stat-card label="Current stock" :value="$product->quantity" hint="Sales deduct stock through the sales workflow." icon="package" tone="alert" :index="1" />
    </section>

    <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6 xl:col-start-1 xl:row-span-2 xl:row-start-1 xl:self-start">
        <h2 class="text-xl font-bold text-slate-900">New adjustment</h2>
        <p class="mt-1 text-sm font-medium text-slate-600">Choose the direction, enter the number of units, and explain why the stock is changing.</p>

        <form class="mt-6 grid gap-5 md:grid-cols-2 short:mt-4 short:gap-4" method="POST" action="{{ route('products.adjustments.store', $product) }}" data-guard-unsaved>
            @csrf
            <fieldset class="md:col-span-2">
                <legend class="text-sm font-bold text-slate-700">Direction</legend>
                <div class="mt-2 grid grid-cols-2 gap-3">
                    @foreach (['increase' => ['Add stock', 'Found, returned or restocked', 'text-emerald-700', 'has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50'], 'decrease' => ['Remove stock', 'Damaged, lost or pulled out', 'text-rose-700', 'has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50']] as $value => [$label, $hint, $tone, $checked])
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-rose-200 bg-surface px-4 py-3 transition hover:border-rose-300 has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-rose-100 {{ $checked }}">
                            <input class="mt-1 accent-rose-600" type="radio" name="direction" value="{{ $value }}" @checked(old('direction') === $value) required>
                            <span>
                                <span class="block text-sm font-bold {{ $tone }}">{{ $value === 'increase' ? '+' : '−' }} {{ $label }}</span>
                                <span class="mt-0.5 block text-xs font-medium text-slate-500">{{ $hint }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div>
                <label class="text-sm font-bold text-slate-700" for="adjustment_quantity">Quantity</label>
                <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="number" id="adjustment_quantity" name="quantity" value="{{ old('quantity') }}" min="1" max="2147483647" required>
            </div>
            <div>
                <label class="text-sm font-bold text-slate-700" for="reason_kind">Reason type</label>
                <x-select class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="reason_kind" name="reason_kind" required>
                    <option value="">Select reason type</option>
                    <option value="damaged" @selected(old('reason_kind') === 'damaged')>Damaged item (decrease only)</option>
                    <option value="other" @selected(old('reason_kind') === 'other')>Other non-sales reason</option>
                </x-select>
            </div>
            <div class="rounded-2xl border border-rose-100 bg-rose-50/60 px-4 py-3 text-sm font-semibold text-slate-700 md:col-span-2 short:py-2" data-stock-preview data-current-stock="{{ $product->quantity }}" aria-live="polite">
                Stock after this adjustment: <span class="font-display text-lg font-extrabold text-rose-700" data-stock-preview-value>{{ $product->quantity }}</span>
                <span class="ml-1 text-xs font-medium text-slate-500" data-stock-preview-note>Choose a direction and quantity to preview.</span>
            </div>
            <div class="md:col-span-2">
                <label class="text-sm font-bold text-slate-700" for="reason">Explanation</label>
                <textarea class="mt-2 block min-h-28 short:min-h-20 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" id="reason" name="reason" maxlength="240" required>{{ old('reason') }}</textarea>
            </div>
            <x-form-actions class="md:col-span-2 short:pt-4">
                <x-button variant="outline" :href="$back['url']">Cancel</x-button>
                <x-button type="submit" icon="check" data-primary-save>Save</x-button>
            </x-form-actions>
        </form>
    </section>

    <section class="flex min-h-0 flex-col rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6 xl:col-start-2 xl:max-h-[calc(var(--page-room)-8.5rem)]">
        <h2 class="text-xl font-bold text-slate-900">Adjustment history</h2>
        <p class="mt-1 text-sm font-medium text-slate-600">Past adjustments are read-only.</p>

        @if ($adjustments->isEmpty())
            <x-empty-state>No stock adjustments have been recorded for this product.</x-empty-state>
        @else
            {{-- One line per adjustment. On wide screens a long history scrolls inside its card. --}}
            <ul class="relative mt-4 min-h-0 divide-y divide-rose-100 xl:overflow-y-auto" aria-label="Adjustment history">
                @foreach ($adjustments as $adjustment)
                    <x-list-row :saved="\App\Services\StoreActivityRecorder::wasJustSaved('adjustment', $adjustment->id)">
                        <span class="whitespace-normal wrap-anywhere">{{ $adjustment->reason }}</span>
                        <x-slot:subtitle>{{ $adjustment->created_at->copy()->setTimezone('Asia/Manila')->format('M d, Y g:i A') }} · {{ $adjustment->adjustedBy->name }}</x-slot:subtitle>
                        <x-slot:aside>
                            <span class="text-sm font-extrabold tabular-nums {{ $adjustment->direction === 'increase' ? 'text-emerald-700' : 'text-rose-700' }}">{{ $adjustment->direction === 'increase' ? '+' : '-' }}{{ $adjustment->quantity }}</span>
                            <span class="text-[11px] font-semibold tabular-nums text-slate-500">{{ $adjustment->quantity_before }} → {{ $adjustment->quantity_after }}</span>
                        </x-slot:aside>
                    </x-list-row>
                @endforeach
            </ul>

            <div class="mt-4">{{ $adjustments->links() }}</div>
        @endif
    </section>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const preview = document.querySelector('[data-stock-preview]');
            const directions = document.querySelectorAll('input[name="direction"]');
            const quantity = document.getElementById('adjustment_quantity');
            const direction = { get value() { return document.querySelector('input[name="direction"]:checked')?.value ?? ''; } };

            if (!preview || directions.length === 0 || !quantity) {
                return;
            }

            const current = parseInt(preview.dataset.currentStock, 10) || 0;
            const value = preview.querySelector('[data-stock-preview-value]');
            const note = preview.querySelector('[data-stock-preview-note]');

            function refreshPreview() {
                const units = Math.max(0, parseInt(quantity.value, 10) || 0);

                if (direction.value === '' || units === 0) {
                    value.textContent = current;
                    note.textContent = 'Choose a direction and quantity to preview.';
                    value.classList.remove('text-red-700');
                    return;
                }

                const result = direction.value === 'increase' ? current + units : current - units;

                value.textContent = result;
                value.classList.toggle('text-red-700', result < 0);
                note.textContent = result < 0
                    ? 'Not allowed: stock cannot go below zero.'
                    : `${current} ${direction.value === 'increase' ? '+' : '−'} ${units}`;
            }

            directions.forEach((radio) => radio.addEventListener('change', refreshPreview));
            quantity.addEventListener('input', refreshPreview);
            refreshPreview();
        })();
    </script>
@endpush

@push('overlays')
    <x-phone-submit-bar label="Save" button="[data-primary-save]" />
@endpush
