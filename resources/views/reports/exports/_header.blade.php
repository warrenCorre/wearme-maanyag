{{-- The title without its dates, which stand on their own line. --}}
@php($heading = \Illuminate\Support\Str::replaceLast(', '.$when, '', $title))
<div class="foot">Calculated from the store records of Wear Me Maanyag</div>

<div class="header">
    <img class="back" src="{{ \App\Services\ReportPdf::picture('report-header.jpg') }}" alt="">
    <div @class(['title', 'long' => mb_strlen($heading) > 34])>
        <p class="store">Wear Me Maanyag</p>
        <h1>{{ $heading }}</h1>
        <p class="when">{{ ucfirst($when) }}</p>
    </div>
    <p class="meta">Made on<br>{{ $generatedAt->format('M j, Y') }}<br>{{ $generatedAt->format('g:i A') }}</p>
</div>
