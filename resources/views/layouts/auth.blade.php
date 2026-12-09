<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Wear Me Maanyag')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/webp" href="{{ asset('images/wear-me-maanyag-logo.webp') }}">
    @vite('resources/css/app.css')
</head>

<body class="min-h-screen text-slate-900">
    <div class="min-h-screen lg:grid lg:grid-cols-2">
        <aside class="relative hidden overflow-hidden bg-gradient-to-br from-rose-100 via-rose-50 to-white text-slate-900 lg:flex lg:flex-col lg:items-center lg:justify-center lg:p-12">
            <div class="relative z-10 max-w-md text-center">
                <img class="mx-auto h-56 w-56 drop-shadow-lg" src="{{ asset('images/wear-me-maanyag-logo.webp') }}" alt="Wear Me Maanyag logo" width="224" height="224">
                <h1 class="mt-8 text-3xl font-extrabold leading-tight tracking-tight text-rose-800">Manage your store in one place.</h1>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">Products, walk-in and online sales, unpaid balances, receipts, and reports, built for the Wear Me Maanyag team.</p>
            </div>
            <p class="absolute bottom-8 text-xs font-medium text-slate-500">&copy; {{ date('Y') }} Wear Me Maanyag Thrift Store</p>
            <div class="pointer-events-none absolute -right-24 -top-24 h-80 w-80 rounded-full bg-rose-200/50"></div>
            <div class="pointer-events-none absolute -bottom-32 -left-20 h-96 w-96 rounded-full bg-rose-200/40"></div>
        </aside>

        <main class="flex min-h-screen flex-col px-5 py-8 sm:px-10 lg:justify-center lg:px-16">
            <div class="mb-8 flex items-center gap-3 lg:hidden">
                <img class="h-14 w-14 rounded-full" src="{{ asset('images/wear-me-maanyag-logo.webp') }}" alt="Wear Me Maanyag logo" width="64" height="64">
                <p class="font-display text-lg font-extrabold leading-tight text-rose-700">Wear Me Maanyag<span class="block text-xs font-medium text-slate-500">Thrift Store</span></p>
            </div>

            <div class="mx-auto w-full max-w-md">
                @yield('content')
            </div>
        </main>
    </div>
</body>
</html>
