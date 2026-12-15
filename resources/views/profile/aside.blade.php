{{-- The right column of My profile and Edit profile, so the page keeps its shape while editing. --}}
<aside class="flex min-w-0 flex-col gap-5">
    <section class="reveal rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
        <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-100 text-rose-600"><x-icon name="shield" /></span>
            <div>
                <h3 class="font-display text-base font-bold text-slate-900">Account security</h3>
                <p class="text-xs font-medium text-slate-500">Role: <span class="capitalize">{{ $user->isStoreOwner() ? 'Store Owner' : 'Cashier' }}</span></p>
            </div>
        </div>
        <p class="mt-4 text-sm font-medium leading-relaxed text-slate-600">{{ $user->isStoreOwner() ? 'Keep your email current so you can reset a forgotten password.' : 'Tell the Store Owner if your email changes, so you can still reset your password.' }}</p>
    </section>

    {{-- The second card fills the column, so both sides of the page end on the same line. --}}
    @if ($user->isStoreOwner())
        <a class="reveal group flex-1 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card transition hover:border-rose-300 sm:p-6" href="{{ route('assistant.index') }}">
            <div class="flex items-center gap-2.5 border-b border-rose-100 pb-4">
                <x-maanyag-avatar class="group-hover:hidden" size="56" aria-hidden="true" />
                <x-maanyag-avatar class="hidden group-hover:block" mood="waving" size="56" aria-hidden="true" />
                <div class="min-w-0">
                    <h3 class="font-display text-base font-bold text-slate-900">Need a quick summary?</h3>
                    <p class="text-xs font-medium text-slate-500">Ask Maanyag</p>
                </div>
            </div>
            <p class="mt-4 text-sm font-medium leading-relaxed text-slate-600">Busy day? Ask how sales are going, what is running low or what is still unpaid, in your own words. Maanyag checks your store records and only reads them, so nothing in your store changes.</p>
        </a>
    @else
        <section class="reveal flex-1 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
            <div class="flex items-center gap-3 border-b border-rose-100 pb-4">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-100 text-rose-600"><x-icon name="user-check" /></span>
                <div>
                    <h3 class="font-display text-base font-bold text-slate-900">About your profile</h3>
                    <p class="text-xs font-medium text-slate-500">Who you are in the store</p>
                </div>
            </div>
            <p class="mt-4 text-sm font-medium leading-relaxed text-slate-600">This is how the store knows you. Your name goes on the receipts of the sales you record. Keep your phone and address up to date so the Store Owner can reach you.</p>
        </section>
    @endif
</aside>
