@extends('layouts.app')

@section('title', 'My Profile - Wear Me Maanyag')
@section('page_title', 'My Profile')
@section('page_description', 'View your account details.')

@section('header_actions')
    <div class="flex flex-wrap gap-3">
        <a class="rounded-full border border-rose-600 bg-rose-600 px-5 py-2.5 text-sm font-bold text-white shadow-card transition hover:bg-rose-700 hover:shadow-lift" href="{{ route('profile.edit') }}">Edit Profile</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="rounded-full border border-rose-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" type="submit">Logout</button>
        </form>
    </div>
@endsection

@section('content')
    <section class="rounded-3xl border border-rose-100 bg-white p-6 shadow-card">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
            <div class="flex h-20 w-20 shrink-0 items-center justify-center rounded-full bg-rose-600 text-3xl font-bold text-white">
                {{ strtoupper(substr($user->name, 0, 1)) }}
            </div>
            <div class="min-w-0">
                <h2 class="truncate text-2xl font-bold">{{ $user->name }}</h2>
                <p class="mt-1 truncate text-sm font-medium text-slate-500">{{ $user->email }}</p>
                <span class="mt-2 inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold capitalize text-slate-700">{{ str_replace('_', ' ', $user->role) }}</span>
            </div>
        </div>

        <dl class="mt-6 grid gap-5 border-t border-rose-100 pt-6 md:grid-cols-2">
            <div>
                <dt class="text-sm font-bold text-slate-700">Full Name</dt>
                <dd class="mt-1 text-sm font-medium text-slate-900">{{ $user->name }}</dd>
            </div>
            <div>
                <dt class="text-sm font-bold text-slate-700">Email</dt>
                <dd class="mt-1 text-sm font-medium text-slate-900">{{ $user->email }}</dd>
            </div>
            <div>
                <dt class="text-sm font-bold text-slate-700">Phone</dt>
                <dd class="mt-1 text-sm font-medium text-slate-900">{{ $user->phone ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-sm font-bold text-slate-700">Address</dt>
                <dd class="mt-1 text-sm font-medium text-slate-900">{{ $user->address ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-sm font-bold text-slate-700">Role</dt>
                <dd class="mt-1 text-sm font-medium capitalize text-slate-900">{{ str_replace('_', ' ', $user->role) }}</dd>
            </div>
        </dl>
    </section>
@endsection
