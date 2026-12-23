@extends('layouts.auth')

@section('title', 'Forgot Password - Wear Me Maanyag')

@section('content')
    <div class="text-center">
        <h1 class="text-3xl font-bold tracking-tight">{{ $sentTo ? 'Check your email' : 'Forgot password?' }}</h1>
        <p class="mt-2 text-sm font-medium leading-relaxed text-balance text-slate-500">@if ($sentTo) If an active account uses <strong class="wrap-anywhere text-slate-900">{{ $sentTo }}</strong>, a link is on its way. @else {{ $available ? "Enter your email and we'll send you a link to set a new one." : "The store's email isn't set up yet, so we can't send a link." }} @endif</p>
    </div>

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
    @elseif ($sentTo)
        <div class="signin-card relative mt-12 rounded-2xl border border-rose-200 bg-surface p-6 pt-11 shadow-card">
            {{-- Sits on the card's edge, so it adds little height. --}}
            <span class="absolute inset-x-0 -top-7 mx-auto flex h-14 w-14 items-center justify-center rounded-full border border-rose-200 bg-rose-100 text-rose-600 signin-pop" aria-hidden="true"><x-icon name="mail" class="h-7 w-7" /></span>
            <ul class="space-y-2.5 text-sm font-medium leading-relaxed text-slate-600">
                <li class="flex gap-2.5"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />Open the link in the email to set a new password.</li>
                <li class="flex gap-2.5"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />Can't find it? Check your spam folder too.</li>
                <li class="flex gap-2.5"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />The newest link works once, for 60 minutes.</li>
            </ul>
            <form class="mt-6" method="POST" action="{{ route('password.email') }}">
                @csrf
                <input type="hidden" name="email" value="{{ $sentTo }}">
                <x-button class="w-full tabular-nums" type="submit" size="lg" variant="outline" data-busy="Sending…" data-send-again data-wait="{{ $wait }}">Send again</x-button>
            </form>
            <p class="mt-5 flex justify-center gap-5 text-center text-sm">
                <a class="font-bold text-rose-600 transition hover:underline" href="{{ route('password.request', ['new' => 1]) }}">Use another email</a>
                <a class="font-bold text-rose-600 transition hover:underline" href="{{ route('login') }}">Back to Login</a>
            </p>
        </div>
        <script>
            (() => {
                const button = document.querySelector('[data-send-again]');
                const readyAt = Date.now() + Number(button.dataset.wait) * 1000;
                const count = () => {
                    const left = Math.ceil((readyAt - Date.now()) / 1000);
                    button.disabled = left > 0;
                    button.textContent = left > 0 ? `Send again in ${left}s` : 'Send again';

                    if (left > 0) {
                        setTimeout(count, 250);
                    }
                };
                count();
            })();
        </script>
    @else
    <form class="signin-card mt-6 rounded-2xl border border-rose-200 bg-surface p-6 shadow-card" method="POST" action="{{ route('password.email') }}">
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
                autocomplete="username"
                required
            >
        </div>

        <x-button class="mt-6 w-full" type="submit" size="lg" data-busy="Sending…">Send link</x-button>

        <p class="mt-5 text-center text-sm font-medium text-slate-500">
            <a class="font-bold text-rose-600 transition hover:text-rose-600 hover:underline" href="{{ route('login') }}">Back to Login</a>
        </p>
    </form>
    <script>
        try {
            const field = document.getElementById('email');
            field.value ||= sessionStorage.getItem('wm.signin-email') ?? '';
            sessionStorage.removeItem('wm.signin-email');
        } catch (error) {}
    </script>
    @endif
@endsection
