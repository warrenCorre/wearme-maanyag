@extends('layouts.app')

@section('title', 'Settings - Wear Me Maanyag')
@section('page_title', 'Settings')
@section('page_description', 'Make the app work the way you like.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="route('profile.show')" aria-label="Back to profile">Back</x-button>
@endsection

@section('content')
    @php
        $isOwner = $user->isStoreOwner();
        $otherDevices = collect($devices)->where('is_current', false);
        $unsavedWarning = 'Your changes above have not been saved and will be lost. ';
        $deletionNotice = ($savedChatCount === 1 ? 'Your saved chat' : "All {$savedChatCount} saved chats").' will be deleted for good.';
        $rowClass = 'flex flex-col gap-3 py-5 sm:flex-row sm:items-center sm:justify-between sm:gap-6';
        $inputClass = 'w-full rounded-xl border border-rose-200 bg-surface px-4 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100';
    @endphp

    <div class="space-y-5">
        <form class="reveal rounded-3xl border border-rose-100 bg-surface px-5 pb-5 shadow-card sm:px-6 sm:pb-6" method="POST" action="{{ route('profile.settings.update') }}" data-guard-unsaved>
            @csrf
            @method('PATCH')

            <div class="divide-y divide-rose-100">
                <x-choice-group class="py-5" name="theme" label="Theme" hint="Device follows the light or dark setting of this phone or computer." :options="['device' => 'Device', 'light' => 'Light', 'dark' => 'Dark']" :icons="['device' => 'monitor', 'light' => 'sun', 'dark' => 'moon']" :selected="$user->preference('theme')" />
                <x-choice-group class="py-5" name="text_size" label="Text size" :options="['normal' => 'Normal', 'large' => 'Large']" :selected="$user->preference('text_size')" />
                <x-switch class="py-5" name="reduce_motion" label="Fewer animations" :checked="$user->preference('reduce_motion')" />

                @if ($isOwner)
                    <x-choice-group class="py-5" name="report_period" label="Reports open on" :options="['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'yearly' => 'Yearly']" :selected="$user->preference('report_period')" />

                    <div class="{{ $rowClass }}">
                        <div class="min-w-0">
                            <label class="text-sm font-bold text-slate-900" for="default_low_stock_threshold">Low-stock alert</label>
                            <p class="mt-1 text-xs font-medium text-slate-500" id="default_low_stock_threshold_hint">Starting number for new products.</p>
                        </div>
                        <div class="sm:w-80 sm:shrink-0">
                            <input class="{{ $inputClass }}" type="number" id="default_low_stock_threshold" name="default_low_stock_threshold" value="{{ old('default_low_stock_threshold', $lowStockThreshold) }}" min="0" max="100000" step="1" placeholder="None" aria-describedby="default_low_stock_threshold_hint">
                        </div>
                    </div>

                    <div class="{{ $rowClass }}">
                        <div class="min-w-0">
                            <label class="text-sm font-bold text-slate-900" for="receipt_message">Receipt message</label>
                            <p class="mt-1 text-xs font-medium text-slate-500" id="receipt_message_hint">Printed at the end of every receipt.</p>
                        </div>
                        <div class="sm:w-80 sm:shrink-0">
                            <input class="{{ $inputClass }}" type="text" id="receipt_message" name="receipt_message" value="{{ old('receipt_message', $receiptMessage) }}" maxlength="100" aria-describedby="receipt_message_hint">
                        </div>
                    </div>
                @endif
            </div>

            <x-form-actions>
                <x-button type="submit" icon="check">Save</x-button>
            </x-form-actions>
        </form>

        <section class="reveal divide-y divide-rose-100 rounded-3xl border border-rose-100 bg-surface px-5 shadow-card sm:px-6" aria-label="Account">
            <div class="flex items-center justify-between gap-6 py-5">
                <p class="text-sm font-bold text-slate-900">Password</p>
                <x-button variant="outline" size="sm" :href="route('profile.verification.show', 'password')" aria-label="Change password">Change</x-button>
            </div>

            @if ($devices !== [])
                <div id="devices" class="scroll-mt-8 {{ $rowClass }}">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900">Logged-in devices</p>
                        <ul class="mt-1 space-y-1 text-xs font-medium text-slate-500">
                            @foreach ($devices as $device)
                                <li>{{ $device['device'] }} · {{ $device['is_current'] ? 'this device' : 'last used '.$device['last_active']->format('M j, g:i A') }}</li>
                            @endforeach
                        </ul>
                    </div>

                    @if ($otherDevices->isNotEmpty())
                        <form class="flex items-start gap-2 sm:w-80 sm:shrink-0" method="POST" action="{{ route('profile.sessions.destroy') }}" data-confirm="Every device except this one will need your email and password to get back in." data-confirm-unsaved="{{ $unsavedWarning }}Every device except this one will need your email and password to get back in." data-confirm-title="Log out your other devices?" data-confirm-label="Log out">
                            @csrf
                            @method('DELETE')
                            <div class="min-w-0 flex-1">
                                <input class="{{ $inputClass }}" type="password" id="current_password" name="current_password" autocomplete="current-password" placeholder="Your password" aria-label="Current password, to log out your other devices" required>
                            </div>
                            <x-button class="mt-0.5" type="submit" variant="outline" aria-label="Log out your other devices">Log out</x-button>
                        </form>
                    @endif
                </div>
            @endif

            @if ($isOwner)
                <div class="flex items-center justify-between gap-6 py-5">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900">Maanyag chats</p>
                        <p class="mt-1 text-xs font-medium text-slate-500">{{ $savedChatCount }} saved. Each is kept for {{ \App\Models\AssistantConversation::retentionDays() }} days.</p>
                    </div>
                    @if ($savedChatCount > 0)
                        <form class="shrink-0" method="POST" action="{{ route('assistant.chats.clear') }}" data-confirm="{{ $deletionNotice }} Your store records are not affected." data-confirm-unsaved="{{ $unsavedWarning.$deletionNotice }}" data-confirm-title="Delete all saved chats?" data-confirm-label="Delete">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" size="sm" variant="caution" aria-label="Delete all saved chats">Delete all</x-button>
                        </form>
                    @endif
                </div>
            @endif
        </section>
    </div>
@endsection
