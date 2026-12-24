@extends('layouts.app')

@section('title', 'Activity - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Activity')
@section('page_description', 'See who did what in your store, and when.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="route('profile.show')" aria-label="Back to profile">Back</x-button>
@endsection

@section('content')
    <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
        @php($pillBase = 'shrink-0 whitespace-nowrap rounded-full border px-4 py-1.5 text-sm font-bold transition')
        @php($pillOn = 'border-transparent bg-rose-600 text-white')
        @php($pillOff = 'border-rose-200 bg-surface text-slate-800 hover:bg-slate-100')
        @php($fieldClass = 'rounded-lg border border-rose-200 bg-surface px-3 py-1.5 text-sm font-semibold text-slate-900')
        <form method="GET" action="{{ route('profile.activity') }}" class="space-y-3">
            <input type="hidden" name="type" value="{{ $activeType }}">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="chip-row flex items-center gap-2 max-sm:relative max-sm:-mx-5 max-sm:w-[calc(100%+2.5rem)] max-sm:overflow-x-auto max-sm:px-5 sm:flex-wrap">
                    @foreach (['all' => 'All', 'sales' => 'Sales', 'products' => 'Products', 'stock' => 'Stock', 'accounts' => 'Accounts', 'settings' => 'Settings'] as $type => $label)
                        <a class="{{ $pillBase }} {{ $activeType === $type ? $pillOn : $pillOff }}" href="{{ route('profile.activity', $baseQuery + ($type === 'all' ? [] : ['type' => $type])) }}" @if ($activeType === $type) aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                </div>
                {{-- Phones: the person on one row, both dates side by side below. --}}
                <div class="grid w-full grid-cols-2 items-center gap-x-3 gap-y-2 text-sm font-bold text-slate-700 sm:flex sm:w-auto sm:flex-wrap sm:gap-2">
                    <label class="max-xl:sr-only" for="filter_person">Person</label>
                    <x-select class="{{ $fieldClass }} max-sm:col-span-2 sm:w-40" id="filter_person" name="person">
                        <option value="">Everyone</option>
                        @foreach ($people as $id => $name)
                            <option value="{{ $id }}" @selected((int) ($filters['person'] ?? 0) === $id)>{{ $name }}</option>
                        @endforeach
                    </x-select>
                    <div class="flex min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:gap-2">
                        <label for="filter_from">From</label>
                        <input class="{{ $fieldClass }} w-full min-w-0 sm:w-auto" type="date" id="filter_from" name="from" value="{{ $filters['from'] ?? '' }}">
                    </div>
                    <div class="flex min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:gap-2">
                        <label for="filter_to">To</label>
                        <input class="{{ $fieldClass }} w-full min-w-0 sm:w-auto" type="date" id="filter_to" name="to" value="{{ $filters['to'] ?? '' }}">
                    </div>
                    <x-button class="max-sm:col-span-2" type="submit" size="sm" variant="outline">Apply</x-button>
                </div>
            </div>
            @if ($filterErrors->any())
                <p class="rounded-xl bg-rose-50 p-3 text-sm font-bold text-rose-700" role="alert">{{ $filterErrors->first() }} Showing unfiltered results.</p>
            @endif
        </form>

        @if ($activities->isEmpty())
            @if ($activeType === 'all' && $baseQuery === [])
                <x-empty-state mood="waving" title="No activity yet">What you and your Cashiers add or change will be listed here.</x-empty-state>
            @else
                <x-empty-state mood="thinking" title="Nothing found">
                    No activity matches these filters.
                    <x-slot:actions><a class="rounded-full border border-rose-200 bg-surface px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50" href="{{ route('profile.activity') }}">Clear filters</a></x-slot:actions>
                </x-empty-state>
            @endif
        @else
            {{-- Phones, tablets and small laptops: the record and the person on their own lines, so neither is cut off. --}}
            <ul class="mt-4 divide-y divide-rose-100 xl:hidden" aria-label="Activity">
                @foreach ($activities as $activity)
                    <x-list-row>
                        <x-slot:media><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon :name="$activity['icon']" /></span></x-slot:media>
                        {{ $activity['label'] }}
                        <x-slot:subtitle>
                            @if ($activity['name'])
                                <span class="block truncate">{{ $activity['name'] }}</span>
                            @endif
                            <span class="block truncate">{{ $activity['actor'] ? 'By '.$activity['actor']->name : 'Automatic' }}</span>
                        </x-slot:subtitle>
                        <x-slot:aside>
                            <span class="text-xs font-bold text-slate-700">{{ $activity['at']->format('M j, Y') }}</span>
                            <span class="text-[11px] font-medium text-slate-500">{{ $activity['at']->format('g:i A') }}</span>
                        </x-slot:aside>
                    </x-list-row>
                @endforeach
            </ul>

            <div class="relative mt-5 overflow-x-auto max-xl:hidden">
                <table class="stack-table w-full text-left text-sm">
                    <thead class="border-b border-rose-200 bg-rose-50/60 text-xs font-semibold text-rose-800/80">
                        <tr>
                            <th class="px-3 py-3">Action</th>
                            <th class="px-3 py-3">Record</th>
                            <th class="px-3 py-3">Done by</th>
                            <th class="px-3 py-3">Date and time</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rose-200/80">
                        @foreach ($activities as $activity)
                            <tr class="transition hover:bg-rose-50/40">
                                <td data-label="Action" class="px-3 py-2.5">
                                    <div class="flex items-center gap-3">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon :name="$activity['icon']" class="h-[18px] w-[18px]" /></span>
                                        <span class="font-bold text-slate-900">{{ $activity['label'] }}</span>
                                    </div>
                                </td>
                                <td data-label="Record" class="px-3 py-2.5 wrap-anywhere font-semibold text-slate-700">{{ $activity['name'] ?? '—' }}</td>
                                <td data-label="Done by" class="px-3 py-2.5 text-slate-600">{{ $activity['actor']?->name ?? 'Automatic' }}</td>
                                <td data-label="Date and time" class="whitespace-nowrap px-3 py-2.5 text-slate-600">{{ $activity['at']->format('M d, Y g:i A') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $activities->links() }}</div>
        @endif
    </section>
@endsection
