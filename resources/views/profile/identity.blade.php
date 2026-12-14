<div class="profile-cloth profile-cover" data-cloth>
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

<div class="relative flex flex-col gap-4 px-5 sm:flex-row sm:items-start sm:px-6">
    <div class="profile-photo -mt-12 shrink-0">
        <x-user-avatar class="h-24 w-24 bg-rose-600 font-display text-4xl font-extrabold text-white shadow-lift ring-4 ring-white" :user="$user" data-me-avatar />
        <button class="absolute -right-2 -bottom-2 z-10 flex h-11 w-11 items-center justify-center rounded-full bg-white text-white transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" type="button" data-photo-open data-me-camera aria-haspopup="dialog" aria-label="Change photo" title="Change photo">
            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-900 transition-colors hover:bg-rose-700">
                <x-icon name="camera" class="h-[18px] w-[18px]" />
            </span>
        </button>
    </div>
    <h2 class="profile-name min-w-0 font-display text-2xl font-extrabold wrap-anywhere text-slate-900 sm:pt-3"><span>{{ $user->name }}</span></h2>
</div>
