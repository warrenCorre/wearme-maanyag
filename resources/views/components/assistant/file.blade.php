@props(['url' => '#', 'name' => 'Report', 'type' => 'PDF'])

{{-- A file Maanyag made: what it is, and one button to save it. The chat script fills the same card. --}}
<div {{ $attributes->class(['mt-3 flex max-w-md items-center gap-3 rounded-2xl border border-rose-200 bg-surface p-3']) }} data-assistant-file>
    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
        <x-icon name="file-text" class="h-5 w-5 {{ $type === 'Excel' ? 'hidden' : '' }}" data-file-icon="PDF" />
        <x-icon name="sheet" class="h-5 w-5 {{ $type === 'Excel' ? '' : 'hidden' }}" data-file-icon="Excel" />
    </span>
    <span class="min-w-0 flex-1">
        <span class="block wrap-break-word text-sm font-bold leading-snug text-slate-900" data-file-name>{{ $name }}</span>
        <span class="block text-xs font-medium text-slate-500" data-file-type>{{ $type }}</span>
    </span>
    <a class="inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-full bg-rose-600 px-4 text-xs font-bold text-white transition hover:bg-rose-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" href="{{ $url }}" download aria-label="Download {{ $name }}, {{ $type }}" data-file-link>
        <x-icon name="download" class="h-4 w-4" />
        <span class="max-sm:sr-only">Download</span>
    </a>
</div>
