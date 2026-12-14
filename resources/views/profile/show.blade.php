@extends('layouts.app')

@section('title', 'My Profile - Wear Me Maanyag')
@section('page_title', 'My profile')

@section('header_actions')
    <div class="flex items-center gap-2">
        <x-button icon="pencil" :href="route('profile.edit')" aria-label="Edit profile">Edit</x-button>
        <x-icon-button class="h-10! w-10! rounded-full! border border-rose-200 bg-white hover:border-rose-300" icon="settings" label="Settings" :href="route('profile.settings.edit')" />
    </div>
@endsection

@section('content')
    <div class="mt-4 overflow-hidden rounded-3xl border border-rose-100 bg-white shadow-card">
        @include('profile.identity', ['editing' => false])

        <dl class="profile-details">
            @foreach (['Email' => $user->email, 'Phone' => $user->phone, 'Address' => $user->address] as $label => $value)
                <div class="profile-row" style="--i: {{ $loop->index }}">
                    <dt class="text-xs font-semibold text-slate-500">{{ $label }}</dt>
                    <dd class="mt-1.5 text-base font-bold wrap-anywhere text-slate-900">{{ $value ?: 'Not added' }}</dd>
                </div>
            @endforeach
            @if ($deviceCount > 0)
                <div class="profile-row" style="--i: 3">
                    <dt class="text-xs font-semibold text-slate-500">Signed in on</dt>
                    <dd class="mt-1.5 flex flex-wrap items-baseline justify-between gap-x-4 text-base font-bold text-slate-900">
                        {{ $deviceCount }} {{ Str::plural('device', $deviceCount) }}
                        <a class="rounded text-sm text-rose-700 underline decoration-rose-300 underline-offset-4 transition-colors hover:decoration-rose-700" href="{{ route('profile.settings.edit') }}#devices" aria-label="Manage signed-in devices">Manage</a>
                    </dd>
                </div>
            @endif
        </dl>
    </div>

    @include('profile.photo-dialog', ['editing' => false])
@endsection
