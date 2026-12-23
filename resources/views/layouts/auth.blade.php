<!DOCTYPE html>
{{-- Edge and Mac browsers slide the whole page when a touchpad scrolls past its end, which showed where the circles stop. --}}
<html class="pointer-fine:overscroll-none" lang="en" data-theme="light" data-scheme="light">
<head>
    <meta charset="UTF-8">
    {{-- Nobody is signed in yet: light, unless someone on this computer chose Dark or Device in Settings. --}}
    <script>(() => { const root = document.documentElement; let theme = 'light'; try { theme = localStorage.getItem('wm.theme') || theme; } catch (error) {} root.dataset.theme = theme; if (theme !== 'device') { root.dataset.scheme = theme === 'dark' ? 'dark' : 'light'; return; } const dark = matchMedia('(prefers-color-scheme: dark)'); const apply = () => { root.dataset.scheme = dark.matches ? 'dark' : 'light'; }; apply(); dark.addEventListener('change', apply); })();</script>
    {{-- A page change the browser cuts short rejects its transition steps; nothing waits on them, so keep them out of the console. --}}
    <script>(() => { const quiet = (event) => { const transition = event.viewTransition; if (transition) { [transition.ready, transition.finished, transition.updateCallbackDone].forEach((step) => step.catch(() => {})); } }; addEventListener('pageswap', quiet); addEventListener('pagereveal', quiet); })();</script>
    {{-- The entrance plays when someone arrives. Between these pages the logo stays, and only the card changes. --}}
    <script>(() => { try { const from = new URL(document.referrer); if (from.origin === location.origin && /^\/(login|forgot-password|reset-password|password-changed|policies)(\/|$)/.test(from.pathname)) { document.documentElement.dataset.signin = 'inside'; } } catch (error) {} })();</script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, interactive-widget=resizes-content">
    <title>@yield('title', 'Wear Me Maanyag')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/webp" href="{{ asset('images/wear-me-maanyag-logo.webp') }}">
    @vite('resources/css/app.css')
</head>

<body class="min-h-dvh text-slate-900">
    {{-- dvh, not screen: a phone's own bars and keyboard are not part of the page, so the last line stays in view. --}}
    <div class="signin-page relative flex min-h-dvh flex-col items-center justify-center overflow-hidden px-5 py-8 sm:px-8 sm:py-10">
        <div class="signin-circle pointer-events-none absolute -right-24 -top-24 h-96 w-96 rounded-full bg-rose-200/50" aria-hidden="true"></div>
        <div class="signin-circle pointer-events-none absolute -bottom-32 -left-24 h-[28rem] w-[28rem] rounded-full bg-rose-200/40" aria-hidden="true"></div>

        {{-- A page to read (@section('wide', true)) gets the room of a laptop and a smaller logo; forms stay narrow. --}}
        <main @class(['relative z-10 w-full max-w-md', 'sm:max-w-2xl lg:max-w-6xl' => View::hasSection('wide')])>
            <img @class(['signin-logo mx-auto h-28 w-28 drop-shadow-md sm:h-36 sm:w-36', 'lg:h-[4.5rem] lg:w-[4.5rem]' => View::hasSection('wide')]) src="{{ asset('images/wear-me-maanyag-logo.webp') }}" alt="Wear Me Maanyag logo" width="144" height="144">

            <div @class(['signin-content mt-6', 'lg:mt-3' => View::hasSection('wide')])>
                @yield('content')
            </div>
        </main>

        <p @class(['signin-footer relative z-10 mt-6 text-xs font-medium text-slate-500 sm:mt-10', 'lg:mt-3' => View::hasSection('wide')])>&copy; {{ date('Y') }} Wear Me Maanyag Thrift Store @unless (request()->routeIs('policies')) &middot; <a class="font-bold text-rose-600 transition hover:underline" href="{{ route('policies') }}">Policies</a> @endunless</p>
    </div>
    <x-password-toggle />
    <x-signin-feedback />
</body>
</html>
