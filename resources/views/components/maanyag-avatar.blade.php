@props([
    'mood' => 'idle',
    'size' => 'md',
    'animated' => true,
    'label' => null,
    'framed' => false,
])

@php
    /**
     * Maanyag, the assistant's on-screen body: a living Wear Me Maanyag shopping bag
     * with a thrift price-tag charm.
     *
     * Moods: idle, happy, thinking, talking, waving, sleeping, concerned, caring.
     * Sizes: xs (24px), sm (40px), md (64px), lg (96px), xl (160px), or a pixel number.
     * Pass a label to expose it as an image; without one it is decorative.
     * Set framed to sit it on a white disc, for use on rose gradients.
     */
    $moods = ['idle', 'happy', 'thinking', 'talking', 'waving', 'sleeping', 'concerned', 'caring'];
    $mood = in_array($mood, $moods, true) ? $mood : 'idle';

    $sizes = ['xs' => 24, 'sm' => 40, 'md' => 64, 'lg' => 96, 'xl' => 160];
    $pixels = is_numeric($size) ? (int) $size : ($sizes[$size] ?? $sizes['md']);
    $isCompact = $pixels <= 40;

    $uid = 'mya-'.\Illuminate\Support\Str::random(8);
    $hasOpenEyes = in_array($mood, ['idle', 'talking', 'waving', 'thinking', 'concerned', 'caring'], true);
    $eyeShift = $mood === 'thinking' ? ['x' => 2, 'y' => -3] : ['x' => 0, 'y' => 0];
@endphp

<svg {{ $attributes->class([
        'maanyag-avatar shrink-0 overflow-visible',
        'mya-still' => ! $animated,
        'mya-compact' => $isCompact,
    ]) }}
    data-mood="{{ $mood }}"
    width="{{ $pixels }}"
    height="{{ $pixels }}"
    viewBox="0 0 120 120"
    xmlns="http://www.w3.org/2000/svg"
    @if ($label) role="img" aria-labelledby="{{ $uid }}-title" @else aria-hidden="true" focusable="false" @endif
