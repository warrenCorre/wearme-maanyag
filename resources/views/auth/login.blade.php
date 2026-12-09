@extends('layouts.auth')

@section('title', 'Login - Wear Me Maanyag')

@section('content')
    <div class="text-center">
        <h1 class="text-3xl font-bold tracking-tight">Welcome back</h1>
        <p class="mt-2 text-sm font-medium text-slate-500">Sign in to your account to continue.</p>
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

    <form class="mt-6 rounded-2xl border border-rose-200 bg-white p-6 shadow-card" method="POST" action="{{ route('login.authenticate') }}">
        @csrf

        <div>
            <label class="block text-sm font-bold" for="email">Email</label>
            <input
                class="mt-2 w-full rounded-xl border border-rose-200 bg-canvas px-4 py-3 text-sm font-medium outline-none transition focus:bg-white focus:ring-4 focus:ring-rose-200"
                type="email"
                id="email"
                name="email"
                value="{{ old('email') }}"
                placeholder="you@example.com"
                autocomplete="email"
                required
            >
        </div>

        <div class="mt-5">
            <label class="block text-sm font-bold" for="password">Password</label>
            <input
                class="mt-2 w-full rounded-xl border border-rose-200 bg-canvas px-4 py-3 text-sm font-medium outline-none transition focus:bg-white focus:ring-4 focus:ring-rose-200"
                type="password"
                id="password"
                name="password"
                placeholder="••••••••"
                autocomplete="current-password"
                required
            >
        </div>

        <button class="mt-6 w-full rounded-xl border border-rose-600 bg-rose-600 px-4 py-3 text-sm font-bold text-white shadow-pop transition hover:-translate-y-0.5 hover:shadow-lift active:translate-y-0 active:shadow-pop" type="submit">
            Login
        </button>

        <p class="mt-5 text-center text-sm font-medium text-slate-500">
            <a class="font-bold text-rose-600 transition hover:text-rose-600 hover:underline" href="{{ route('password.request') }}">Forgot your password?</a>
        </p>
    </form>
@endsection
