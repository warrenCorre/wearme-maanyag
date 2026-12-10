@extends('layouts.app')

@section('title', 'Edit Profile - Wear Me Maanyag')
@section('page_title', 'Edit Profile')
@section('page_description', 'Update your own name, email, and password.')

@section('header_actions')
    <a class="rounded-full border border-rose-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" href="{{ route('profile.show') }}">Back to Profile</a>
@endsection

@section('content')
    <form class="space-y-6" method="POST" action="{{ route('profile.update') }}">
        @csrf
        @method('PATCH')

        <section class="rounded-3xl border border-rose-100 bg-white p-6 shadow-card">
            <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="user-check" /></div>
                <div>
                    <h2 class="text-lg font-bold">Account details</h2>
                    <p class="text-xs font-medium text-slate-500">Signed in as {{ str_replace('_', ' ', $user->role) }}. Changes apply to your account only.</p>
                </div>
            </div>

            <div class="mt-6 grid gap-5 md:grid-cols-2">
                <div>
                    <label class="text-sm font-bold text-slate-700" for="name">Full Name</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="150" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="email">Email</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="email" id="email" name="email" value="{{ old('email', $user->email) }}" maxlength="150" required>
                </div>
                <div class="md:col-span-2 border-t border-rose-100 pt-5">
                    <p class="text-xs font-bold text-slate-500">Leave blank to keep the current password</p>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="password">New Password (optional)</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password" data-password-strength name="password" minlength="8">
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="password_confirmation">Confirm New Password</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password_confirmation" data-password-match="password" name="password_confirmation" minlength="8">
                </div>
            </div>
        </section>

        <div class="flex flex-wrap items-center justify-end gap-3">
            <button class="rounded-xl border border-rose-600 bg-rose-600 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-rose-700" type="submit">Save Profile</button>
        </div>
    </form>
@endsection
