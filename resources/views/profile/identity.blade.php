{{-- The person, sewn onto the cloth: photo, name and role tag. Shared by My profile and Edit profile. --}}
<div class="profile-cloth" data-cloth>
    <canvas aria-hidden="true"></canvas>

    <div class="hang-tag" data-hang-tag>
        <div class="hang-tag-card">
            <p class="font-display text-[15px] font-extrabold leading-tight">{{ $user->isStoreOwner() ? 'Store Owner' : 'Cashier' }}</p>
            @if ($user->created_at)
                <p class="mt-1.5 border-t border-dashed border-rose-300 pt-1.5 text-[11px] font-semibold text-rose-800">Since {{ $user->created_at->timezone('Asia/Manila')->format('M Y') }}</p>
            @endif
        </div>
    </div>

    <div class="profile-identity">
        <div class="profile-photo shrink-0">
            <x-user-avatar class="h-full w-full border-4 border-white bg-rose-600 font-display text-5xl font-extrabold text-white" :user="$user" data-me-avatar data-photo-preview />
            <button class="absolute right-0 bottom-0 z-10 flex h-11 w-11 items-center justify-center rounded-full border-4 border-white bg-slate-900 text-white transition-colors hover:bg-rose-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white" type="button" data-photo-open data-me-camera aria-haspopup="dialog" aria-label="Change photo" title="Change photo">
                <x-icon name="camera" class="h-[18px] w-[18px]" />
            </button>
        </div>
        <div class="min-w-0">
            <h2 class="profile-name font-display text-3xl leading-tight font-extrabold tracking-tight wrap-anywhere text-white sm:text-4xl"><span data-name-preview>{{ $user->name }}</span></h2>
            <p class="mt-1.5 text-sm font-semibold wrap-anywhere text-rose-100 sm:text-base">{{ $user->email }}</p>
            @if ($editing)
                <p class="mt-2 text-sm font-bold text-white empty:hidden" data-photo-status role="status"></p>
            @endif
        </div>
    </div>
</div>
