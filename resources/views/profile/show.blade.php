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
        $details = array_filter([
            'Email' => $user->email,
            'Phone' => $user->phone ?: 'Not added',
            'Address' => $user->address ?: 'Not added',
            'Logged in on' => $deviceCount > 0 ? $deviceCount.' '.Str::plural('device', $deviceCount) : null,
        ]);
    @endphp

    <section class="mt-4 overflow-hidden rounded-3xl border border-rose-100 bg-white shadow-card">
        @include('profile.identity')

        <div class="px-5 pb-6 sm:px-8 sm:pb-8">
            <dl class="mt-8 grid sm:grid-cols-2 sm:gap-x-8 xl:grid-cols-[1.35fr_0.8fr_1.25fr_0.6fr]">
                @foreach ($details as $label => $value)
                    <div class="profile-row min-w-0 py-4" style="--i: {{ $loop->index }}">
                        <dt class="text-xs font-semibold text-slate-500">{{ $label }}</dt>
                        <dd class="mt-1 wrap-anywhere text-sm font-bold sm:text-base text-slate-900">
                            @if ($label === 'Logged in on')
                                <a class="rounded underline decoration-rose-300 underline-offset-4 transition-colors hover:text-rose-700 hover:decoration-rose-600" href="{{ route('profile.settings.edit') }}#devices" aria-label="Manage signed-in devices">{{ $value }}</a>
                            @else
                                {{ $value }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    @include('profile.photo-dialog', ['editing' => false])
@endsection
