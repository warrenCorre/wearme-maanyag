@extends('layouts.app')

@section('title', 'Edit Profile - Wear Me Maanyag')
@section('page_title', 'Edit profile')
@section('page_description', 'Update your own name, email, and password.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="route('profile.show')" aria-label="Back to profile">Back</x-button>
@endsection

@section('content')
    <form class="space-y-6" method="POST" action="{{ route('profile.update') }}" data-guard-unsaved>
        @csrf
        @method('PATCH')

        <section class="rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6">
            <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="user-check" /></div>
                <div>
                    <h2 class="text-lg font-bold">Account details</h2>
                    <p class="text-xs font-medium text-slate-500">Signed in as {{ str_replace('_', ' ', $user->role) }}. Changes apply to your account only.</p>
                </div>
            </div>

            <div class="mt-6 grid gap-5 md:grid-cols-2">
                <div>
                    <label class="text-sm font-bold text-slate-700" for="name">Full name</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="150" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="email">Email</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="email" id="email" name="email" value="{{ old('email', $user->email) }}" maxlength="150" required>
                </div>
                <div class="md:col-span-2 border-t border-rose-100 pt-5">
                    <h3 class="text-sm font-bold text-slate-900">Password</h3>
                    <p class="mt-1 text-xs font-medium text-slate-500">Leave the new password blank to keep the one you have. A new password needs at least 10 characters with letters and numbers.</p>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="password">New password (optional)</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password" data-password-strength name="password" minlength="10" autocomplete="new-password">
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="password_confirmation">Confirm new password</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password_confirmation" data-password-match="password" name="password_confirmation" minlength="10" autocomplete="new-password">
                </div>
                <div class="md:col-span-2 border-t border-rose-100 pt-5">
                    <label class="text-sm font-bold text-slate-700" for="current_password">Current password</label>
                    <p class="mt-1 text-xs font-medium text-slate-500" id="current_password_hint">Needed only to change your email or password. Your other signed-in devices will be logged out.</p>
                    <div class="md:w-[calc(50%-0.625rem)]">
                        <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="current_password" name="current_password" autocomplete="current-password" aria-describedby="current_password_hint">
                    </div>
                </div>
            </div>
        </section>

        <div class="flex flex-wrap items-center justify-end gap-3">
            <x-button type="submit" icon="check">Save</x-button>
        </div>
    </form>
@endsection
