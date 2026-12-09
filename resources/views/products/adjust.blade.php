@extends('layouts.app')

@section('title', 'Adjust Stock - Wear Me Maanyag')
@section('page_title', 'Adjust Stock')
@section('page_description', 'Record a non-sales stock change and keep its history.')

@section('header_actions')
    <a class="rounded-xl border border-rose-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-800 transition hover:bg-rose-600 hover:text-white" href="{{ route('products.index') }}">Back to Products</a>
@endsection

@section('content')
    <section class="grid gap-4 sm:grid-cols-2">
        <div class="rounded-2xl border border-rose-200 bg-white p-5 shadow-card">
            <p class="text-sm font-bold text-rose-600">Product</p>
            <h2 class="mt-2 text-xl font-bold text-slate-900">{{ $product->product_name }}</h2>
            <p class="text-xs font-bold text-slate-500">{{ $product->product_code }}</p>
        </div>
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-5 shadow-card">
            <p class="text-sm font-bold text-rose-600">Current stock</p>
            <p class="mt-2 text-3xl font-bold text-slate-900">{{ $product->quantity }}</p>
            <p class="mt-1 text-xs font-bold text-slate-600">Sales deduct stock through the sales workflow.</p>
        </div>
    </section>

    <section class="mt-6 rounded-2xl border border-rose-200 bg-white p-5 shadow-card sm:p-6">
        <h2 class="text-xl font-bold text-slate-900">New adjustment</h2>
        <p class="mt-1 text-sm font-medium text-slate-600">Choose the direction, enter the number of units, and explain why the stock is changing.</p>

        <form class="mt-6 grid gap-5 md:grid-cols-2" method="POST" action="{{ route('products.adjustments.store', $product) }}">
            @csrf
            <div>
                <label class="text-sm font-bold text-slate-700" for="direction">Direction</label>
                <select class="mt-2 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100" id="direction" name="direction" required>
                    <option value="">Select direction</option>
                    <option value="increase" @selected(old('direction') === 'increase')>Increase stock</option>
                    <option value="decrease" @selected(old('direction') === 'decrease')>Decrease stock</option>
                </select>
            </div>
            <div>
                <label class="text-sm font-bold text-slate-700" for="adjustment_quantity">Quantity</label>
                <input class="mt-2 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100" type="number" id="adjustment_quantity" name="quantity" value="{{ old('quantity') }}" min="1" max="2147483647" required>
            </div>
            <div class="md:col-span-2">
                <label class="text-sm font-bold text-slate-700" for="reason_kind">Reason type</label>
                <select class="mt-2 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100" id="reason_kind" name="reason_kind" required>
                    <option value="">Select reason type</option>
                    <option value="damaged" @selected(old('reason_kind') === 'damaged')>Damaged item (decrease only)</option>
                    <option value="other" @selected(old('reason_kind') === 'other')>Other non-sales reason</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="text-sm font-bold text-slate-700" for="reason">Explanation</label>
                <textarea class="mt-2 min-h-28 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-100" id="reason" name="reason" maxlength="240" required>{{ old('reason') }}</textarea>
            </div>
            <div class="flex flex-wrap justify-end gap-3 md:col-span-2">
                <a class="rounded-xl border border-rose-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-rose-600 hover:text-white" href="{{ route('products.index') }}">Cancel</a>
                <button class="rounded-xl border border-rose-600 bg-rose-600 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-rose-700" type="submit">Record Adjustment</button>
            </div>
        </form>
    </section>

    <section class="mt-6 rounded-2xl border border-rose-200 bg-white p-5 shadow-card sm:p-6">
        <h2 class="text-xl font-bold text-slate-900">Adjustment history</h2>
        <p class="mt-1 text-sm font-medium text-slate-600">Past adjustments are read-only.</p>

        @if ($adjustments->isEmpty())
            <p class="mt-6 rounded-xl bg-slate-50 p-4 text-sm font-medium text-slate-500">No stock adjustments have been recorded for this product.</p>
        @else
            <div class="mt-6 overflow-x-auto">
                <table class="stack-table w-full min-w-[800px] text-left text-sm">
                    <thead class="border-b border-rose-100 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-3 py-3">Recorded</th>
                            <th class="px-3 py-3">Change</th>
                            <th class="px-3 py-3">Before</th>
                            <th class="px-3 py-3">After</th>
                            <th class="px-3 py-3">Reason</th>
                            <th class="px-3 py-3">Owner</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($adjustments as $adjustment)
                            <tr>
                                <td data-label="Recorded" class="px-3 py-4 text-slate-600">{{ $adjustment->created_at->copy()->setTimezone('Asia/Manila')->format('M d, Y g:i A') }}</td>
                                <td data-label="Change" class="px-3 py-4 font-bold {{ $adjustment->direction === 'increase' ? 'text-emerald-700' : 'text-rose-700' }}">{{ $adjustment->direction === 'increase' ? '+' : '-' }}{{ $adjustment->quantity }}</td>
                                <td data-label="Before" class="px-3 py-4 text-slate-600">{{ $adjustment->quantity_before }}</td>
                                <td data-label="After" class="px-3 py-4 text-slate-600">{{ $adjustment->quantity_after }}</td>
                                <td data-label="Reason" class="px-3 py-4 font-medium text-slate-700">{{ $adjustment->reason }}</td>
                                <td data-label="Owner" class="px-3 py-4 text-slate-600">{{ $adjustment->adjustedBy->name }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-6">{{ $adjustments->links() }}</div>
        @endif
    </section>
@endsection
