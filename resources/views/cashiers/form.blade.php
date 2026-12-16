@extends('layouts.app')

@section('title', ($cashier->exists ? 'Edit Cashier' : 'Add Cashier') . ' - Wear Me Maanyag')
@section('page_title', $cashier->exists ? 'Edit cashier account' : 'Add cashier account')
@section('page_description', 'Set up the login details used by a cashier in the store system.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="route('cashiers.index')" aria-label="Back to cashiers">Back</x-button>
@endsection

@section('content')
    <form method="POST" action="{{ $cashier->exists ? route('cashiers.update', $cashier) : route('cashiers.store') }}" data-guard-unsaved>
        @csrf
        @if ($cashier->exists)
            @method('PUT')
        @endif

        <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
            <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="cashiers" /></div>
                <div>
                    <h2 class="text-lg font-bold">Cashier details</h2>
                    <p class="text-xs font-medium text-slate-500">Cashier accounts are for logging in only.</p>
                </div>
            </div>

            <div class="mt-6 grid gap-5 md:grid-cols-2">
                <div>
                    <label class="text-sm font-bold text-slate-700" for="name">Full name</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="name" name="name" value="{{ old('name', $cashier->name) }}" maxlength="150" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="email">Email</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="email" id="email" name="email" value="{{ old('email', $cashier->email) }}" maxlength="150" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="phone">Phone</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="phone" name="phone" value="{{ old('phone', $cashier->phone) }}" maxlength="20" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="address">Address</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="address" name="address" value="{{ old('address', $cashier->address ?? 'Wear Me Maanyag Thrift Store') }}" maxlength="255" required>
                </div>
                <div class="md:col-span-2 border-t border-rose-100 pt-5">
                    <h3 class="text-sm font-bold text-slate-900">Password</h3>
                    <p class="mt-1 text-xs font-medium text-slate-500">{{ $cashier->exists ? 'Leave blank to keep the current one.' : 'The cashier logs in with this.' }} Use at least 10 characters, with letters and numbers.</p>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="password">{{ $cashier->exists ? 'New password' : 'Password' }}</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password" data-password-strength name="password" minlength="10" {{ $cashier->exists ? '' : 'required' }}>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="password_confirmation">Confirm password</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password_confirmation" data-password-match="password" name="password_confirmation" minlength="10" {{ $cashier->exists ? '' : 'required' }}>
                </div>
            </div>

            <x-form-actions class="mt-6">
                <x-button variant="outline" :href="route('cashiers.index')">Cancel</x-button>
                <x-button type="submit" icon="check" data-primary-save>Save</x-button>
            </x-form-actions>
        </section>
    </form>
@endsection

@push('overlays')
    <x-phone-submit-bar label="Save" button="[data-primary-save]" />
@endpush
