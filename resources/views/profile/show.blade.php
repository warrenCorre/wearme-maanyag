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
    <div class="grid overflow-hidden rounded-3xl border border-rose-100 bg-white shadow-card sm:grid-cols-[minmax(14rem,35%)_minmax(0,1fr)]">
        @include('profile.photo-dialog', ['editing' => false])
        <div class="flex min-w-0 flex-col">
            <dl class="flex flex-1 flex-col px-5 py-2 sm:px-8">
                @foreach (['Email' => ['mail', $user->email], 'Phone' => ['phone', $user->phone], 'Address' => ['map-pin', $user->address]] as $label => [$icon, $value])
                    <div class="profile-row flex flex-1 flex-col justify-center py-5 first:before:hidden" style="--i: {{ $loop->index }}">
                        <dt class="relative pl-14 text-sm font-medium text-slate-600">
                            <span class="absolute top-1 left-0 grid h-10 w-10 place-items-center rounded-xl bg-rose-50 text-rose-700"><x-icon :name="$icon" class="h-5 w-5" /></span>
                            {{ $label }}
                        </dt>
                        <dd class="mt-1 pl-14 font-bold wrap-anywhere text-slate-900">{{ $value ?: 'Not added' }}</dd>
                    </div>
                @endforeach
            </dl>
            @if ($deviceCount > 0)
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-rose-100 bg-rose-50/50 px-5 py-3 text-sm sm:px-8">
                    <span>Signed in on <strong>{{ $deviceCount }} {{ Str::plural('device', $deviceCount) }}</strong></span>
                    <a class="py-2 font-bold text-rose-700 hover:underline" href="{{ route('profile.settings.edit') }}#devices" aria-label="Manage signed-in devices">Manage</a>
                </div>
            @endif
        </div>
    </div>
@endsection
