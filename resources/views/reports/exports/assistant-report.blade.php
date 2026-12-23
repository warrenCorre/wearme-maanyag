<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Maanyag Store Report</title>
    @include('reports.exports._style')
</head>
<body class="assistant-report">
    @include('reports.exports._header', ['title' => 'Store report', 'when' => $generatedAt->format('M j, Y')])

    <p class="context-line">
        Selected verified store sections. Each section states its own time scope. Historical inventory requires a complete recorded day; current balances are not historical snapshots.
    </p>

    @foreach ($sections as $section)
        <p class="section-title">{{ $section['title'] }}</p>
        <p class="scope">{{ $section['scope'] }}</p>

        @if ($section['type'] === 'metrics')
            <table class="cards"><tr>
                @foreach ($section['metrics'] as $metric)
                    <td><div class="card"><p class="label">{{ $metric['label'] }}</p><p class="value">{{ $metric['value'] }}</p></div></td>
                @endforeach
            </tr></table>
        @elseif ($section['type'] === 'table')
            @if ($section['rows'] === [])
                <div class="note">{{ $section['empty_message'] }}</div>
            @else
                <table class="report">
                    <thead><tr>
                        @foreach ($section['columns'] as $column)
                            <th>{{ $column['label'] }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($section['rows'] as $row)
                            <tr>
                                @foreach ($row as $value)
                                    <td>{{ $value }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @else
            <div class="note{{ ($section['style'] ?? null) === 'signals' ? ' signals-note' : '' }}">
                @foreach ($section['lines'] as $line)
                    <p>{{ $line }}</p>
                @endforeach
            </div>
        @endif
    @endforeach
</body>
</html>
