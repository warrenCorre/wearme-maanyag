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
        $cardClass = 'divide-y divide-rose-100 rounded-3xl border border-rose-100 bg-surface px-5 shadow-card sm:px-7';
        $titleClass = 'mb-3 px-1 font-display text-lg font-extrabold text-slate-900';
        $inputClass = 'w-full rounded-xl border border-rose-200 bg-surface px-4 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100';
    @endphp

    {{-- The one long page on purpose: people come here to find one thing, so it is grouped, roomy and scrolls. --}}
    <div class="reveal mx-auto max-w-3xl space-y-8 short:pt-5">
        <form class="space-y-8" id="settings-form" method="POST" action="{{ route('profile.settings.update') }}" data-guard-unsaved @if ($isOwner) data-confirm="Names, contact numbers and addresses on finished sales older than the time you chose will be erased tonight, and every night after. This cannot be undone. Sales and totals stay." data-confirm-title="Clear old customer details?" data-confirm-label="Turn on" data-confirm-choice="clear_customer_details" data-confirm-saved="{{ $clearCustomerDetails }}" @endif>
            @csrf
            @method('PATCH')

            <section aria-labelledby="settings-look">
                <h2 class="{{ $titleClass }}" id="settings-look">Look</h2>
                <div class="{{ $cardClass }}">
                    <x-choice-group class="py-5" name="theme" label="Theme" hint="Device follows the light or dark setting of this phone or computer." :options="['device' => 'Device', 'light' => 'Light', 'dark' => 'Dark']" :icons="['device' => 'monitor', 'light' => 'sun', 'dark' => 'moon']" :selected="$user->preference('theme')" />
                    <x-choice-group class="py-5" name="text_size" label="Text size" :options="['normal' => 'Normal', 'large' => 'Large']" :selected="$user->preference('text_size')" />
                    <x-switch class="py-5" name="reduce_motion" label="Fewer animations" :checked="$user->preference('reduce_motion')" />
                </div>
            </section>

            @if ($isOwner)
                <section aria-labelledby="settings-store">
                    <h2 class="{{ $titleClass }}" id="settings-store">Store</h2>
                    <div class="{{ $cardClass }}">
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

                        <x-choice-group class="py-5" name="clear_customer_details" label="Clear customer details" hint="On finished sales after this long. Sales and totals stay." :options="\App\Services\StoreSettingsService::CUSTOMER_DETAILS_PERIODS" :selected="$clearCustomerDetails" />
                    </div>
                </section>
            @endif
        </form>

        <section aria-labelledby="settings-account">
            <h2 class="{{ $titleClass }}" id="settings-account">Account</h2>
            <div class="{{ $cardClass }}">
                <div class="flex items-center justify-between gap-6 py-5">
                    <p class="text-sm font-bold text-slate-900">Password</p>
                    <x-button variant="outline" size="sm" :href="route('profile.verification.show', 'password')" aria-label="Change password">Change</x-button>
                </div>

                @if ($devices !== [])
                    <div id="devices" class="scroll-mt-8 {{ $rowClass }}">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-slate-900">Logged-in devices</p>
                            <ul class="relative mt-1 max-h-24 space-y-1 overflow-y-auto text-xs font-medium text-slate-500">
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
            </div>
        </section>

        <section aria-labelledby="settings-tools">
            <h2 class="{{ $titleClass }}" id="settings-tools">{{ $isOwner ? 'Tools' : 'More' }}</h2>
            <div class="{{ $cardClass }}">
                @if ($isOwner)
                    <div id="store-email" class="flex scroll-mt-8 items-center justify-between gap-6 py-5">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-slate-900">Store email</p>
                            @if ($errors->has('store_email'))
                                <p class="mt-1 text-xs font-semibold text-rose-700" role="alert">{{ $errors->first('store_email') }}</p>
                            @elseif ($canSendEmail)
                                <p class="mt-1 text-xs font-medium wrap-anywhere text-slate-500">Sends from {{ config('mail.from.address') }}. The test goes to your own email.</p>
                            @else
                                <p class="mt-1 text-xs font-semibold text-amber-700">Not set up yet, so password links and codes can't be sent.</p>
                            @endif
                        </div>
                        @if ($canSendEmail)
                            <form class="shrink-0" method="POST" action="{{ route('profile.settings.test-email') }}">
                                @csrf
                                <x-button type="submit" size="sm" variant="outline" icon="mail" aria-label="Send a test email to yourself">Test</x-button>
                            </form>
                        @endif
                    </div>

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

                    <div id="records-backup" class="scroll-mt-8 {{ $rowClass }}">
                        <div class="min-w-0">
                            <label class="text-sm font-bold text-slate-900" for="backup_month">Records backup</label>
                            @if ($missingBackupMonth)
                                <p class="mt-1 text-xs font-semibold text-amber-700" id="backup_month_hint">{{ $missingBackupMonth }} is not downloaded yet.</p>
                            @else
                                <p class="mt-1 text-xs font-medium text-slate-500" id="backup_month_hint">Sales, items, payments and customer details. Keep the file private.</p>
                            @endif
                        </div>
                        <form class="flex flex-wrap items-center gap-2 sm:shrink-0" method="POST" action="{{ route('profile.settings.backup') }}" data-download>
                            @csrf
                            <select class="{{ $inputClass }} sm:w-44" id="backup_month" name="month" aria-describedby="backup_month_hint">
                                @foreach ($backupMonths as $value => $label)
                                    <option value="{{ $value }}" @selected(old('month', $missingBackupMonth === null ? null : array_search($missingBackupMonth, $backupMonths, true)) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <x-button class="flex-1 sm:flex-none" type="submit" name="format" value="excel" size="sm" variant="outline" icon="sheet" aria-label="Download records backup in Excel">Excel</x-button>
                            <x-button class="flex-1 sm:flex-none" type="submit" name="format" value="pdf" size="sm" variant="outline" icon="file-text" aria-label="Download records backup in PDF">PDF</x-button>
                        </form>
                    </div>
                @endif

                <div class="flex items-center justify-between gap-6 py-5">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900">Policies</p>
                        <p class="mt-1 text-xs font-medium text-slate-500">Terms of use and privacy.</p>
                    </div>
                    <x-button variant="outline" size="sm" :href="route('policies')" aria-label="View policies">View</x-button>
                </div>
            </div>
        </section>

        {{-- Follows the screen while something is unsaved, and rests in its own space at the end. Without scripts it is always there. --}}
        <div class="toast-in sticky bottom-4 z-20 flex items-center justify-between gap-4 rounded-full border border-rose-200 bg-surface py-2 pl-5 pr-2 shadow-lift" data-save-bar>
            <p class="text-sm font-semibold text-slate-700" role="status">Not saved yet</p>
            <x-button type="submit" form="settings-form" icon="check">Save</x-button>
        </div>
    </div>

    <script>
        (() => {
            const form = document.getElementById('settings-form');
            const bar = document.querySelector('[data-save-bar]');
            const values = () => new URLSearchParams(new FormData(form)).toString();
            const saved = values();
            const rejected = @js($errors->hasAny(['theme', 'text_size', 'reduce_motion', 'report_period', 'default_low_stock_threshold', 'receipt_message', 'clear_customer_details']));
            const sync = () => { bar.hidden = !rejected && values() === saved; };

            form.addEventListener('input', sync);
            form.addEventListener('change', sync);
            window.addEventListener('pageshow', sync);
            sync();
        })();
    </script>
@endsection
