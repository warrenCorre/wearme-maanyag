@props([
    'id' => null,
    'title' => '',
    'url' => '#',
    'active' => false,
])

{{-- One saved chat in Maanyag's chat list: open it, rename it inline, or delete it. --}}
<li class="group/chat relative" data-chat-item="{{ $id }}" data-chat-url="{{ $url }}">
    <a class="flex min-h-10 items-center rounded-lg py-2 px-3 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-rose-500 group-focus-within/chat:pr-16 group-hover/chat:pr-16 aria-[current=page]:pr-16 [@media(hover:none)]:pr-16 {{ $active ? 'bg-rose-100 text-rose-800' : 'text-slate-600 hover:bg-rose-50 hover:text-rose-700' }}" href="{{ $url }}" data-chat-link @if ($active) aria-current="page" @endif title="{{ $title }}">
        <span class="truncate" data-chat-title>{{ $title }}</span>
    </a>
    <div class="absolute inset-y-0 right-1 flex items-center gap-0.5 transition-opacity group-focus-within/chat:opacity-100 group-hover/chat:opacity-100 [@media(hover:none)]:opacity-100 {{ $active ? 'opacity-100' : 'opacity-0' }}" data-chat-actions>
        <button class="rounded-md p-1.5 text-slate-400 transition-colors hover:bg-surface hover:text-rose-700 focus-visible:outline-2 focus-visible:outline-rose-500" type="button" aria-label="Rename chat" title="Rename" data-chat-rename>
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9" /><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z" /></svg>
        </button>
        <form method="POST" action="{{ $url }}" data-confirm="This chat and its messages will be removed. This cannot be undone." data-confirm-title="Delete this chat?" data-confirm-label="Delete chat" data-chat-delete>
            @csrf
            @method('DELETE')
            <button class="rounded-md p-1.5 text-slate-400 transition-colors hover:bg-surface hover:text-rose-700 focus-visible:outline-2 focus-visible:outline-rose-500" type="submit" aria-label="Delete chat" title="Delete">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18" /><path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2" /><path d="M19 6l-1 14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1L5 6" /></svg>
            </button>
        </form>
    </div>
</li>
