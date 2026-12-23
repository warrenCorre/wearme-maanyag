@extends('layouts.app')

@section('title', ($cashier->exists ? 'Edit Cashier' : 'Add Cashier') . ' - Wear Me Maanyag')
@section('page_title', $cashier->exists ? 'Edit cashier account' : 'Add cashier account')
@section('page_description', 'Set up the login details used by a cashier in the store system.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="$back['url'] ?? route('cashiers.index')" :aria-label="$back['label'] ?? 'Back to cashiers'">Back</x-button>
@endsection

@section('content')
    <form method="POST" action="{{ $cashier->exists ? route('cashiers.update', $cashier) : route('cashiers.store') }}" data-guard-unsaved>
        @csrf
        @if ($cashier->exists)
            @method('PUT')
        @endif

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_18rem]">
        <section class="min-w-0 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
            <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="cashiers" /></div>
                <div>
                    <h2 class="text-lg font-bold">Cashier details</h2>
                    <p class="text-xs font-medium text-slate-500">Cashier accounts are for logging in only.</p>
                </div>
            </div>

            <div class="mt-6 grid gap-5 md:grid-cols-2 short:mt-4 short:gap-4">
                <div>
                    <label class="text-sm font-bold text-slate-700" for="name">Full name</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="name" name="name" value="{{ old('name', $cashier->name) }}" maxlength="150" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="email">Email</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="email" id="email" name="email" value="{{ old('email', $cashier->email) }}" maxlength="150" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="phone">Phone</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="phone" name="phone" value="{{ old('phone', $cashier->phone) }}" maxlength="20" required>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="address">Address</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="address" name="address" value="{{ old('address', $cashier->address ?? 'Wear Me Maanyag Thrift Store') }}" maxlength="255" required>
                </div>
                <div class="md:col-span-2 border-t border-rose-100 pt-5">
                    <h3 class="text-sm font-bold text-slate-900">Password</h3>
                    <p class="mt-1 text-xs font-medium text-slate-500">{{ $cashier->exists ? 'Leave blank to keep the current one.' : 'The cashier logs in with this.' }}</p>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="password">{{ $cashier->exists ? 'New password' : 'Password' }}</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password" data-password-new data-password-strength name="password" autocomplete="new-password" aria-describedby="password-rules" {{ $cashier->exists ? '' : 'required' }}>
                    <x-password-rules />
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700" for="password_confirmation">Confirm password</label>
                    <input class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password_confirmation" data-password-match="password" name="password_confirmation" autocomplete="new-password" {{ $cashier->exists ? '' : 'required' }}>
                </div>
            </div>

            <x-form-actions class="mt-6 short:mt-4 short:pt-4">
                <x-button variant="outline" :href="$back['url'] ?? route('cashiers.index')">Cancel</x-button>
                <x-button type="submit" icon="check" data-primary-save>Save</x-button>
            </x-form-actions>
        </section>

        <aside class="grid gap-6 short:gap-4 xl:sticky xl:top-6">
            {{-- Copied from the fields as they are typed, so screen readers can skip it. --}}
            <div class="flex flex-col items-center rounded-3xl border border-rose-100 bg-surface p-5 text-center shadow-card max-xl:hidden" aria-hidden="true" data-cashier-preview>
                <span class="flex h-16 w-16 items-center justify-center rounded-full short:h-12 short:w-12 bg-rose-100 font-display text-xl font-extrabold text-rose-700 short:text-base" data-preview="initials"><x-icon name="cashiers" class="h-7 w-7" /></span>
                <p class="mt-3 max-w-full short:mt-2 truncate font-display text-lg font-bold text-slate-900" data-preview="name">Full name</p>
                <p class="mt-0.5 max-w-full truncate text-sm font-medium text-slate-500" data-preview="email">Email</p>
                <span class="mt-3 rounded-full bg-rose-50 short:mt-2 px-3 py-1 text-xs font-bold text-rose-700">Cashier</span>
            </div>

            <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card" aria-labelledby="cashier-access">
                <h2 id="cashier-access" class="text-base font-bold">What a Cashier can do</h2>
                <ul class="mt-3 space-y-2 text-sm font-medium text-slate-700">
                    @foreach (['Record paid and unpaid sales', 'Take payments for unpaid sales', 'Print receipts', 'Edit their own profile'] as $can)
                        <li class="flex items-start gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />{{ $can }}</li>
                    @endforeach
                </ul>
                <h3 class="mt-4 border-t border-rose-100 pt-4 text-sm font-bold">Only you can</h3>
                <ul class="mt-3 space-y-2 text-sm font-medium text-slate-600">
                    @foreach (['See the Dashboard, Reports and past sales', 'Change products, prices and stock', 'Refund or cancel a sale', 'Manage Cashiers and use Maanyag'] as $ownerOnly)
                        <li class="flex items-start gap-2"><x-icon name="lock" class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />{{ $ownerOnly }}</li>
                    @endforeach
                </ul>
            </section>
        </aside>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        // The preview card repeats the name and email while they are typed. Nothing is saved from it.
        (() => {
            const card = document.querySelector('[data-cashier-preview]');
            const form = card.closest('form');
            const part = (name) => card.querySelector(`[data-preview="${name}"]`);
            const emptyPicture = part('initials').innerHTML;

            const render = () => {
                const name = form.elements.name.value.trim();
                const initials = name.split(/\s+/).filter(Boolean).slice(0, 2).map((word) => Array.from(word)[0].toUpperCase()).join('');

                part('name').textContent = name || 'Full name';
                part('email').textContent = form.elements.email.value.trim() || 'Email';
                if (initials) {
                    part('initials').textContent = initials;
                } else {
                    part('initials').innerHTML = emptyPicture;
                }
            };

            form.addEventListener('input', render);
            window.addEventListener('pageshow', render);
            render();
        })();
    </script>
@endpush

@push('overlays')
    <x-phone-submit-bar label="Save" button="[data-primary-save]" />
@endpush
