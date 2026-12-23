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
    {{-- On phones Cancel in the card does the same, and the row it saves keeps the steps on one screen. --}}
    <x-button :class="isset($purpose) && $available ? 'max-sm:hidden' : ''" variant="outline" icon="arrow-left" :href="$back">Back</x-button>
@endsection

@section('content')
    @if (isset($purpose))
        @php $setsPassword = $pending && $purpose === 'password'; @endphp
        <section @class(['mx-auto overflow-hidden rounded-3xl border border-rose-100 bg-surface shadow-card sm:mt-4 short:mt-0', $setsPassword ? 'max-w-2xl' : 'max-w-lg']) @if ($pending) data-second-step @endif>
            <div class="profile-cloth is-strip" data-cloth>
                <canvas aria-hidden="true"></canvas>
                <div class="hang-tag" data-hang-tag>
                    <div class="hang-tag-card font-display text-[15px] font-extrabold">{{ ! $available ? 'On hold' : ($pending ? 'Step 2 of 2' : 'Step 1 of 2') }}</div>
                </div>
            </div>

            <div class="px-5 py-4 sm:p-7 short:py-5">
                @if (! $available)
                    <h2 class="font-display text-xl font-extrabold text-slate-900">Email delivery is unavailable</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">We send a code to your email before changing your {{ $purpose }}, and the store's email isn't set up yet. Nothing has changed. Ask whoever manages this app to set it up.</p>
                @elseif (! $pending)
                    <h2 class="font-display text-xl font-extrabold text-slate-900">Confirm your identity</h2>
                    <p class="mt-2 text-sm leading-relaxed wrap-anywhere text-slate-600">
                        We'll send a six-digit code to @if ($purpose === 'email') your new email. @else <strong class="text-slate-900">{{ $user->email }}</strong>. @endif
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
                            <x-button class="tabular-nums" type="submit" icon="mail" data-send-code data-wait="{{ $wait }}"><span>Send code</span></x-button>
                        </x-form-actions>
                    </form>
                @else
                    <h2 class="font-display text-xl font-extrabold text-slate-900">Check your email</h2>
                    <p class="mt-1 text-sm leading-relaxed text-slate-600 sm:mt-2">The code works for <span class="font-bold text-slate-900 tabular-nums" data-code-time="{{ max(0, $pending['expires'] - now()->timestamp) }}">10 minutes</span>, up to five tries.</p>
                    <form method="POST" action="{{ route('profile.verification.confirm', $purpose) }}" class="mt-4 space-y-4 sm:mt-6 sm:space-y-5 short:mt-5">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label class="text-sm font-bold wrap-anywhere text-slate-700" for="code">Code sent to {{ $pending['email'] ?? $user->email }}</label>
                            <input class="code-field mt-2" id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" aria-describedby="code-help" required autofocus>
                            <p class="mt-2 text-xs font-medium text-slate-500" id="code-help">Can't find it? Check your spam folder, or <a class="font-bold text-rose-700 underline decoration-rose-300 underline-offset-4 hover:decoration-rose-700" href="{{ route('profile.verification.show', $purpose) }}">start again</a>.</p>
                        </div>
                        @if ($purpose === 'password')
                            <div class="grid gap-4 sm:grid-cols-2 sm:gap-5">
                                <div>
                                    <label class="text-sm font-bold text-slate-700" for="password">New password</label>
                                    <input class="{{ $field }} mt-2 max-sm:py-2.5" type="password" id="password" data-password-new data-password-strength name="password" autocomplete="new-password" aria-describedby="password-rules" required>
                                    <x-password-rules />
                                </div>
                                <div>
                                    <label class="text-sm font-bold text-slate-700" for="password_confirmation">Confirm new password</label>
                                    <input class="{{ $field }} mt-2 max-sm:py-2.5" type="password" id="password_confirmation" data-password-match="password" name="password_confirmation" autocomplete="new-password" required>
                                </div>
                            </div>
                        @endif
                        <x-form-actions class="max-sm:pt-4">
                            <x-button variant="outline" :href="$back">Cancel</x-button>
                            <x-button type="submit" icon="check" aria-label="Save new {{ $purpose }}">Save</x-button>
                        </x-form-actions>
                    </form>
                @endif
            </div>
        </section>
        @if ($available)
        <script>
            (() => {
                // A page the browser kept from before may show a step that has ended.
                window.addEventListener('pageshow', (event) => event.persisted && window.location.reload());

                const countdown = (seconds, show, done) => {
                    const end = Date.now() + seconds * 1000;
                    const tick = () => {
                        const left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
                        show(left);

                        if (left === 0) {
                            done();
                        } else {
                            window.setTimeout(tick, 250);
                        }
                    };
                    tick();
                };

                const send = document.querySelector('[data-send-code]');

                if (send && Number(send.dataset.wait) > 0) {
                    const label = send.querySelector('span');
                    send.disabled = true;
                    countdown(Number(send.dataset.wait), (left) => { label.textContent = `Send in ${left}s`; }, () => {
                        send.disabled = false;
                        label.textContent = 'Send code';
                    });
                }

                const time = document.querySelector('[data-code-time]');

                if (!time) {
                    return;
                }

                // Any page of the system ends this step; a refresh, another tab or another app does not.
                const step = @js(route('profile.verification.cancel', $purpose));
                document.addEventListener('click', (event) => {
                    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;

                    if (link && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey
                        && link.target !== '_blank' && link.origin === window.location.origin && link.pathname !== window.location.pathname) {
                        const data = new FormData();
                        data.append('_token', @js(csrf_token()));
                        data.append('_method', 'DELETE');
                        navigator.sendBeacon(step, data);
                    }
                });

                countdown(Number(time.dataset.codeTime), (left) => {
                    time.textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
                }, () => {
                    document.querySelectorAll('[data-second-step] input:not([type="hidden"])').forEach((input) => { input.value = ''; });
                    window.location.replace(window.location.href);
                });
            })();
        </script>
        @endif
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
