@extends('layouts.auth')

@section('title', 'Reset Password - Wear Me Maanyag')

@section('content')
    <div class="text-center">
        <h1 class="text-3xl font-bold tracking-tight">{{ $works ? 'Set a new password' : 'This link no longer works' }}</h1>
        <p class="mt-2 text-sm font-medium leading-relaxed text-slate-500">{{ $works ? 'Your other devices will be signed out afterwards.' : 'It has expired or was already used. Links work once, for 60 minutes.' }}</p>
    </div>

    @if ($works && $errors->any())
        <div class="mt-6 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800" role="alert">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (! $works)
        <div class="mt-6 rounded-2xl border border-rose-200 bg-surface p-6 text-center shadow-card">
            <x-button class="w-full" size="lg" :href="route('password.request')">Get a new link</x-button>
            <p class="mt-5 text-sm font-medium text-slate-500"><a class="font-bold text-rose-600 transition hover:underline" href="{{ route('login') }}">Back to Login</a></p>
        </div>
    @else
    <form class="mt-6 rounded-2xl border border-rose-200 bg-surface p-6 shadow-card" method="POST" action="{{ route('password.update') }}">
        @csrf

        <input type="hidden" name="token" value="{{ $token }}">

        <div>
            <label class="block text-sm font-bold" for="email">Email</label>
            <input
                class="mt-2 w-full rounded-xl border border-rose-200 bg-canvas px-4 py-3 text-sm font-medium outline-none transition focus:bg-surface focus:ring-4 focus:ring-rose-200"
                type="email"
                id="email"
                name="email"
                value="{{ old('email', $email) }}"
                autocomplete="email"
                required
            >
        </div>

        <div class="mt-5">
            <label class="block text-sm font-bold" for="password">New password</label>
            <input
                class="mt-2 w-full rounded-xl border border-rose-200 bg-canvas px-4 py-3 text-sm font-medium outline-none transition focus:bg-surface focus:ring-4 focus:ring-rose-200"
                type="password"
                id="password"
                name="password"
                placeholder="New password"
                minlength="10"
                autocomplete="new-password"
                aria-describedby="password-rules"
                required
            >
            <p class="mt-2 text-xs font-medium text-slate-500" id="password-rules">At least 10 characters, with letters and numbers.</p>
        </div>

        <div class="mt-5">
            <label class="block text-sm font-bold" for="password_confirmation">Confirm new password</label>
            <input
                class="mt-2 w-full rounded-xl border border-rose-200 bg-canvas px-4 py-3 text-sm font-medium outline-none transition focus:bg-surface focus:ring-4 focus:ring-rose-200"
                type="password"
                id="password_confirmation"
                name="password_confirmation"
                placeholder="Same password again"
                autocomplete="new-password"
                required
            >
        </div>

        <x-button class="mt-6 w-full" type="submit" size="lg">Save password</x-button>

        <p class="mt-5 text-center text-sm font-medium text-slate-500">
            <a class="font-bold text-rose-600 transition hover:text-rose-600 hover:underline" href="{{ route('login') }}">Back to Login</a>
        </p>
    </form>
    @endif
@endsection
