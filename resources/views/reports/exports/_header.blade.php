@inject('images', 'App\Services\ReportChartImage')
<table class="foot"><tr><td>Calculated from the store records of Wear Me Maanyag</td><td class="num page"></td></tr></table>

<table class="header">
    <tr>
        <td class="logo"><img src="data:image/png;base64,{{ $images->logo() }}" alt=""></td>
        <td>
            <p class="store">Wear Me Maanyag</p>
            <h1>{{ $title }}</h1>
        </td>
        <td class="meta">Made on<br>{{ $generatedAt->format('M j, Y') }}<br>{{ $generatedAt->format('g:i A') }}</td>
    </tr>
</table>
