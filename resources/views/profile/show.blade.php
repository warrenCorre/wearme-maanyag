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
    @php
        $roleLabel = str_replace('_', ' ', $user->role);
        $details = [
            ['label' => 'Full Name', 'value' => $user->name, 'icon' => 'user-check'],
            ['label' => 'Email', 'value' => $user->email, 'icon' => 'mail'],
            ['label' => 'Phone', 'value' => $user->phone ?: '—', 'icon' => 'phone'],
            ['label' => 'Address', 'value' => $user->address ?: '—', 'icon' => 'map-pin'],
        ];
    @endphp

    <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="reveal overflow-hidden rounded-3xl border border-rose-100 bg-white shadow-card">
            <div class="relative h-28 bg-gradient-to-r from-rose-600 via-rose-500 to-rose-300">
                <span class="pointer-events-none absolute -right-10 -top-12 h-40 w-40 rounded-full bg-white/10" aria-hidden="true"></span>
                <span class="pointer-events-none absolute bottom-[-3rem] left-1/3 h-28 w-28 rounded-full bg-white/10" aria-hidden="true"></span>
            </div>
            <div class="relative px-6 pb-6">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                    <div class="flex h-24 w-24 shrink-0 items-center justify-center -mt-12 rounded-full bg-rose-600 font-display text-4xl font-extrabold text-white shadow-lift ring-4 ring-white">
                        {{ strtoupper(substr($user->name, 0, 1)) }}
                    </div>
                    <div class="min-w-0 sm:pt-3">
                        <h2 class="truncate font-display text-2xl font-extrabold text-slate-900">{{ $user->name }}</h2>
                        <div class="mt-1.5 flex flex-wrap items-center gap-2 text-sm font-medium text-slate-500">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-2.5 py-1 text-xs font-bold capitalize text-rose-700 ring-1 ring-rose-200">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>{{ $roleLabel }}
                            </span>
                            @if ($user->created_at)
                                <span>Member since {{ $user->created_at->timezone('Asia/Manila')->format('F Y') }}</span>
                            @endif
                        </div>
                    </div>
                </div>

                <dl class="mt-6 grid gap-3 border-t border-rose-100 pt-6 md:grid-cols-2">
                    @foreach ($details as $detail)
                        <div class="flex min-w-0 items-start gap-3 rounded-2xl border border-rose-100 bg-rose-50/40 p-4">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-rose-600 ring-1 ring-rose-100"><x-icon :name="$detail['icon']" /></span>
                            <div class="min-w-0">
                                <dt class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ $detail['label'] }}</dt>
                                <dd class="mt-1 break-words text-sm font-semibold text-slate-900">{{ $detail['value'] }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        <aside class="space-y-5">
            <section class="reveal rounded-3xl border border-rose-100 bg-white p-6 shadow-card">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-100 text-rose-600"><x-icon name="shield" /></span>
                    <div>
                        <h3 class="font-display text-base font-bold text-slate-900">Account security</h3>
                        <p class="text-xs font-medium text-slate-500">Role: <span class="capitalize">{{ $roleLabel }}</span></p>
                    </div>
                </div>
                <p class="mt-4 text-sm font-medium leading-relaxed text-slate-600">Keep your email current and change your password from time to time. Only you can edit your own profile.</p>
                <a class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-full border border-rose-200 bg-white px-4 py-2.5 text-sm font-bold text-rose-700 transition hover:bg-rose-50" href="{{ route('profile.edit') }}">
                    <x-icon name="pencil" class="h-4 w-4" /> Edit details or password
                </a>
            </section>

            @if ($user->role === 'store_owner')
                <a class="reveal group flex items-center gap-4 rounded-3xl border border-rose-100 bg-white p-5 shadow-card transition hover:shadow-lift" href="{{ route('assistant.index') }}">
                    <x-maanyag-avatar class="group-hover:hidden" size="56" framed aria-hidden="true" />
                    <x-maanyag-avatar class="hidden group-hover:block" mood="waving" size="56" framed aria-hidden="true" />
                    <div class="min-w-0">
                        <p class="font-display text-base font-bold text-slate-900">Need a quick summary?</p>
                        <p class="mt-0.5 text-xs font-medium text-slate-500">Ask Maanyag about today's sales or low stock.</p>
                    </div>
                </a>
            @endif
        </aside>
    </div>
@endsection
