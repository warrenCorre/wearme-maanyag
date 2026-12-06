<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Maanyag Store Report</title>
    @include('reports.exports._style')
    <style>
        .assistant-report .context-line { margin-top: 10px; }
        .assistant-report .section-title { margin: 14px 0 3px; page-break-after: avoid; }
        .assistant-report .scope { margin: 0 0 7px; color: #475569; font-size: 9px; }
        .assistant-report .cards { margin-top: 5px; }
        .assistant-report .cards td { padding: 7px 9px; }
        .assistant-report table.report th { padding: 6px; }
        .assistant-report table.report td { padding: 5px 6px; font-size: 9px; }
        .assistant-report table.report tr { page-break-inside: avoid; }
        .assistant-report .note { margin-top: 5px; padding: 7px 9px; }
        .assistant-report .note p { margin: 0 0 4px; }
        .assistant-report .note p:last-child { margin-bottom: 0; }
        .assistant-report .signals-note { padding: 12px 14px; line-height: 1.5; }
        .assistant-report .signals-note p { margin-bottom: 9px; }
    </style>
</head>
<body class="assistant-report">
    <table class="topbar" cellpadding="0" cellspacing="0"><tr><td>&nbsp;</td></tr></table>
    <table class="header" cellpadding="0" cellspacing="0">
        <tr>
            <td width="65%">
                <h1>Wear Me Maanyag</h1>
                <p class="tagline">Thrift Store &middot; Maanyag Report</p>
            </td>
            <td width="35%" class="header-meta">Generated<br>{{ $generatedAt->format('M j, Y · g:i A') }} Philippine time</td>
        </tr>
    </table>

    <p class="context-line"><span class="label">Report scope</span><br>
        Selected verified store sections. Each section states its own time scope. Historical inventory requires a complete recorded day; current balances are not historical snapshots.
    </p>

    @foreach ($sections as $section)
        <p class="section-title">{{ $section['title'] }}</p>
        <p class="scope">{{ $section['scope'] }}</p>

        @if ($section['type'] === 'metrics')
            <table class="cards" cellspacing="6" cellpadding="0"><tr>
                @foreach ($section['metrics'] as $metric)
                    <td><p class="card-label">{{ $metric['label'] }}</p><p class="card-value">{{ $metric['value'] }}</p></td>
                @endforeach
            </tr></table>
        @elseif ($section['type'] === 'table')
            @if ($section['rows'] === [])
                <div class="note">{{ $section['empty_message'] }}</div>
            @else
                <table class="report" cellspacing="0" cellpadding="0">
                    <thead><tr>
                        @foreach ($section['columns'] as $column)
                            <th>{{ $column['label'] }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($section['rows'] as $row)
                            <tr class="{{ $loop->index % 2 === 1 ? 'alt' : '' }}">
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
