@props(['url' => '#', 'name' => 'Report', 'type' => 'PDF', 'message' => null, 'saved' => false])

{{-- A file Maanyag made: what it is, one button to download it and one to keep the report for later. The chat script fills the same card. --}}
<div {{ $attributes->class(['mt-3 max-w-md']) }} data-assistant-file>
    <div class="flex items-center gap-3 rounded-2xl border border-rose-200 bg-surface p-3 max-sm:gap-1.5 max-sm:pl-4">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600 max-sm:hidden">
            <x-icon name="file-text" class="h-5 w-5 {{ $type === 'PDF' ? '' : 'hidden' }}" data-file-icon="PDF" />
            <x-icon name="file-pen" class="h-5 w-5 {{ $type === 'Word' ? '' : 'hidden' }}" data-file-icon="Word" />
            <x-icon name="sheet" class="h-5 w-5 {{ $type === 'Excel' ? '' : 'hidden' }}" data-file-icon="Excel" />
        </span>
        <span class="min-w-0 flex-1">
            <span class="block wrap-break-word text-sm font-bold leading-snug text-slate-900" data-file-name>{{ $name }}</span>
            <span class="block text-xs font-medium text-slate-500" data-file-type>{{ $type }}</span>
        </span>
        <form class="{{ $message === null ? 'hidden' : '' }} shrink-0" method="POST" action="{{ route('assistant.saved-reports.store') }}" data-report-save>
            @csrf
            <input type="hidden" name="message" value="{{ $message }}">
            <button class="flex h-10 w-10 items-center justify-center rounded-full text-rose-600 transition hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 disabled:hover:bg-transparent disabled:[&>svg]:fill-current" type="submit" title="{{ $saved ? 'Saved' : 'Save report' }}" aria-label="{{ $saved ? 'Report saved' : 'Save report' }}" @disabled($saved)>
                <x-icon name="bookmark" class="h-5 w-5" />
            </button>
        </form>
        <a class="inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-full bg-rose-600 px-4 text-xs font-bold text-white transition hover:bg-rose-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500" href="{{ $url }}" download aria-label="Download {{ $name }}, {{ $type }}" data-file-link>
            <x-icon name="download" class="h-4 w-4" />
            <span class="max-sm:sr-only">Download</span>
        </a>
    </div>
    <p class="mt-1.5 hidden px-3 text-xs font-medium text-slate-500" role="status" data-report-note></p>
</div>
