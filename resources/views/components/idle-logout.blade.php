{{-- "Still there?" before an unused page logs out (initIdleLogout in ui.js). The time is the server's own: session.lifetime. --}}
<dialog
    class="m-auto w-[min(26rem,calc(100vw-1.5rem))] rounded-3xl border border-rose-100 bg-surface p-0 shadow-lift backdrop:bg-slate-950/60"
    role="alertdialog"
    aria-labelledby="idle-title"
    aria-describedby="idle-message"
    data-idle-logout
    data-limit="{{ config('session.lifetime') * 60 }}"
    data-touch="{{ route('session.touch') }}"
    data-logout="{{ route('logout') }}"
    data-login="{{ route('login') }}"
    data-token="{{ csrf_token() }}"
>
    <div class="p-6 text-center">
        <x-maanyag-avatar class="mx-auto" mood="waving" size="72" framed aria-hidden="true" />
        <h2 class="mt-4 font-display text-lg font-extrabold text-slate-900" id="idle-title">Still there?</h2>
        <p class="mt-2 text-sm font-medium leading-relaxed text-slate-600" id="idle-message">For the store's safety, you'll be logged out in <span class="font-bold text-slate-900 tabular-nums" data-idle-time></span>. Anything not saved will be lost.</p>
        <div class="mt-6 flex justify-center gap-3">
            <x-button variant="outline" data-idle-leave>Logout</x-button>
            <x-button data-idle-stay autofocus>Stay</x-button>
        </div>
    </div>
</dialog>