>
    @if ($label)
        <title id="{{ $uid }}-title">{{ $label }}</title>
    @endif

    <defs>
        <linearGradient id="{{ $uid }}-body" x1="0" y1="0" x2="0.35" y2="1">
            <stop offset="0" stop-color="#f8a9c5" />
            <stop offset="0.45" stop-color="#e5497f" />
            <stop offset="1" stop-color="#cc2a64" />
        </linearGradient>
    </defs>

    @if ($framed)
        <circle cx="60" cy="62" r="58" fill="#ffffff" opacity="0.92" />
    @endif

    <ellipse class="mya-shadow" cx="60" cy="112" rx="28" ry="4.5" fill="#6b1a3a" opacity="0.14" />

    <g class="mya-float">
        <g class="mya-body">
            {{-- Arms (behind the body) --}}
            <path d="M28 70 Q17 74 18 85" fill="none" stroke="#cc2a64" stroke-width="6.5" stroke-linecap="round" />
            @if ($mood === 'waving')
                <path class="mya-wave" d="M92 70 Q105 64 107 50" fill="none" stroke="#cc2a64" stroke-width="6.5" stroke-linecap="round" />
            @else
                <path d="M92 70 Q103 74 102 85" fill="none" stroke="#cc2a64" stroke-width="6.5" stroke-linecap="round" />
            @endif

            {{-- Handle --}}
            <path class="mya-handle" d="M44 46 V34 Q44 17 60 17 Q76 17 76 34 V46" fill="none" stroke="#a81f52" stroke-width="6" stroke-linecap="round" />

            {{-- Bag body --}}
            <path d="M34 42 H86 Q92 42 92.8 48 L98 94 Q99 103 90 103 H30 Q21 103 22 94 L27.2 48 Q28 42 34 42 Z" fill="url(#{{ $uid }}-body)" />
            <path d="M27.6 46 H92.4 L93 53 H27 Z" fill="#861b45" opacity="0.18" />
            <ellipse cx="40" cy="60" rx="7" ry="13" fill="#ffffff" opacity="0.22" transform="rotate(14 40 60)" />
            <path d="M60 98 C53.5 93 53.5 88.5 56.8 88.5 C58.5 88.5 59.5 89.6 60 90.6 C60.5 89.6 61.5 88.5 63.2 88.5 C66.5 88.5 66.5 93 60 98 Z" fill="#ffffff" opacity="0.85" />

            {{-- Face --}}
            <g class="mya-face">
                @if ($mood === 'concerned')
                    <path d="M41 60 L52 57" stroke="#3f0c22" stroke-width="2.6" stroke-linecap="round" />
                    <path d="M79 60 L68 57" stroke="#3f0c22" stroke-width="2.6" stroke-linecap="round" />
                @elseif ($mood === 'caring')
                    <path d="M41.5 59.5 Q46 56 52 58.5" fill="none" stroke="#3f0c22" stroke-width="2.4" stroke-linecap="round" />
                    <path d="M78.5 59.5 Q74 56 68 58.5" fill="none" stroke="#3f0c22" stroke-width="2.4" stroke-linecap="round" />
                @endif

                @if ($hasOpenEyes)
                    <g class="mya-eyes">
                        <ellipse class="mya-eye" cx="48" cy="68" rx="5.2" ry="6.4" fill="#3f0c22" />
                        <ellipse class="mya-eye" cx="72" cy="68" rx="5.2" ry="6.4" fill="#3f0c22" />
                        <circle cx="{{ 49.8 + $eyeShift['x'] }}" cy="{{ 65.6 + $eyeShift['y'] }}" r="1.9" fill="#ffffff" />
                        <circle cx="{{ 73.8 + $eyeShift['x'] }}" cy="{{ 65.6 + $eyeShift['y'] }}" r="1.9" fill="#ffffff" />
                    </g>
                @elseif ($mood === 'happy')
                    <path d="M42.5 70 Q48 62 53.5 70" fill="none" stroke="#3f0c22" stroke-width="3" stroke-linecap="round" />
                    <path d="M66.5 70 Q72 62 77.5 70" fill="none" stroke="#3f0c22" stroke-width="3" stroke-linecap="round" />
                @else
                    <path d="M42.5 68 Q48 73 53.5 68" fill="none" stroke="#3f0c22" stroke-width="3" stroke-linecap="round" />
                    <path d="M66.5 68 Q72 73 77.5 68" fill="none" stroke="#3f0c22" stroke-width="3" stroke-linecap="round" />
                @endif

                <ellipse cx="39" cy="78" rx="5" ry="3.2" fill="#ffe7ef" opacity="0.75" />
                <ellipse cx="81" cy="78" rx="5" ry="3.2" fill="#ffe7ef" opacity="0.75" />

                @switch($mood)
                    @case('happy')
                        <path d="M52 78 Q60 91 68 78 Z" fill="#3f0c22" stroke="#3f0c22" stroke-width="1.5" stroke-linejoin="round" />
                        <ellipse cx="60" cy="84" rx="3.6" ry="2" fill="#f07aa4" />
                        @break
                    @case('talking')
                        <ellipse class="mya-mouth-talk" cx="60" cy="81" rx="4.6" ry="3.8" fill="#3f0c22" />
                        @break
                    @case('thinking')
                        <path d="M55 81.5 Q60 79.5 65 80.5" fill="none" stroke="#3f0c22" stroke-width="2.6" stroke-linecap="round" />
                        @break
                    @case('sleeping')
                        <ellipse cx="60" cy="81" rx="2.6" ry="2.1" fill="#3f0c22" />
                        @break
                    @case('caring')
                        <path d="M55 82 Q60 79.5 65 82" fill="none" stroke="#3f0c22" stroke-width="2.6" stroke-linecap="round" />
                        @break
                    @case('concerned')
                        <path d="M52 82.5 Q56 79.5 60 82.5 Q64 85.5 68 82.5" fill="none" stroke="#3f0c22" stroke-width="2.6" stroke-linecap="round" />
                        @break
                    @default
                        <path d="M53 79 Q60 86 67 79" fill="none" stroke="#3f0c22" stroke-width="2.8" stroke-linecap="round" />
                @endswitch
            </g>

            {{-- Thrift price-tag charm --}}
            <g class="mya-tag">
                <path d="M47 30 Q42 33 37.5 40" fill="none" stroke="#a81f52" stroke-width="1.6" stroke-linecap="round" />
                <path d="M31 40.5 Q31 39 32.5 39 H42.5 Q44 39 44 40.5 V53 L37.5 59 L31 53 Z" fill="#ffffff" stroke="#f8a9c5" stroke-width="1.4" stroke-linejoin="round" />
                <circle cx="37.5" cy="43.5" r="1.7" fill="#f07aa4" />
                <path d="M37.5 54 C34.3 51.6 34.3 49.2 36 49.2 C36.8 49.2 37.3 49.8 37.5 50.3 C37.7 49.8 38.2 49.2 39 49.2 C40.7 49.2 40.7 51.6 37.5 54 Z" fill="#e5497f" />
            </g>
        </g>
    </g>

    {{-- Mood extras --}}
    @switch($mood)
        @case('thinking')
            <g class="mya-dots" fill="#cc2a64">
                <circle cx="90" cy="20" r="3.2" />
                <circle cx="99.5" cy="13" r="3.8" />
                <circle cx="110" cy="7" r="4.4" />
            </g>
            @break
        @case('happy')
            <g class="mya-sparkles" fill="#f07aa4">
                <path d="M101 22 l2 5.2 5.2 2 -5.2 2 -2 5.2 -2 -5.2 -5.2 -2 5.2 -2 Z" />
                <path d="M110 44 l1.2 3.1 3.1 1.2 -3.1 1.2 -1.2 3.1 -1.2 -3.1 -3.1 -1.2 3.1 -1.2 Z" />
            </g>
            @break
        @case('sleeping')
            <g class="mya-zzz" fill="#a81f52" font-family="Montserrat, Inter, sans-serif" font-weight="800">
                <text x="88" y="34" font-size="11">z</text>
                <text x="97" y="22" font-size="15">z</text>
            </g>
            @break
        @case('caring')
            <path class="mya-heart" d="M100 34 C91 27 91 20 95.8 20 C98 20 99.3 21.6 100 23 C100.7 21.6 102 20 104.2 20 C109 20 109 27 100 34 Z" fill="#e5497f" />
            @break
        @case('concerned')
            <path class="mya-sweat" d="M90 44 Q85.5 52 90 55 Q94.5 52 90 44 Z" fill="#9fd3f5" stroke="#5aa9dc" stroke-width="1" />
            @break
    @endswitch
</svg>
