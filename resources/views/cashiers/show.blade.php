@extends('layouts.app')

@section('title', $cashier->name.' - Cashier - Wear Me Maanyag')
@section('page_title', $cashier->name)
@section('page_description', 'Cashier account details. Passwords are never shown.')

@section('header_actions')
    <div class="flex flex-wrap items-center gap-2">
        <x-button variant="outline" icon="arrow-left" :href="route('cashiers.index')">All cashiers</x-button>
        <x-button icon="pencil" :href="route('cashiers.edit', $cashier)">Edit account</x-button>
    </div>
@endsection

@section('content')
    @php
        $isActive = $cashier->status === 'active';
        $initials = \Illuminate\Support\Str::of($cashier->name)->explode(' ')->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
        $details = [
            ['icon' => 'mail', 'label' => 'Email', 'value' => $cashier->email],
            ['icon' => 'phone', 'label' => 'Phone', 'value' => $cashier->phone ?: 'Not recorded'],
            ['icon' => 'map-pin', 'label' => 'Address', 'value' => $cashier->address ?: 'Not recorded'],
            ['icon' => 'calendar', 'label' => 'Account created', 'value' => $cashier->created_at?->timezone('Asia/Manila')->format('M d, Y') ?? 'Not recorded'],
            ['icon' => 'receipt', 'label' => 'Sales recorded', 'value' => number_format($salesCount).($salesCount === 1 ? ' sale' : ' sales')],
            ['icon' => 'clock', 'label' => 'Last sale recorded', 'value' => $lastSaleAt?->copy()->setTimezone('Asia/Manila')->format('M d, Y g:i A') ?? 'No sales yet'],
        ];
    @endphp

    <section class="rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6 sm:p-8">
        <div class="flex items-center gap-4">
            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full font-display text-lg font-extrabold {{ $isActive ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-500' }}" aria-hidden="true">{{ $initials }}</span>
            <div class="min-w-0">
                <h2 class="truncate text-xl font-bold text-slate-900">{{ $cashier->name }}</h2>
                <span class="mt-1 inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $isActive ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">{{ $isActive ? 'Active' : 'Inactive' }}</span>
            </div>
        </div>

        <dl class="mt-8 grid gap-x-10 gap-y-6 sm:grid-cols-2">
            @foreach ($details as $detail)
                <div class="flex items-start gap-3">
                    <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon :name="$detail['icon']" class="h-[18px] w-[18px]" /></span>
                    <div class="min-w-0">
                        <dt class="text-xs font-semibold text-slate-500">{{ $detail['label'] }}</dt>
                        <dd class="mt-0.5 break-words text-sm font-bold text-slate-900">{{ $detail['value'] }}</dd>
                    </div>
                </div>
            @endforeach
        </dl>
    </section>
@endsection
