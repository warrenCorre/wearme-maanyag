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

    @if (request()->boolean('timeout') && $errors->isEmpty())
        <div class="mt-6 rounded-xl border border-rose-200 bg-surface px-4 py-3 text-center text-sm font-semibold text-slate-700" role="status">You were logged out because nobody was using the page.</div>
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

    <form class="signin-card mt-6 rounded-2xl border border-rose-200 bg-surface p-6 shadow-card" method="POST" action="{{ route('login.authenticate') }}">
        @csrf

        <div>
            <label class="block text-sm font-bold" for="email">Email</label>
            <input
                class="mt-2 w-full rounded-xl border border-rose-200 bg-canvas px-4 py-3 text-sm font-medium outline-none transition focus:bg-surface focus:ring-4 focus:ring-rose-200"
                type="email"
                id="email"
                name="email"
                value="{{ old('email', session('signin_email')) }}"
                placeholder="you@example.com"
                autocomplete="username"
                required
            >
        </div>

        <div class="mt-5">
            <label class="block text-sm font-bold" for="password">Password</label>
            <input
                class="mt-2 w-full rounded-xl border border-rose-200 bg-canvas px-4 py-3 text-sm font-medium outline-none transition focus:bg-surface focus:ring-4 focus:ring-rose-200"
                type="password"
                id="password"
                name="password"
                placeholder="Your password"
                autocomplete="current-password"
                required
            >
        </div>

        <x-button class="mt-6 w-full" type="submit" size="lg" data-busy="Logging in…">Login</x-button>

        <p class="mt-5 text-center text-sm font-medium text-slate-500">
            <a class="font-bold text-rose-600 transition hover:text-rose-600 hover:underline" href="{{ route('password.request') }}" data-carry-email>Forgot your password?</a>
        </p>
    </form>
    {{-- What is already typed here is waiting on the next page. It stays in this tab and never goes into the address. --}}
    <script>
        document.querySelector('[data-carry-email]').addEventListener('click', () => {
            try { sessionStorage.setItem('wm.signin-email', document.getElementById('email').value.trim()); } catch (error) {}
        });
    </script>
@endsection
