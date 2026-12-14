@extends('layouts.app')

@section('title', 'My Settings - Wear Me Maanyag')
@section('page_title', 'My settings')
@section('page_description', 'These choices apply to your account only, on every device you use.')

@section('content')
    @include('profile.partials.tabs')

    @php
        $otherDevices = collect($devices)->where('is_current', false)->count();
        $unsavedWarning = 'The settings you changed above have not been saved and will be lost. ';
        $deletionNotice = ($savedChatCount === 1 ? 'Your saved chat' : "All {$savedChatCount} saved chats").' will be deleted for good.';
    @endphp

    <div class="space-y-5">
        <form class="reveal rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6" method="POST" action="{{ route('profile.settings.update') }}" data-guard-unsaved>
            @csrf
            @method('PATCH')

            <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="eye" /></span>
                <div>
                    <h2 class="text-lg font-bold">Reading and movement</h2>
                    <p class="text-xs font-medium text-slate-500">How the app looks and moves for you.</p>
                </div>
            </div>

            <div class="divide-y divide-rose-100">
                <x-choice-group class="py-5" name="text_size" label="Text size" hint="Large makes words, buttons and spacing a little bigger on every page." :options="['normal' => 'Normal', 'large' => 'Large']" :selected="$user->preference('text_size')" />
                <x-switch class="py-5" name="reduce_motion" label="Fewer animations" hint="Keeps pages still. If your device already asks for less movement, the app always follows it." :checked="$user->preference('reduce_motion')" />
            </div>

            @if ($user->isStoreOwner())
                <div class="mt-2 flex items-center gap-3 border-y border-rose-100 py-4">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="reports" /></span>
                    <div>
                        <h2 class="text-lg font-bold">Reports and Maanyag</h2>
                        <p class="text-xs font-medium text-slate-500">How your reports open and how Maanyag replies.</p>
                    </div>
                </div>

                <div class="divide-y divide-rose-100">
                    <x-choice-group class="py-5" name="report_period" label="Reports open on" hint="You can still switch the period on the Reports page." :options="['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'yearly' => 'Yearly']" :selected="$user->preference('report_period')" />
                    <x-switch class="py-5" name="maanyag_typing" label="Type out Maanyag's replies" hint="Turn this off to see each reply all at once." :checked="$user->preference('maanyag_typing')" />
                </div>
            @endif

            <div class="flex justify-end border-t border-rose-100 pt-5">
                <x-button type="submit" icon="check">Save my settings</x-button>
            </div>
        </form>

        <section class="reveal rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6" aria-labelledby="devices-heading">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-rose-100 pb-4">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="shield" /></span>
                    <div>
                        <h2 class="text-lg font-bold" id="devices-heading">Password and devices</h2>
                        <p class="text-xs font-medium text-slate-500">Where your account is logged in right now.</p>
                    </div>
                </div>
                <x-button variant="outline" size="sm" icon="pencil" :href="route('profile.edit')">Change password</x-button>
            </div>

            @if ($devices !== [])
                <ul class="divide-y divide-rose-100">
                    @foreach ($devices as $device)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-4">
                            <span class="text-sm font-bold text-slate-900">{{ $device['device'] }}</span>
                            @if ($device['is_current'])
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700 ring-1 ring-emerald-200"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>This device</span>
                            @else
                                <span class="text-xs font-medium text-slate-500">Last used {{ $device['last_active']->format('M j, Y g:i A') }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($otherDevices > 0)
                <form class="rounded-2xl border border-rose-100 bg-rose-50/40 p-4" method="POST" action="{{ route('profile.sessions.destroy') }}" data-confirm="Every device except this one will need your email and password to get back in." data-confirm-unsaved="{{ $unsavedWarning }}Every device except this one will need your email and password to get back in." data-confirm-title="Log out your other devices?" data-confirm-label="Log out others">
                    @csrf
                    @method('DELETE')
                    <label class="text-sm font-bold text-slate-900" for="current_password">Log out everywhere else</label>
                    <p class="mt-1 text-xs font-medium text-slate-500" id="current_password_hint">Use this if you left your account open somewhere. Enter your current password first.</p>
                    <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-start">
                        <div class="min-w-0 flex-1 sm:max-w-sm">
                            <input class="w-full rounded-xl border border-rose-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="current_password" name="current_password" autocomplete="current-password" aria-describedby="current_password_hint" required>
                        </div>
                        <x-button type="submit" variant="outline" icon="logout">Log out other devices</x-button>
                    </div>
                </form>
            @elseif ($devices !== [])
                <p class="border-t border-rose-100 pt-4 text-xs font-medium text-slate-500">You're not logged in anywhere else.</p>
            @endif
        </section>

        @if ($user->isStoreOwner())
            <section class="reveal flex flex-col gap-4 rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:flex-row sm:items-center sm:justify-between sm:p-6" aria-labelledby="chats-heading">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="archive" /></span>
                    <div>
                        <h2 class="text-lg font-bold" id="chats-heading">Saved Maanyag chats</h2>
                        <p class="text-xs font-medium leading-relaxed text-slate-500">{{ $savedChatCount === 0 ? 'You have no saved chats.' : 'You have '.$savedChatCount.' saved '.Str::plural('chat', $savedChatCount).'.' }} Each one is deleted by itself {{ \App\Models\AssistantConversation::retentionDays() }} days after its last message.</p>
                    </div>
                </div>
                @if ($savedChatCount > 0)
                    <form class="shrink-0" method="POST" action="{{ route('assistant.chats.clear') }}" data-confirm="{{ $deletionNotice }} Your store records are not affected." data-confirm-unsaved="{{ $unsavedWarning.$deletionNotice }}" data-confirm-title="Delete all saved chats?" data-confirm-label="Delete all">
                        @csrf
                        @method('DELETE')
                        <x-button type="submit" variant="caution" icon="trash">Delete all chats</x-button>
                    </form>
                @endif
            </section>
        @endif
    </div>
@endsection
