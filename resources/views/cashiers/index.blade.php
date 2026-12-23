@extends('layouts.app')

@section('title', 'Cashiers - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Cashiers')
@section('page_description', 'Create, update, activate, deactivate, and delete cashier accounts.')

@section('header_actions')
    <x-button icon="plus" :href="route('cashiers.create')">Add cashier</x-button>
@endsection

@section('content')
    {{-- Phones: the three counts as small tiles instead of tall cards. --}}
    <section class="grid grid-cols-3 gap-2 sm:hidden" aria-label="Cashier summary">
        <div class="rounded-2xl border border-rose-100 bg-surface px-3 py-2.5 shadow-card">
            <span class="block font-display text-lg font-extrabold tabular-nums text-slate-900">{{ $totalCount }}</span>
            <span class="block text-[11px] font-semibold text-slate-500">Total</span>
        </div>
        <div class="rounded-2xl border border-emerald-100 bg-surface px-3 py-2.5 shadow-card">
            <span class="block font-display text-lg font-extrabold tabular-nums text-emerald-700">{{ $activeCount }}</span>
            <span class="block text-[11px] font-semibold text-slate-500">Active</span>
        </div>
        <div class="rounded-2xl border border-rose-100 bg-surface px-3 py-2.5 shadow-card">
            <span class="block font-display text-lg font-extrabold tabular-nums text-slate-900">{{ $totalCount - $activeCount }}</span>
            <span class="block text-[11px] font-semibold text-slate-500">Inactive</span>
        </div>
    </section>

    <section class="grid grid-cols-3 gap-3 max-sm:hidden sm:gap-4">
        <x-stat-card label="Total cashiers" compact :value="$totalCount" hint="All cashier accounts" icon="cashiers" :index="0" />
        <x-stat-card label="Active" compact :value="$activeCount" hint="Cashiers able to log in" icon="user-check" tone="good" :index="1" />
        <x-stat-card label="Inactive" compact :value="$totalCount - $activeCount" hint="Login blocked, history kept" icon="user-x" :index="2" />
    </section>

    <section class="mt-4 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:mt-6 sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h2 class="mt-1 text-xl font-bold">Cashier accounts</h2>
            </div>
            <p class="text-xs font-bold text-slate-500">Deactivation blocks login without deleting history.</p>
        </div>

        @php($pillBase = 'rounded-full border px-4 py-1.5 text-sm font-bold transition')
        @php($pillOn = 'border-transparent bg-rose-600 text-white')
        @php($pillOff = 'border-rose-200 bg-surface text-slate-800 hover:bg-slate-100')
        <form method="GET" action="{{ route('cashiers.index') }}" class="mt-4 space-y-3">
            <input type="hidden" name="status" value="{{ $activeStatus }}">
            <div class="flex flex-wrap items-center gap-2">
                <a class="{{ $pillBase }} {{ $activeStatus === 'all' ? $pillOn : $pillOff }}" href="{{ route('cashiers.index', $baseQuery) }}">All</a>
                <a class="{{ $pillBase }} {{ $activeStatus === 'active' ? $pillOn : $pillOff }}" href="{{ route('cashiers.index', $baseQuery + ['status' => 'active']) }}">Active</a>
                <a class="{{ $pillBase }} {{ $activeStatus === 'inactive' ? $pillOn : $pillOff }}" href="{{ route('cashiers.index', $baseQuery + ['status' => 'inactive']) }}">Inactive</a>
                <x-search-field :value="$filters['q'] ?? ''" placeholder="Search cashiers..." label="Search cashiers" />
            </div>
            @if ($filterErrors->any())
                <p class="rounded-xl bg-rose-50 p-3 text-sm font-bold text-rose-700" role="alert">{{ $filterErrors->first() }} Showing unfiltered results.</p>
            @endif
        </form>

        @if ($cashiers->isEmpty())
            @if ($totalCount === 0)
                <x-empty-state mood="waving" title="No cashiers yet">
                    No cashier accounts have been created yet.
                    <x-slot:actions><x-button variant="outline" size="sm" icon="plus" :href="route('cashiers.create')">Add cashier</x-button></x-slot:actions>
                </x-empty-state>
            @else
                <x-empty-state mood="thinking" title="Nothing found">
                    No cashier accounts match these filters.
                    <x-slot:actions><a class="rounded-full border border-rose-200 bg-surface px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50" href="{{ route('cashiers.index') }}">Clear filters</a></x-slot:actions>
                </x-empty-state>
            @endif
        @else
            {{-- Phones, tablets and small laptops: compact rows; each opens the account's details and actions. --}}
            <ul class="mt-4 divide-y divide-rose-100 xl:hidden" aria-label="Cashier accounts">
                @foreach ($cashiers as $cashier)
                    @php($initials = \Illuminate\Support\Str::of($cashier->name)->explode(' ')->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode(''))
                    @php($isActive = $cashier->status === 'active')
                    <x-list-row :saved="\App\Services\StoreActivityRecorder::wasJustSaved('cashier', $cashier->id)" :sheet="'cashier-sheet-'.$cashier->id">
                        <x-slot:media>
                            <x-user-avatar class="h-11 w-11 shrink-0 font-display text-sm font-extrabold {{ $isActive ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-500' }}" :user="$cashier" :initials="$initials" />
                        </x-slot:media>
                        {{ $cashier->name }}
                        <x-slot:subtitle>{{ $cashier->email }}</x-slot:subtitle>
                        <x-slot:aside><x-status-badge :status="$cashier->status" /></x-slot:aside>
                        <x-slot:sheet_content>
                            <x-action-sheet :id="'cashier-sheet-'.$cashier->id" :title="$cashier->name" subtitle="Cashier">
                                <x-slot:details>
                                    <div class="col-span-2"><dt class="text-xs font-semibold text-slate-500">Email</dt><dd class="break-all font-bold text-slate-800">{{ $cashier->email }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-slate-500">Phone</dt><dd class="font-bold text-slate-800">{{ $cashier->phone ?: '—' }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-slate-500">Status</dt><dd class="mt-0.5"><x-status-badge :status="$cashier->status" /></dd></div>
                                    <div class="col-span-2"><dt class="text-xs font-semibold text-slate-500">Recorded this month</dt><dd class="font-bold tabular-nums text-slate-800">₱{{ number_format((float) $cashier->month_sales_total, 2) }} <span class="text-xs font-medium text-slate-500">· {{ $cashier->month_sales_count }} {{ Str::plural('sale', $cashier->month_sales_count) }}, unpaid included</span></dd></div>
                                </x-slot:details>
                                <x-button class="w-full" size="lg" variant="outline" icon="eye" :href="route('cashiers.show', $cashier)">View</x-button>
                                <x-button class="w-full" size="lg" variant="outline" icon="pencil" :href="route('cashiers.edit', $cashier)">Edit</x-button>
                                @if ($cashier->id !== auth()->id())
                                    <form method="POST" action="{{ route('cashiers.status', $cashier) }}" onsubmit="return confirm('{{ $isActive ? 'Deactivate' : 'Reactivate' }} this cashier account?');" data-confirm="{{ $isActive ? 'They will not be able to log in until you reactivate the account. Sales history is kept.' : 'They will be able to log in again.' }}" data-confirm-title="{{ $isActive ? 'Deactivate' : 'Reactivate' }} this cashier?" data-confirm-label="{{ $isActive ? 'Deactivate' : 'Reactivate' }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-button class="w-full" size="lg" type="submit" :variant="$isActive ? 'caution' : 'good'" :icon="$isActive ? 'user-x' : 'user-check'">{{ $isActive ? 'Deactivate' : 'Reactivate' }}</x-button>
                                    </form>
                                    @unless ($isActive)
                                        <form method="POST" action="{{ route('cashiers.destroy', $cashier) }}" onsubmit="return confirm('Permanently delete this cashier account? Past sales keep the cashier name, but the account cannot be restored.');" data-confirm="Past sales keep the cashier name, but the account cannot be restored." data-confirm-title="Delete this cashier account?" data-confirm-label="Delete">
                                            @csrf
                                            @method('DELETE')
                                            <x-button class="w-full" size="lg" type="submit" variant="caution" icon="trash">Delete</x-button>
                                        </form>
                                    @endunless
                                @endif
                            </x-action-sheet>
                        </x-slot:sheet_content>
                    </x-list-row>
                @endforeach
            </ul>

            <div class="relative mt-6 overflow-x-auto max-xl:hidden">
                <table class="stack-table w-full min-w-[760px] text-left text-sm">
                    <thead class="border-b border-rose-200 bg-rose-50/60 text-xs font-semibold text-rose-800/80">
                        <tr>
                            <th class="px-3 py-3">Name</th>
                            <th class="px-3 py-3">Email</th>
                            <th class="px-3 py-3">Phone</th>
                            <th class="px-3 py-3" title="Every sale this Cashier recorded this month, unpaid ones included">This month</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rose-200/80">
                        @foreach ($cashiers as $cashier)
                            <tr class="transition hover:bg-rose-50/40" @if (\App\Services\StoreActivityRecorder::wasJustSaved('cashier', $cashier->id)) data-just-saved @endif>
                                <td data-label="Name" class="px-3 py-4">
                                    <div class="flex items-center gap-3">
                                        <x-user-avatar class="h-9 w-9 font-display text-xs font-extrabold {{ $cashier->status === 'active' ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-500' }}" :user="$cashier" :initials="\Illuminate\Support\Str::of($cashier->name)->explode(' ')->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('')" />
                                        <p class="font-bold text-slate-900">{{ $cashier->name }}</p>
                                    </div>
                                </td>
                                <td data-label="Email" class="px-3 py-4 font-semibold text-slate-600">{{ $cashier->email }}</td>
                                <td data-label="Phone" class="px-3 py-4 font-semibold text-slate-600">{{ $cashier->phone ?: '—' }}</td>
                                <td data-label="This month" class="whitespace-nowrap px-3 py-4">
                                    <p class="font-bold tabular-nums text-slate-900">₱{{ number_format((float) $cashier->month_sales_total, 2) }}</p>
                                    <p class="text-xs font-medium text-slate-500">{{ $cashier->month_sales_count }} {{ Str::plural('sale', $cashier->month_sales_count) }}</p>
                                </td>
                                <td data-label="Status" class="px-3 py-4">
                                    <x-status-badge :status="$cashier->status" />
                                </td>
                                <td data-label="Actions" class="px-3 py-4">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-icon-button icon="eye" label="View" :context="$cashier->name" :href="route('cashiers.show', $cashier)" />
                                        <x-icon-button icon="pencil" label="Edit" :context="$cashier->name" :href="route('cashiers.edit', $cashier)" />
                                        @if ($cashier->id !== auth()->id())
                                            <form method="POST" action="{{ route('cashiers.status', $cashier) }}" onsubmit="return confirm('{{ $cashier->status === 'active' ? 'Deactivate' : 'Reactivate' }} this cashier account?');" data-confirm="{{ $cashier->status === 'active' ? 'They will not be able to log in until you reactivate the account. Sales history is kept.' : 'They will be able to log in again.' }}" data-confirm-title="{{ $cashier->status === 'active' ? 'Deactivate' : 'Reactivate' }} this cashier?" data-confirm-label="{{ $cashier->status === 'active' ? 'Deactivate' : 'Reactivate' }}">
                                                @csrf
                                                @method('PATCH')
                                                <x-button type="submit" size="sm" :variant="$cashier->status === 'active' ? 'caution' : 'good'" :icon="$cashier->status === 'active' ? 'user-x' : 'user-check'">{{ $cashier->status === 'active' ? 'Deactivate' : 'Reactivate' }}</x-button>
                                            </form>
                                            @if ($cashier->status === 'inactive')
                                                <form method="POST" action="{{ route('cashiers.destroy', $cashier) }}" onsubmit="return confirm('Permanently delete this cashier account? Past sales keep the cashier name, but the account cannot be restored.');" data-confirm="Past sales keep the cashier name, but the account cannot be restored." data-confirm-title="Delete this cashier account?" data-confirm-label="Delete">
                                                    @csrf
                                                    @method('DELETE')
                                                    <x-icon-button type="submit" icon="trash" label="Delete" :context="$cashier->name" tone="danger" />
                                                </form>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
