<div class="min-w-0 border-b border-rose-100 pb-7 text-center sm:border-r sm:border-b-0">
    <div class="profile-cloth overflow-hidden" data-cloth>
        <canvas aria-hidden="true"></canvas>
        <div class="hang-tag" data-hang-tag>
            <div class="hang-tag-card font-display text-sm font-extrabold">{{ $user->isStoreOwner() ? 'Store Owner' : 'Cashier' }}</div>
        </div>
    </div>
    <div class="profile-photo mx-auto -mt-14">
        <x-user-avatar class="h-full w-full border-4 border-white bg-rose-600 font-display text-4xl font-extrabold text-white" :user="$user" :data-me-avatar="! $editing" data-photo-preview />
        @unless ($editing)
            <button class="absolute right-0 bottom-0 z-10 flex h-11 w-11 items-center justify-center rounded-full border-4 border-white bg-slate-900 text-white hover:bg-rose-700 focus-visible:outline-2 focus-visible:outline-rose-500" type="button" data-photo-open aria-haspopup="dialog" aria-label="Change photo" title="Change photo">
                <x-icon name="camera" class="h-[18px] w-[18px]" />
            </button>
        @endunless
    </div>
    <h2 class="profile-name mt-3 px-4 font-display text-2xl font-extrabold tracking-tight wrap-anywhere text-slate-900"><span>{{ $user->name }}</span></h2>
    @if ($user->created_at)
        <p class="mt-1 text-sm text-slate-600">Since {{ $user->created_at->timezone('Asia/Manila')->format('F Y') }}</p>
    @endif
    @if ($editing)
        <x-button variant="outline" icon="camera" class="mt-5" data-photo-open aria-haspopup="dialog">Change photo</x-button>
        <p data-photo-status role="status" class="mt-2 px-4 text-xs text-slate-600"></p>
    @endif
</div>

<dialog class="photo-dialog m-auto w-[min(24rem,calc(100vw-1.5rem))] rounded-3xl border border-rose-100 bg-white p-5 shadow-lift backdrop:bg-slate-950/60 sm:p-6" data-photo-dialog aria-labelledby="photo-dialog-title">
    <div class="flex items-center justify-between gap-4">
        <h2 class="text-lg font-bold text-slate-900" id="photo-dialog-title">Profile photo</h2>
        <x-button variant="outline" size="sm" data-photo-choose autofocus>Choose</x-button>
    </div>

    <div class="photo-stage mx-auto mt-5 aspect-square w-full max-w-72 overflow-hidden rounded-2xl bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" data-photo-stage tabindex="0" role="group" aria-label="Photo. Choose one, then drag it or use the arrow keys to position it.">
        <canvas width="576" height="576"></canvas>
        <div class="absolute inset-0 flex flex-col items-center justify-center gap-3 p-6 text-center" data-photo-empty>
            <x-user-avatar class="h-24 w-24 bg-rose-600 font-display text-4xl font-extrabold text-white" :user="$user" />
            <p class="text-sm font-semibold text-slate-600">Drop a photo here, or click to choose one.</p>
        </div>
    </div>

    <label class="mx-auto mt-4 flex max-w-72 items-center gap-3 text-xs font-bold text-slate-600">
        Zoom
        <input class="w-full accent-rose-600 disabled:opacity-40" type="range" min="1" max="4" step="0.01" value="1" data-photo-zoom disabled>
    </label>
    <p class="mt-3 text-center text-xs font-semibold text-rose-700" data-photo-error role="alert" hidden></p>

    <form method="POST" action="{{ route('profile.photo.update') }}" enctype="multipart/form-data" data-photo-form>
        @csrf
        <input class="hidden" type="file" name="photo" accept="image/jpeg,image/png,image/webp" aria-label="Photo file" tabindex="-1">
    </form>

    <x-form-actions class="mt-5">
        @if ($editing)
            <x-button class="mr-auto" variant="caution" data-photo-remove :hidden="! $user->photoUrl()">Remove</x-button>
        @elseif ($user->photoUrl())
            <form class="mr-auto" method="POST" action="{{ route('profile.photo.destroy') }}">
                @csrf
                @method('DELETE')
                <x-button type="submit" variant="caution" aria-label="Remove photo">Remove</x-button>
            </form>
        @endif
        <x-button variant="outline" data-photo-close>Cancel</x-button>
        <x-button icon="check" data-photo-save :disabled="true">{{ $editing ? 'Apply' : 'Save' }}</x-button>
    </x-form-actions>
</dialog>
