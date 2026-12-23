{{-- One set of status colours for every list. Pass a payment, stock or account status. --}}
@props(['status'])

@php
    $badges = [
        'paid' => ['Paid', 'bg-emerald-100 text-emerald-700'],
        'partially_paid' => ['Partially paid', 'bg-blue-100 text-blue-700'],
        'unpaid' => ['Unpaid', 'bg-amber-100 text-amber-800'],
        'cancelled' => ['Cancelled', 'bg-slate-200 text-slate-700'],
        'refunded' => ['Refunded', 'bg-slate-200 text-slate-700'],
        'partly_refunded' => ['Partly refunded', 'bg-slate-200 text-slate-700'],
        'available' => ['Available', 'bg-emerald-100 text-emerald-700'],
        'low_stock' => ['Low stock', 'bg-amber-100 text-amber-800'],
        'out_of_stock' => ['Out of stock', 'bg-rose-100 text-rose-700'],
        'active' => ['Active', 'bg-emerald-100 text-emerald-700'],
        'inactive' => ['Inactive', 'bg-slate-200 text-slate-600'],
    ];
    [$label, $tone] = $badges[$status] ?? [ucfirst(str_replace('_', ' ', $status)), 'bg-slate-200 text-slate-700'];
@endphp

<span {{ $attributes->class(['inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-bold', $tone]) }}>{{ $label }}</span>
