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

<div class="flex flex-col gap-4 px-5 sm:flex-row sm:px-8 sm:items-end sm:gap-6">
    <div class="profile-photo -mt-16 shrink-0">
        <x-user-avatar class="bg-rose-600 font-display text-5xl font-extrabold text-white" :user="$user" data-me-avatar />
        <button class="absolute bottom-0 right-0 z-10 flex h-11 w-11 items-center justify-center rounded-full border-4 border-white bg-slate-900 text-white transition-colors hover:bg-rose-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" type="button" data-photo-open data-me-camera aria-haspopup="dialog" aria-label="Change photo" title="Change photo">
            <x-icon name="camera" class="h-[18px] w-[18px]" />
        </button>
    </div>
    <h2 class="profile-name min-w-0 wrap-anywhere font-display text-3xl font-extrabold leading-tight tracking-tight text-slate-900 sm:pb-1 sm:text-4xl"><span>{{ $user->name }}</span></h2>
</div>
