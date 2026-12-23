{!! $heading !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if ($code)
{!! $code !!}

@endif
@if ($action)
{!! $action['label'] !!}: {!! $action['url'] !!}

@endif
{!! $footnote !!}

Wear Me Maanyag Thrift Store
