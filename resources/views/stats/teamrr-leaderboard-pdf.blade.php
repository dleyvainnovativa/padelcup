<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { color: #111; font-size: 11px; margin: 28px 32px; }
    h1 { font-size: 18px; margin: 0 0 2px; }
    h2 { font-size: 13px; margin: 18px 0 6px; border-bottom: 1px solid #ccc; padding-bottom: 3px; }
    .sub { color: #666; font-size: 10px; margin-bottom: 4px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    th, td { text-align: left; padding: 4px 6px; border-bottom: 1px solid #eee; }
    th { background: #f4f4f4; font-size: 10px; text-transform: uppercase; letter-spacing: .03em; }
    td.c, th.c { text-align: center; }
    td.r, th.r { text-align: right; }
    .muted { color: #888; }
    .pts { font-weight: bold; }
</style>
</head>
<body>
    <h1>Posiciones por equipos</h1>
    <div class="sub">{{ $tournament->name }} · {{ now()->timezone('America/Mexico_City')->isoFormat('D MMM YYYY, HH:mm') }}</div>

    <h2>General</h2>
    @if(empty($overall))
    <div class="muted">Aún no hay resultados confirmados.</div>
    @else
    <table>
        <thead><tr><th>#</th><th>Equipo</th><th class="c">PJ</th><th class="c">PG</th><th class="c">Sets</th><th class="c">Dif S</th><th class="c">Juegos</th><th class="c">Dif J</th><th class="r">Pts</th></tr></thead>
        <tbody>
            @foreach($overall as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $row['team']->name }}@if($row['team']->region) <span class="muted">· {{ $row['team']->region }}</span>@endif</td>
                <td class="c">{{ $row['played'] }}</td>
                <td class="c">{{ $row['wins'] }}</td>
                <td class="c">{{ $row['sets_for'] }}-{{ $row['sets_against'] }}</td>
                <td class="c">{{ ($row['sets_diff'] > 0 ? '+' : '') . $row['sets_diff'] }}</td>
                <td class="c">{{ $row['games_for'] }}-{{ $row['games_against'] }}</td>
                <td class="c">{{ ($row['games_diff'] > 0 ? '+' : '') . $row['games_diff'] }}</td>
                <td class="r pts">{{ $row['points'] }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    @foreach($categories as $entry)
    <h2>{{ $entry['category']->name }}</h2>
    @if(empty($entry['rows']))
    <div class="muted">Sin resultados confirmados.</div>
    @else
    <table>
        <thead><tr><th>#</th><th>Equipo</th><th class="c">PJ</th><th class="c">PG</th><th class="c">Sets</th><th class="c">Dif S</th><th class="c">Juegos</th><th class="c">Dif J</th><th class="r">Pts</th></tr></thead>
        <tbody>
            @foreach($entry['rows'] as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $row['team']->name }}</td>
                <td class="c">{{ $row['played'] }}</td>
                <td class="c">{{ $row['wins'] }}</td>
                <td class="c">{{ $row['sets_for'] }}-{{ $row['sets_against'] }}</td>
                <td class="c">{{ ($row['sets_diff'] > 0 ? '+' : '') . $row['sets_diff'] }}</td>
                <td class="c">{{ $row['games_for'] }}-{{ $row['games_against'] }}</td>
                <td class="c">{{ ($row['games_diff'] > 0 ? '+' : '') . $row['games_diff'] }}</td>
                <td class="r pts">{{ $row['points'] }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif
    @endforeach
</body>
</html>
