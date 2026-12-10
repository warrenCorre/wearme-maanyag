@extends('layouts.app')

@section('title', ($cashier->exists ? 'Edit Cashier' : 'Add Cashier') . ' - Wear Me Maanyag')
@section('page_title', $cashier->exists ? 'Edit Cashier Account' : 'Add Cashier Account')
@section('page_description', 'Set up the login details used by a cashier in the store system.')

@section('header_actions')
    <a class="rounded-full border border-rose-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" href="{{ route('cashiers.index') }}">Back to Cashiers</a>
@endsection

@section('content')
    <form class="space-y-6" method="POST" action="{{ $cashier->exists ? route('cashiers.update', $cashier) : route('cashiers.store') }}">
        @csrf
        @if ($cashier->exists)
            @method('PUT')
        @endif

        <section class="rounded-3xl border border-rose-100 bg-white p-6 shadow-card">
            <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="cashiers" /></div>
                <div>
                    <h2 class="text-lg font-bold">Cashier details</h2>
                    <p class="text-xs font-medium text-slate-500">Cashier Management creates and updates login accounts only.</p>
                </div>
            </div>

            <div class="mt-6 grid gap-5 md:grid-cols-2">
                <div>
                    <label class="text-sm font-bold text-slate-700" for="name">Full Name</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="name" name="name" value="{{ old('name', $cashier->name) }}" maxlength="150" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="email">Email</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="email" id="email" name="email" value="{{ old('email', $cashier->email) }}" maxlength="150" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="phone">Phone</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="phone" name="phone" value="{{ old('phone', $cashier->phone) }}" maxlength="20" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="address">Address</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="address" name="address" value="{{ old('address', $cashier->address ?? 'Wear Me Maanyag Thrift Store') }}" maxlength="255" required>
                </div>
                <div class="md:col-span-2 border-t border-rose-100 pt-5">
                    <p class="text-xs font-bold text-slate-500">{{ $cashier->exists ? 'Leave blank to keep the current password' : 'Login password' }}</p>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="password">Password {{ $cashier->exists ? '(optional)' : '' }}</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password" data-password-strength name="password" minlength="8" {{ $cashier->exists ? '' : 'required' }}>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="password_confirmation">Confirm Password</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password_confirmation" data-password-match="password" name="password_confirmation" minlength="8" {{ $cashier->exists ? '' : 'required' }}>
                </div>
            </div>
        </section>

        <div class="flex flex-wrap items-center justify-end gap-3">
            <a class="rounded-full border border-rose-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-700 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" href="{{ route('cashiers.index') }}">Cancel</a>
            <button class="rounded-xl border border-rose-600 bg-rose-600 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-rose-700" type="submit">{{ $cashier->exists ? 'Save Cashier' : 'Create Cashier' }}</button>
        </div>
    </form>
@endsection
