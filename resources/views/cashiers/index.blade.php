@extends('layouts.app')

@section('title', 'Cashier Management - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Cashier Management')
@section('page_description', 'Create, update, activate, deactivate, and delete cashier accounts.')

@section('header_actions')
    <x-button icon="plus" :href="route('cashiers.create')">Add Cashier</x-button>
@endsection

@section('content')
    <section class="grid gap-4 sm:grid-cols-2">
        <x-stat-card label="Total cashiers" :value="$totalCount" hint="All cashier accounts" icon="cashiers" :index="0" />
        <x-stat-card label="Active" :value="$activeCount" hint="Cashiers able to log in" icon="user-check" tone="good" :index="1" />
    </section>

    <section class="mt-6 rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-bold text-rose-600">User management</p>
                <h2 class="mt-1 text-xl font-bold">All Cashier Accounts</h2>
            </div>
            <p class="text-xs font-bold text-slate-500">Deactivation blocks login without deleting history.</p>
        </div>

        @php($pillBase = 'rounded-full border border-rose-200 px-4 py-1.5 text-sm font-bold transition')
        @php($pillOn = 'bg-rose-600 text-white')
        @php($pillOff = 'bg-white text-slate-800 hover:bg-slate-100')
        <form method="GET" action="{{ route('cashiers.index') }}" class="mt-4 space-y-3">
            <input type="hidden" name="status" value="{{ $activeStatus }}">
            <div class="flex flex-wrap items-center gap-2">
                <a class="{{ $pillBase }} {{ $activeStatus === 'all' ? $pillOn : $pillOff }}" href="{{ route('cashiers.index', $baseQuery) }}">All</a>
                <a class="{{ $pillBase }} {{ $activeStatus === 'active' ? $pillOn : $pillOff }}" href="{{ route('cashiers.index', $baseQuery + ['status' => 'active']) }}">Active</a>
                <a class="{{ $pillBase }} {{ $activeStatus === 'inactive' ? $pillOn : $pillOff }}" href="{{ route('cashiers.index', $baseQuery + ['status' => 'inactive']) }}">Inactive</a>
                <x-search-field :value="$filters['q'] ?? ''" placeholder="Search name, email or phone..." label="Search cashiers" />
            </div>
            @if ($filterErrors->any())
                <p class="rounded-xl bg-rose-50 p-3 text-sm font-bold text-rose-700" role="alert">{{ $filterErrors->first() }} Showing unfiltered results.</p>
            @endif
        </form>

        @if ($cashiers->isEmpty())
            @if ($totalCount === 0)
                <x-empty-state mood="waving" title="No cashiers yet">
                    No cashier accounts have been created yet.
                    <x-slot:actions><x-button size="sm" icon="plus" :href="route('cashiers.create')">Add a cashier</x-button></x-slot:actions>
                </x-empty-state>
            @else
                <x-empty-state mood="thinking" title="Nothing found">
                    No cashier accounts match these filters.
                    <x-slot:actions><a class="rounded-full border border-rose-200 bg-white px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50" href="{{ route('cashiers.index') }}">Clear filters</a></x-slot:actions>
                </x-empty-state>
            @endif
        @else
            <div class="mt-6 overflow-x-auto">
                <table class="stack-table w-full min-w-[760px] text-left text-sm">
                    <thead class="border-b border-rose-200 bg-rose-50/60 text-xs font-bold uppercase tracking-wider text-rose-800/70">
                        <tr>
                            <th class="px-3 py-3">Name</th>
                            <th class="px-3 py-3">Email</th>
                            <th class="px-3 py-3">Phone</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rose-200/80">
                        @foreach ($cashiers as $cashier)
                            <tr class="transition hover:bg-rose-50/40">
                                <td data-label="Name" class="px-3 py-4">
                                    <div class="flex items-center gap-3">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full font-display text-xs font-extrabold {{ $cashier->status === 'active' ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-500' }}" aria-hidden="true">{{ \Illuminate\Support\Str::of($cashier->name)->explode(' ')->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('') }}</span>
                                        <p class="font-bold text-slate-900">{{ $cashier->name }}</p>
                                    </div>
                                </td>
                                <td data-label="Email" class="px-3 py-4 font-semibold text-slate-600">{{ $cashier->email }}</td>
                                <td data-label="Phone" class="px-3 py-4 font-semibold text-slate-600">{{ $cashier->phone ?: '—' }}</td>
                                <td data-label="Status" class="px-3 py-4">
                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $cashier->status === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">{{ $cashier->status === 'active' ? 'Active' : 'Inactive' }}</span>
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
                                                <form method="POST" action="{{ route('cashiers.destroy', $cashier) }}" onsubmit="return confirm('Permanently delete this cashier account? Past sales keep the cashier name, but the account cannot be restored.');" data-confirm="Past sales keep the cashier name, but the account cannot be restored." data-confirm-title="Delete this cashier account?" data-confirm-label="Delete account">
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
