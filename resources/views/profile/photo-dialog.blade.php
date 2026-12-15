<dialog class="photo-dialog m-auto w-[min(24rem,calc(100vw-1.5rem))] rounded-3xl border border-rose-100 bg-surface p-5 shadow-lift backdrop:bg-slate-950/60 sm:p-6" data-photo-dialog aria-labelledby="photo-dialog-title">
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
