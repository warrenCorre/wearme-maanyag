@extends('layouts.auth')

@section('title', 'Forgot Password - Wear Me Maanyag')

@section('content')
    <div class="text-center">
        <h1 class="text-3xl font-bold tracking-tight">Forgot password?</h1>
        <p class="mt-2 text-sm font-medium leading-relaxed text-slate-500">{{ $available ? "Enter your email and we'll send you a link to set a new one." : "The store's email isn't set up yet, so we can't send a link." }}</p>
    </div>

    @if (session('status'))
        <div class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="mt-6 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800" role="alert">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (! $available)
        <div class="mt-6 rounded-2xl border border-rose-200 bg-surface p-6 text-center shadow-card">
            <p class="text-sm font-medium leading-relaxed text-slate-600"><strong class="text-slate-900">Cashier?</strong> Ask the Store Owner to set a new password for you.</p>
            <p class="mt-2 text-sm font-medium leading-relaxed text-slate-600"><strong class="text-slate-900">Store Owner?</strong> Ask whoever manages this app to set up the email.</p>
            <x-button class="mt-6 w-full" size="lg" :href="route('login')">Back to login</x-button>
        </div>
    @else
    <form class="mt-6 rounded-2xl border border-rose-200 bg-surface p-6 shadow-card" method="POST" action="{{ route('password.email') }}">
        @csrf

        <div>
            <label class="block text-sm font-bold" for="email">Email</label>
            <input
                class="mt-2 w-full rounded-xl border border-rose-200 bg-canvas px-4 py-3 text-sm font-medium outline-none transition focus:bg-surface focus:ring-4 focus:ring-rose-200"
                type="email"
                id="email"
                name="email"
                value="{{ old('email') }}"
                placeholder="you@example.com"
                autocomplete="email"
                required
            >
        </div>

        <x-button class="mt-6 w-full" type="submit" size="lg">Send link</x-button>

        <p class="mt-5 text-center text-sm font-medium text-slate-500">
            <a class="font-bold text-rose-600 transition hover:text-rose-600 hover:underline" href="{{ route('login') }}">Back to Login</a>
        </p>
    </form>
    @endif
@endsection
