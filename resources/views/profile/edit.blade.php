@extends('layouts.app')

@php
    $heading = isset($purpose) ? 'Change '.$purpose : 'Edit profile';
    $isOwner = $user->isStoreOwner();
    $back = isset($purpose) ? route('profile.edit') : route('profile.show');
    $field = 'w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100';
@endphp

@section('title', $heading.' - Wear Me Maanyag')
@section('page_title', $heading)
@if (isset($purpose))
    @section('page_description', 'Your other devices will be signed out afterwards.')
@else
    @section('page_description', $isOwner ? 'Update your photo, details and sign-in.' : 'Update your photo, phone, address and password.')
@endif

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="$back">Back</x-button>
@endsection

@section('content')
    @if (isset($purpose))
        <section class="mx-auto mt-4 max-w-lg overflow-hidden rounded-3xl border border-rose-100 bg-surface shadow-card">
            <div class="profile-cloth is-strip" data-cloth>
                <canvas aria-hidden="true"></canvas>
                <div class="hang-tag" data-hang-tag>
                    <div class="hang-tag-card font-display text-[15px] font-extrabold">{{ ! $available ? 'On hold' : ($pending ? 'Step 2 of 2' : 'Step 1 of 2') }}</div>
                </div>
            </div>

            <div class="p-5 sm:p-7">
                @if (! $available)
                    <h2 class="font-display text-xl font-extrabold text-slate-900">Email delivery is unavailable</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">We send a code to your email before changing your {{ $purpose }}, and the store's email isn't set up yet. Nothing has changed. Ask whoever manages this app to set it up.</p>
                @elseif (! $pending)
                    <h2 class="font-display text-xl font-extrabold text-slate-900">Confirm your identity</h2>
                    <p class="mt-2 text-sm leading-relaxed wrap-anywhere text-slate-600">
                        We'll send a six-digit code to <strong class="text-slate-900">{{ $user->email }}</strong>{{ $purpose === 'email' ? ', and another to your new address.' : '.' }}
                    </p>
                    <form method="POST" action="{{ route('profile.verification.send', $purpose) }}" class="mt-6 space-y-5">
                        @csrf
                        @if ($purpose === 'email')
                            <div>
                                <label class="text-sm font-bold text-slate-700" for="new_email">New email</label>
                                <input class="{{ $field }} mt-2" type="email" name="new_email" id="new_email" value="{{ old('new_email') }}" maxlength="150" autocomplete="email" required>
                            </div>
                        @endif
                        <div>
                            <label class="text-sm font-bold text-slate-700" for="current_password">Current password</label>
                            <input class="{{ $field }} mt-2" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                        </div>
                        <x-form-actions>
                            <x-button variant="outline" :href="$back">Cancel</x-button>
                            <x-button type="submit" icon="mail">{{ $purpose === 'email' ? 'Send codes' : 'Send code' }}</x-button>
                        </x-form-actions>
                    </form>
                @else
                    <h2 class="font-display text-xl font-extrabold text-slate-900">{{ $purpose === 'email' ? 'Check both inboxes' : 'Check your email' }}</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">
                        {{ $purpose === 'email' ? 'The codes work' : 'The code works' }} for 10 minutes and up to five tries. Nothing there after a minute?
                        <a class="font-bold text-rose-700 underline decoration-rose-300 underline-offset-4 hover:decoration-rose-700" href="{{ route('profile.verification.show', ['purpose' => $purpose, 'restart' => 1]) }}">Start again</a>.
                    </p>
                    <form method="POST" action="{{ route('profile.verification.confirm', $purpose) }}" class="mt-6 space-y-5">
                        @csrf
                        @method('PATCH')
                        @foreach (array_filter(['code' => $user->email, 'new_code' => $pending['email']]) as $key => $address)
                            <div>
                                <label class="text-sm font-bold wrap-anywhere text-slate-700" for="{{ $key }}">Code sent to {{ $address }}</label>
                                <input class="code-field mt-2" id="{{ $key }}" name="{{ $key }}" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required @if ($loop->first) autofocus @endif>
                            </div>
                        @endforeach
                        @if ($purpose === 'password')
                            <div>
                                <label class="text-sm font-bold text-slate-700" for="password">New password</label>
                                <input class="{{ $field }} mt-2" type="password" id="password" data-password-strength name="password" minlength="10" autocomplete="new-password" aria-describedby="requirements" required>
                                <p class="mt-2 text-xs font-medium text-slate-500" id="requirements">At least 10 characters, with letters and numbers.</p>
                            </div>
                            <div>
                                <label class="text-sm font-bold text-slate-700" for="password_confirmation">Confirm new password</label>
                                <input class="{{ $field }} mt-2" type="password" id="password_confirmation" data-password-match="password" name="password_confirmation" minlength="10" autocomplete="new-password" required>
                            </div>
                        @endif
                        <x-form-actions>
                            <x-button variant="outline" :href="$back">Cancel</x-button>
                            <x-button type="submit" icon="check" aria-label="Save new {{ $purpose }}">Save</x-button>
                        </x-form-actions>
                    </form>
                @endif
            </div>
        </section>
    @else
        @php
            $tile = 'profile-row flex min-w-0 items-start gap-3 rounded-2xl border border-rose-100 bg-rose-50/40 px-4 py-2.5';
            $tileIcon = 'flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-surface text-rose-600 ring-1 ring-rose-100';
            $tileInput = 'mt-1 w-full rounded-xl border border-rose-200 bg-surface px-3 py-1.5 text-sm font-semibold text-slate-900 outline-none transition hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100';
        @endphp

        {{-- The same card as My profile, with the details it lets you change turned into fields. --}}
        <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <form class="reveal min-w-0 overflow-hidden rounded-3xl border border-rose-100 bg-surface shadow-card" method="POST" enctype="multipart/form-data" action="{{ route('profile.update') }}" data-guard-unsaved>
                @csrf
                @method('PATCH')
                <input type="file" name="photo" hidden data-profile-photo>
                <input type="hidden" name="remove_photo" value="0" data-remove-photo>

                @include('profile.identity', ['editing' => true])

                <div class="px-5 pb-5 sm:px-6 sm:pb-6">
                    <div class="mt-5 grid gap-3 border-t border-rose-100 pt-5 md:grid-cols-2">
                        <div class="{{ $tile }}" style="--i: 0">
                            <span class="{{ $tileIcon }}"><x-icon name="user-check" /></span>
                            <div class="min-w-0 flex-1">
                                @if ($isOwner)
                                    <label class="text-xs font-semibold text-slate-500" for="name">Full name</label>
                                    <input class="{{ $tileInput }}" type="text" id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="150" autocomplete="name" required>
                                @else
                                    <p class="flex items-center justify-between gap-2 text-xs font-semibold text-slate-500">Full name <x-icon name="lock" class="h-4 w-4 text-slate-400" /></p>
                                    <p class="mt-1 text-sm font-semibold wrap-anywhere text-slate-900" id="name">{{ $user->name }}</p>
                                    <p class="mt-1 text-xs font-medium text-slate-500">Ask the Store Owner to change it.</p>
                                @endif
                            </div>
                        </div>

                        <div class="{{ $tile }}" style="--i: 1">
                            <span class="{{ $tileIcon }}"><x-icon name="mail" /></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-xs font-semibold text-slate-500">Email</p>
                                    @if ($isOwner)
                                        <x-button variant="outline" size="sm" :href="route('profile.verification.show', 'email')" aria-label="Change email">Change</x-button>
                                    @else
                                        <x-icon name="lock" class="h-4 w-4 text-slate-400" />
                                    @endif
                                </div>
                                <p class="mt-1 text-sm font-semibold wrap-anywhere text-slate-900">{{ $user->email }}</p>
                                @unless ($isOwner)
                                    <p class="mt-1 text-xs font-medium text-slate-500">Ask the Store Owner to change it.</p>
                                @endunless
                            </div>
                        </div>

                        <div class="{{ $tile }}" style="--i: 2">
                            <span class="{{ $tileIcon }}"><x-icon name="phone" /></span>
                            <div class="min-w-0 flex-1">
                                <label class="text-xs font-semibold text-slate-500" for="phone">Phone</label>
                                <input class="{{ $tileInput }}" type="tel" id="phone" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="20" autocomplete="tel" required>
                            </div>
                        </div>

                        <div class="{{ $tile }}" style="--i: 3">
                            <span class="{{ $tileIcon }}"><x-icon name="map-pin" /></span>
                            <div class="min-w-0 flex-1">
                                <label class="text-xs font-semibold text-slate-500" for="address">Address</label>
                                <input class="{{ $tileInput }}" type="text" id="address" name="address" value="{{ old('address', $user->address) }}" maxlength="255" autocomplete="street-address" required>
                            </div>
                        </div>

                        <div class="{{ $tile }}" style="--i: 4">
                            <span class="{{ $tileIcon }}"><x-icon name="lock" /></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-xs font-semibold text-slate-500">Password</p>
                                    <x-button variant="outline" size="sm" :href="route('profile.verification.show', 'password')" aria-label="Change password">Change</x-button>
                                </div>
                                <p class="mt-1 text-sm font-semibold text-slate-900">We send a code to your email first.</p>
                            </div>
                        </div>

                        {{-- Save sits beside the last tile, so the whole form fits on one laptop screen. --}}
                        <div class="flex flex-wrap items-end justify-end gap-3 pt-2 md:pt-0">
                            <x-button variant="outline" :href="route('profile.show')">Cancel</x-button>
                            <x-button type="submit" icon="check">Save</x-button>
                        </div>
                    </div>
                </div>
            </form>

            @include('profile.aside')
        </div>

        @include('profile.photo-dialog', ['editing' => true])
    @endif
@endsection
