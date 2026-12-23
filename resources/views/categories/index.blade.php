@extends('layouts.app')

@section('title', 'Categories - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Categories')
@section('page_description', 'Create and manage the categories you pick from when adding products.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="$back['url']" :aria-label="$back['label']">Back</x-button>
@endsection

@section('content')
    <div class="grid gap-6 short:gap-4 lg:grid-cols-[minmax(0,0.6fr)_minmax(0,1.6fr)]">
        <div class="flex min-w-0 flex-col gap-6 self-start short:gap-4 xl:max-h-(--page-room)">
        <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
            <h2 class="mt-1 text-xl font-bold">New category</h2>

            <form class="mt-6 space-y-4 short:mt-3 short:space-y-3" method="POST" action="{{ route('categories.store') }}">
                @csrf
                <div>
                    <label class="text-sm font-bold text-slate-700" for="category_name">Category name</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="category_name" name="category_name" value="{{ old('category_name') }}" maxlength="100" required>
                </div>
                <x-button class="w-full" type="submit" icon="plus">Add category</x-button>
            </form>
        </section>

        {{-- Phones already show each count in the list below, so the chart is for wider screens. --}}
        @if ($categories->sum('products_count') > 0)
            @php
                $chartRows = $categories->where('products_count', '>', 0)->sortByDesc('products_count')->take(8);
                $mostProducts = $chartRows->max('products_count');
                $emptyCount = $categories->where('products_count', 0)->count();
            @endphp
            <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card max-lg:hidden sm:p-6 xl:relative xl:min-h-0 xl:overflow-y-auto" aria-labelledby="category-chart">
                <h2 id="category-chart" class="text-lg font-bold">Products per category</h2>
                <ul class="mt-4 space-y-3.5">
                    @foreach ($chartRows as $row)
                        <li>
                            <div class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="truncate font-semibold text-slate-700">{{ $row->category_name }}</span>
                                <span class="font-bold tabular-nums text-slate-900">{{ $row->products_count }}</span>
                            </div>
                            <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-rose-50" aria-hidden="true">
                                <div class="grow-bar h-full rounded-full bg-rose-500" style="--i: {{ $loop->index }}; width: {{ round($row->products_count / $mostProducts * 100, 1) }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($emptyCount > 0)
                    <p class="mt-4 text-xs font-medium text-slate-500">{{ $emptyCount }} {{ $emptyCount === 1 ? 'category has' : 'categories have' }} no products yet.</p>
                @endif
            </section>
        @endif
        </div>

        {{-- A long list scrolls inside its card, so the form and chart beside it stay in view. --}}
        <section class="min-w-0 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6 xl:flex xl:max-h-(--page-room) xl:min-h-0 xl:flex-col">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h2 class="mt-1 text-xl font-bold">Categories</h2>
                </div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">{{ $categories->count() }} total</span>
            </div>

            @if ($categories->isEmpty())
                <x-empty-state mood="waving" title="No categories yet">No categories have been created yet.</x-empty-state>
            @else
                {{-- Phones, tablets and small laptops: compact rows; each opens rename and on/off. --}}
                <ul class="mt-4 divide-y divide-rose-100 xl:hidden" aria-label="Categories">
                    @foreach ($categories as $category)
                        <x-list-row :saved="\App\Services\StoreActivityRecorder::wasJustSaved('category', $category->id)" :sheet="'category-sheet-'.$category->id">
                            <x-slot:media>
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-500"><x-icon name="tag" /></span>
                            </x-slot:media>
                            {{ $category->category_name }}
                            <x-slot:subtitle>{{ $category->products_count }} {{ Str::plural('product', $category->products_count) }}</x-slot:subtitle>
                            <x-slot:aside><x-status-badge :status="$category->status" /></x-slot:aside>
                            <x-slot:sheet_content>
                                <x-action-sheet :id="'category-sheet-'.$category->id" :title="$category->category_name" :subtitle="$category->products_count.' '.Str::plural('product', $category->products_count)">
                                    <form class="grid gap-2" method="POST" action="{{ route('categories.update', $category) }}" data-rename-form>
                                        @csrf
                                        @method('PUT')
                                        <label class="text-sm font-bold text-slate-700" for="sheet_category_name_{{ $category->id }}">Category name</label>
                                        <input class="w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="sheet_category_name_{{ $category->id }}" name="category_name" value="{{ $category->category_name }}" maxlength="100" required>
                                        <input type="hidden" name="status" value="{{ $category->status }}">
                                        <x-button class="w-full" size="lg" type="submit" variant="outline" icon="check">Save</x-button>
                                    </form>
                                    <form method="POST" action="{{ route('categories.status', $category) }}" @if ($category->status === 'active') onsubmit="return confirm('Deactivate this category?');" data-confirm="It will no longer appear in the Category list when adding or editing products. Existing products keep it, and you can activate it again any time." data-confirm-title="Deactivate {{ $category->category_name }}?" data-confirm-label="Deactivate" @endif>
                                        @csrf
                                        @method('PATCH')
                                        <x-button class="w-full" size="lg" type="submit" :variant="$category->status === 'active' ? 'caution' : 'good'" :icon="$category->status === 'active' ? 'power' : 'check'">{{ $category->status === 'active' ? 'Deactivate' : 'Activate' }}</x-button>
                                    </form>
                                </x-action-sheet>
                            </x-slot:sheet_content>
                        </x-list-row>
                    @endforeach
                </ul>

                <div class="relative mt-6 min-h-0 overflow-auto short:mt-3 max-xl:hidden">
                    <table class="stack-table w-full min-w-[620px] text-left text-sm">
                        <thead class="sticky top-0 z-10 border-b border-rose-200 bg-rose-50 text-xs font-semibold text-rose-800/80">
                            <tr>
                                <th class="px-3 py-3">Name</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Products</th>
                                <th class="px-3 py-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rose-200/80">
                            @foreach ($categories as $category)
                                <tr @if (\App\Services\StoreActivityRecorder::wasJustSaved('category', $category->id)) data-just-saved @endif>
                                    <td data-label="Name" class="px-3 py-3">
                                        <form class="flex flex-wrap items-center gap-2" method="POST" action="{{ route('categories.update', $category) }}" data-rename-form>
                                            @csrf
                                            @method('PUT')
                                            <label class="sr-only" for="category_name_{{ $category->id }}">Category name</label>
                                            <input class="w-44 rounded-xl border border-rose-200 bg-surface px-3 py-2 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-2 focus:ring-rose-100" type="text" id="category_name_{{ $category->id }}" name="category_name" value="{{ $category->category_name }}" maxlength="100" required>
                                            <input type="hidden" name="status" value="{{ $category->status }}">
                                            <x-button type="submit" size="sm" variant="outline" icon="check">Save</x-button>
                                        </form>
                                    </td>
                                    <td data-label="Status" class="px-3 py-3"><x-status-badge :status="$category->status" /></td>
                                    <td data-label="Products" class="px-3 py-3 font-bold text-slate-700">{{ $category->products_count }}</td>
                                    <td data-label="Actions" class="px-3 py-3">
                                        <form method="POST" action="{{ route('categories.status', $category) }}" @if ($category->status === 'active') onsubmit="return confirm('Deactivate this category?');" data-confirm="It will no longer appear in the Category list when adding or editing products. Existing products keep it, and you can activate it again any time." data-confirm-title="Deactivate {{ $category->category_name }}?" data-confirm-label="Deactivate" @endif>
                                            @csrf
                                            @method('PATCH')
                                            <x-button type="submit" size="sm" :variant="$category->status === 'active' ? 'caution' : 'good'" :icon="$category->status === 'active' ? 'power' : 'check'">{{ $category->status === 'active' ? 'Deactivate' : 'Activate' }}</x-button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        // Save wakes up only when the name is different, so it is clear which row has a change to keep.
        document.querySelectorAll('[data-rename-form]').forEach((form) => {
            const name = form.elements.category_name;
            const save = form.querySelector('button[type="submit"]');
            const refresh = () => {
                save.disabled = name.value.trim() === '' || name.value.trim() === name.defaultValue.trim();
            };

            name.addEventListener('input', refresh);
            refresh();
        });
    </script>
@endpush
