@props(['id' => 'password-rules'])

{{-- What a new password needs (Password::defaults() in AppServiceProvider). password-toggle marks each rule while the person types. --}}
<ul id="{{ $id }}" {{ $attributes->class(['mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs font-semibold text-slate-500']) }} data-password-rules>
    @foreach (['length' => '10+ characters', 'letter' => 'A letter', 'number' => 'A number'] as $rule => $label)
        <li class="group inline-flex items-center gap-1.5 transition-colors data-[state=met]:text-emerald-700 data-[state=missing]:text-rose-700" data-rule="{{ $rule }}">
            <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle class="group-data-[state]:hidden" cx="12" cy="12" r="7" stroke-width="2" />
                <path class="hidden group-data-[state=met]:block" d="m5 13 4 4L19 7" />
                <path class="hidden group-data-[state=missing]:block" d="M6 6l12 12M18 6 6 18" />
            </svg>
            {{ $label }}<span class="sr-only" data-rule-state></span>
        </li>
    @endforeach
</ul>
