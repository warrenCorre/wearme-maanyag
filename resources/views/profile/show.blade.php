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
        <div class="profile-cloth overflow-hidden" data-cloth>
            <canvas aria-hidden="true"></canvas>
            <div class="hang-tag" data-hang-tag>
                <div class="hang-tag-card">
                    <p class="font-display text-[15px] font-extrabold leading-tight">{{ $roleLabel }}</p>
                    @if ($joined)
                        <p class="mt-1.5 border-t border-dashed border-rose-300 pt-1.5 text-[11px] font-semibold text-rose-800">Since {{ $joined->format('M Y') }}</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="px-5 pb-6 sm:px-8 sm:pb-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:gap-6">
                <div class="profile-photo -mt-16 shrink-0">
                    <x-user-avatar class="bg-rose-600 font-display text-5xl font-extrabold text-white" :user="$user" data-me-avatar />
                    <button class="absolute bottom-0 right-0 z-10 flex h-11 w-11 items-center justify-center rounded-full border-4 border-white bg-slate-900 text-white transition-colors hover:bg-rose-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" type="button" data-photo-open aria-haspopup="dialog" aria-label="Change photo" title="Change photo">
                        <x-icon name="camera" class="h-[18px] w-[18px]" />
                    </button>
                </div>
                <h2 class="profile-name min-w-0 break-words font-display text-3xl font-extrabold leading-tight tracking-tight text-slate-900 sm:pb-1 sm:text-4xl"><span>{{ $user->name }}</span></h2>
            </div>

            <dl class="mt-8 grid sm:grid-cols-2 sm:gap-x-10 xl:grid-cols-4">
                @foreach ($details as $label => $value)
                    <div class="profile-row min-w-0 py-4" style="--i: {{ $loop->index }}">
                        <dt class="text-xs font-semibold text-slate-500">{{ $label }}</dt>
                        <dd class="mt-1 break-words text-base font-bold text-slate-900">
                            @if ($label === 'Logged in on')
                                <a class="rounded underline decoration-rose-300 underline-offset-4 transition-colors hover:text-rose-700 hover:decoration-rose-600" href="{{ route('profile.settings.edit') }}">{{ $value }}</a>
                            @else
                                {{ $value }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    <dialog class="photo-dialog m-auto w-[min(24rem,calc(100vw-1.5rem))] rounded-3xl border border-rose-100 bg-white p-5 shadow-lift backdrop:bg-slate-950/60 sm:p-6" data-photo-dialog aria-labelledby="photo-dialog-title">
        <div class="flex items-center justify-between gap-4">
            <h2 class="text-lg font-bold text-slate-900" id="photo-dialog-title">Profile photo</h2>
            <x-button variant="outline" size="sm" data-photo-choose autofocus>Choose</x-button>
        </div>

        <div class="photo-stage mx-auto mt-5 aspect-square w-full max-w-72 overflow-hidden rounded-2xl bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" data-photo-stage tabindex="0" role="group" aria-label="Photo. Choose one, then drag it or use the arrow keys to position it.">
            <canvas width="576" height="576"></canvas>
            <div class="absolute inset-0 flex flex-col items-center justify-center gap-3 p-6 text-center" data-photo-empty>
                <x-user-avatar class="h-24 w-24 bg-rose-600 font-display text-4xl font-extrabold text-white" :user="$user" />
                <p class="text-sm font-semibold text-slate-600">Drop a photo here, or click to choose one.</p>
            </div>
        </div>

        <label class="mx-auto mt-4 flex max-w-72 items-center gap-3 text-xs font-bold text-slate-600">
            Zoom
            <input class="w-full accent-rose-600 disabled:opacity-40" type="range" min="1" max="4" step="0.01" value="1" data-photo-zoom disabled>
        </label>
        <p class="mt-3 text-center text-xs font-semibold text-rose-700" data-photo-error role="alert" hidden></p>

        <form method="POST" action="{{ route('profile.photo.update') }}" enctype="multipart/form-data" data-photo-form>
            @csrf
            <input class="hidden" type="file" name="photo" accept="image/jpeg,image/png,image/webp" aria-label="Photo file" tabindex="-1">
        </form>

        <x-form-actions class="mt-5">
            @if ($user->photoUrl())
                <form class="mr-auto" method="POST" action="{{ route('profile.photo.destroy') }}">
                    @csrf
                    @method('DELETE')
                    <x-button type="submit" variant="caution" aria-label="Remove photo">Remove</x-button>
                </form>
            @endif
            <x-button variant="outline" data-photo-close>Cancel</x-button>
            <x-button icon="check" data-photo-save :disabled="true">Save</x-button>
        </x-form-actions>
    </dialog>
@endsection
