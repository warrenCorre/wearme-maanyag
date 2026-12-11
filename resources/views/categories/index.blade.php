@extends('layouts.app')

@section('title', 'Category Configuration - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Category Configuration')
@section('page_description', 'Create and manage the categories you pick from when adding products.')

@section('header_actions')
    <a class="rounded-full border border-rose-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" href="{{ route('products.index') }}">Back to Products</a>
@endsection

@section('content')
    <div class="grid gap-6 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.6fr)]">
        <section class="min-w-0 rounded-3xl border border-rose-100 bg-white p-6 shadow-card">
            <p class="text-sm font-bold text-rose-600">New category</p>
            <h2 class="mt-1 text-xl font-bold">Add Category</h2>

            <form class="mt-6 space-y-4" method="POST" action="{{ route('categories.store') }}">
                @csrf
                <div>
                    <label class="text-sm font-bold text-slate-700" for="category_name">Category Name</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="category_name" name="category_name" value="{{ old('category_name') }}" maxlength="100" required>
                </div>
                <button class="w-full rounded-full border border-rose-600 bg-rose-600 px-5 py-2.5 text-sm font-bold text-white shadow-card transition hover:bg-rose-700 hover:shadow-lift" type="submit">Add Category</button>
            </form>
        </section>

        <section class="min-w-0 rounded-3xl border border-rose-100 bg-white p-6 shadow-card">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <p class="text-sm font-bold text-rose-600">Product labels</p>
                    <h2 class="mt-1 text-xl font-bold">Existing Categories</h2>
                </div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">{{ $categories->count() }} total</span>
            </div>

            @if ($categories->isEmpty())
                <x-empty-state mood="waving" title="No categories yet">No categories have been created yet.</x-empty-state>
            @else
                <div class="mt-6 overflow-x-auto">
                    <table class="stack-table w-full min-w-[620px] text-left text-sm">
                        <thead class="border-b border-rose-200 bg-rose-50/60 text-xs font-bold uppercase tracking-wider text-rose-800/70">
                            <tr>
                                <th class="px-3 py-3">Name</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Products</th>
                                <th class="px-3 py-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rose-200/80">
                            @foreach ($categories as $category)
                                <tr>
                                    <td data-label="Name" class="px-3 py-4 align-top">
                                        <form class="flex flex-wrap items-center gap-2" method="POST" action="{{ route('categories.update', $category) }}">
                                            @csrf
                                            @method('PUT')
                                            <label class="sr-only" for="category_name_{{ $category->id }}">Category Name</label>
                                            <input class="w-44 rounded-xl border border-rose-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-2 focus:ring-rose-100" type="text" id="category_name_{{ $category->id }}" name="category_name" value="{{ $category->category_name }}" maxlength="100" required>
                                            <input type="hidden" name="status" value="{{ $category->status }}">
                                            <button class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700 transition hover:border-rose-400 hover:text-rose-700" type="submit">Save</button>
                                        </form>
                                    </td>
                                    <td data-label="Status" class="px-3 py-4 align-top"><span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $category->status === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">{{ ucfirst($category->status) }}</span></td>
                                    <td data-label="Products" class="px-3 py-4 align-top font-bold text-slate-700">{{ $category->products_count }}</td>
                                    <td data-label="Actions" class="px-3 py-4 align-top">
                                        <form method="POST" action="{{ route('categories.status', $category) }}" @if ($category->status === 'active') onsubmit="return confirm('Deactivate this category?');" data-confirm="It will no longer appear in the Category list when adding or editing products. Existing products keep it, and you can activate it again any time." data-confirm-title="Deactivate {{ $category->category_name }}?" data-confirm-label="Deactivate" @endif>
                                            @csrf
                                            @method('PATCH')
                                            <button class="rounded-lg px-3 py-2 text-xs font-bold transition {{ $category->status === 'active' ? 'bg-rose-50 text-rose-700 hover:bg-rose-100' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}" type="submit">{{ $category->status === 'active' ? 'Deactivate' : 'Activate' }}</button>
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
