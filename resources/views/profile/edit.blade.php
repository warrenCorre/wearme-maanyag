@extends('layouts.app')

@section('title', 'Edit Profile - Wear Me Maanyag')
@section('page_title', 'Edit profile')
@section('page_description', 'Update your photo, contact details and password.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="route('profile.show')" aria-label="Back to profile">Back</x-button>
@endsection

@section('content')
    <div class="grid overflow-hidden rounded-3xl border border-rose-100 bg-white shadow-card sm:grid-cols-[minmax(14rem,35%)_minmax(0,1fr)]">
        @include('profile.photo-dialog', ['editing' => true])
        <form class="min-w-0" enctype="multipart/form-data" method="POST" action="{{ route('profile.update') }}" data-guard-unsaved>
            @csrf
            @method('PATCH')

            <section class="p-5 sm:p-7">
                <input type="file" name="photo" hidden data-profile-photo>
                <input type="hidden" name="remove_photo" value="0" data-remove-photo>
                <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600"><x-icon name="user-check" /></div>
                    <div>
                        <h2 class="text-lg font-bold">Account details</h2>
                        <p class="text-xs font-medium text-slate-500">Your name appears on the receipts of sales you record.</p>
                    </div>
                </div>

                <div class="mt-6 grid gap-5 md:grid-cols-2">
                    <div>
                        <label class="text-sm font-bold text-slate-700" for="name">Full name</label>
                        <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="text" id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="150" required>
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700" for="phone">Phone number</label>
                        <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="tel" autocomplete="tel" id="phone" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="20" required>
                    </div>
                    <div class="md:col-span-2">
                        <label class="text-sm font-bold text-slate-700" for="email">Email</label>
                        <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="email" id="email" name="email" value="{{ old('email', $user->email) }}" maxlength="150" required>
                    </div>
                    <div class="md:col-span-2 border-t border-rose-100 pt-5">
                        <h3 class="text-sm font-bold text-slate-900">Password</h3>
                        <p class="mt-1 text-xs font-medium text-slate-500">Leave blank to keep your current one. Use at least 10 characters, with letters and numbers.</p>
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700" for="password">New password</label>
                        <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password" data-password-strength name="password" minlength="10" autocomplete="new-password">
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700" for="password_confirmation">Confirm new password</label>
                        <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="password_confirmation" data-password-match="password" name="password_confirmation" minlength="10" autocomplete="new-password">
                    </div>
                    <div class="rounded-2xl border border-rose-100 bg-rose-50/60 p-4 md:col-span-2" data-confirm-identity>
                        <label class="text-sm font-bold text-slate-700" for="current_password">Current password</label>
                        <p class="mt-1 text-xs font-medium text-slate-500" id="current_password_hint">Confirm it's you. Your other devices will be logged out.</p>
                        <div class="max-w-md">
                            <input class="mt-2 w-full rounded-xl border border-rose-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100" type="password" id="current_password" name="current_password" autocomplete="current-password" aria-describedby="current_password_hint">
                        </div>
                    </div>
                </div>

                <x-form-actions class="mt-6">
                    <x-button variant="outline" :href="route('profile.show')">Cancel</x-button>
                    <x-button type="submit" icon="check">Save</x-button>
                </x-form-actions>
            </section>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        {{-- The current password is asked for only once the email or password is being changed. Without this script the box simply stays visible. --}}
        (() => {
            const confirmation = document.querySelector('[data-confirm-identity]');
            const email = document.getElementById('email');
            const password = document.getElementById('password');
            const currentPassword = document.getElementById('current_password');
            const savedEmail = @js($user->email);

            const update = () => {
                const isNeeded = email.value.trim() !== savedEmail || password.value !== '';

                confirmation.hidden = !isNeeded;
                currentPassword.required = isNeeded;
            };

            email.addEventListener('input', update);
            password.addEventListener('input', update);
            window.addEventListener('pageshow', update);
            update();
        })();
    </script>
@endpush
