@extends('layouts.auth')

@section('title', 'Password Changed - Wear Me Maanyag')

@section('content')
    <div class="text-center" role="status">
        <h1 class="text-3xl font-bold tracking-tight">Password changed</h1>
        <p class="mt-2 text-sm font-medium leading-relaxed text-slate-500">You can log in with your new password now.</p>
    </div>

    <div class="mt-6 rounded-2xl border border-rose-200 bg-surface p-6 text-center shadow-card">
        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700"><x-icon name="check" class="h-7 w-7" /></span>
        <p class="mt-4 text-sm font-medium leading-relaxed text-slate-600">Using another device, like your computer? Close this page and log in there.</p>
        <x-button class="mt-6 w-full" size="lg" :href="route('login')">Log in here</x-button>
    </div>
@endsection
