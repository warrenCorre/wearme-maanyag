@extends('layouts.app')

@section('title', 'My Profile - Wear Me Maanyag')
@section('page_title', 'My profile')
@section('page_description', 'View your account details.')

@section('header_actions')
    <div class="flex items-center gap-2">
        <x-button icon="pencil" :href="route('profile.edit')" aria-label="Edit profile">Edit</x-button>
        <x-icon-button class="h-10! w-10! rounded-full! border border-rose-200 bg-white hover:border-rose-300" icon="settings" label="Settings" :href="route('profile.settings.edit')" />
    </div>
@endsection

@section('content')
    @php
        $roleLabel = $user->isStoreOwner() ? 'Store Owner' : 'Cashier';
        $joined = $user->created_at?->timezone('Asia/Manila');
        $details = [
            ['label' => 'Full name', 'value' => $user->name, 'icon' => 'user-check'],
            ['label' => 'Email', 'value' => $user->email, 'icon' => 'mail'],
            ['label' => 'Phone', 'value' => $user->phone ?: '—', 'icon' => 'phone'],
            ['label' => 'Address', 'value' => $user->address ?: '—', 'icon' => 'map-pin'],
        ];
    @endphp

    <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="reveal min-w-0 overflow-hidden rounded-3xl border border-rose-100 bg-white shadow-card">
            @include('profile.identity')

            <div class="px-5 pb-5 sm:px-6 sm:pb-6">
                <dl class="mt-6 grid gap-3 border-t border-rose-100 pt-6 md:grid-cols-2">
                    @foreach ($details as $detail)
                        <div class="profile-row flex min-w-0 items-start gap-3 rounded-2xl border border-rose-100 bg-rose-50/40 p-4" style="--i: {{ $loop->index }}">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-rose-600 ring-1 ring-rose-100"><x-icon :name="$detail['icon']" /></span>
                            <div class="min-w-0">
                                <dt class="text-xs font-semibold text-slate-500">{{ $detail['label'] }}</dt>
                                <dd class="mt-1 wrap-anywhere text-sm font-semibold text-slate-900">{{ $detail['value'] }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        <aside class="flex min-w-0 flex-col gap-5">
            <section class="reveal rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-100 text-rose-600"><x-icon name="shield" /></span>
                    <div>
                        <h3 class="font-display text-base font-bold text-slate-900">Account security</h3>
                        <p class="text-xs font-medium text-slate-500">Role: <span class="capitalize">{{ $roleLabel }}</span></p>
                    </div>
                </div>
                <p class="mt-4 text-sm font-medium leading-relaxed text-slate-600">{{ $user->isStoreOwner() ? 'Keep your email current so you can reset a forgotten password.' : 'Tell the Store Owner if your email changes, so you can still reset your password.' }}</p>
            </section>

            {{-- The second card fills the column, so both sides of the page end on the same line. --}}
            @if ($user->isStoreOwner())
                <a class="reveal group flex-1 rounded-3xl border border-rose-100 bg-white p-5 shadow-card transition hover:border-rose-300 sm:p-6" href="{{ route('assistant.index') }}">
                    <div class="flex items-center gap-2.5">
                        <x-maanyag-avatar class="group-hover:hidden" size="56" aria-hidden="true" />
                        <x-maanyag-avatar class="hidden group-hover:block" mood="waving" size="56" aria-hidden="true" />
                        <div class="min-w-0">
                            <h3 class="font-display text-base font-bold text-slate-900">Need a quick summary?</h3>
                            <p class="text-xs font-medium text-slate-500">Ask Maanyag</p>
                        </div>
                    </div>
                    <p class="mt-4 text-sm font-medium leading-relaxed text-slate-600">Busy day? Ask how sales are going, what is running low or what is still unpaid, in your own words. Maanyag checks your store records and only reads them, so nothing in your store changes.</p>
                </a>
            @else
                <section class="reveal flex-1 rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-100 text-rose-600"><x-icon name="user-check" /></span>
                        <div>
                            <h3 class="font-display text-base font-bold text-slate-900">About your profile</h3>
                            <p class="text-xs font-medium text-slate-500">Who you are in the store</p>
                        </div>
                    </div>
                    <p class="mt-4 text-sm font-medium leading-relaxed text-slate-600">This is how the store knows you. Your name goes on the receipts of the sales you record. Keep your phone and address up to date so the Store Owner can reach you.</p>
                </section>
            @endif
        </aside>
    </div>

    @include('profile.photo-dialog', ['editing' => false])
@endsection
