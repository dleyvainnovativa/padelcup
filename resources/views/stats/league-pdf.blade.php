@php
    $fmt = fn ($n) => number_format((int) $n);
    $dr = null;
    if ($stats['date_from'] && $stats['date_to']) {
        $dr = $stats['date_from']->isoFormat('D MMM YYYY') . ' – ' . $stats['date_to']->isoFormat('D MMM YYYY');
    }
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 32px 34px; }
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #1a1a2e; font-size: 11px; }
    .head { border-bottom: 2.5px solid #0e3b2e; padding-bottom: 12px; margin-bottom: 16px; }
    .head .r { float: right; text-align: right; color: #6b756f; font-size: 10px; margin-top: 4px; }
    .head h1 { font-size: 20px; margin: 2px 0; color: #0e3b2e; }
    .head .sub { font-size: 11px; color: #6b756f; }
    .head .own { font-size: 10px; color: #8a948f; text-transform: uppercase; letter-spacing: .04em; }
    .tiles { width: 100%; border-collapse: separate; border-spacing: 6px; margin: 4px 0 10px; }
    .tiles td { width: 25%; background: #f4f6f5; border: 0.7px solid #dde4e0; border-radius: 6px; padding: 10px 6px; text-align: center; }
    .tiles .v { font-size: 22px; font-weight: bold; color: #0e3b2e; }
    .tiles .l { font-size: 8.5px; color: #6b756f; text-transform: uppercase; letter-spacing: .03em; }
    .section { font-size: 12px; font-weight: bold; color: #0e3b2e; margin: 14px 0 6px; }
    table.kv { width: 100%; border-collapse: collapse; }
    table.kv td { border-bottom: 0.7px solid #e6ebe8; padding: 6px 8px; font-size: 10.5px; }
    table.kv td.k { color: #6b756f; width: 62%; }
    table.kv td.n { text-align: right; font-weight: bold; }
    table.st { width: 100%; border-collapse: collapse; }
    table.st th { background: #0e3b2e; color: #fff; font-size: 9px; text-transform: uppercase; padding: 5px 8px; text-align: left; }
    table.st th.n, table.st td.n { text-align: center; }
    table.st td { border-bottom: 0.7px solid #e6ebe8; padding: 5px 8px; font-size: 10px; }
    .foot { margin-top: 18px; border-top: 0.7px solid #e6ebe8; padding-top: 8px; font-size: 8.5px; color: #9aa29d; }
</style>
</head>
<body>
    <div class="head">
        <div class="r">Generado: {{ $generatedAt->isoFormat('D MMM YYYY, HH:mm') }}<br>@if($dr){{ $dr }}@endif</div>
        @if($league->region)<div class="own">{{ $league->region }}</div>@endif
        <h1>{{ $league->name }}</h1>
        <div class="sub">Resumen de la liga · Estadísticas</div>
    </div>

    <table class="tiles">
        <tr>
            <td><div class="v">{{ $fmt($stats['teams']) }}</div><div class="l">Equipos</div></td>
            <td><div class="v">{{ $fmt($stats['unique_players']) }}</div><div class="l">Jugadores únicos</div></td>
            <td><div class="v">{{ $fmt($stats['jornadas']) }}</div><div class="l">Jornadas</div></td>
            <td><div class="v">{{ $fmt($stats['regions']) }}</div><div class="l">Regiones</div></td>
        </tr>
        <tr>
            <td><div class="v">{{ $fmt($stats['fixtures']) }}</div><div class="l">Enfrentamientos</div></td>
            <td><div class="v">{{ $fmt($stats['matchups_played']) }}</div><div class="l">Duelos jugados</div></td>
            <td><div class="v">{{ $fmt($stats['sets']) }}</div><div class="l">Sets jugados</div></td>
            <td><div class="v">{{ $fmt($stats['games']) }}</div><div class="l">Games jugados</div></td>
        </tr>
    </table>

    <div class="section">Resumen</div>
    <table class="kv">
        <tr><td class="k">Equipos participantes</td><td class="n">{{ $fmt($stats['teams']) }}</td></tr>
        <tr><td class="k">Jugadores únicos (deduplicados por nombre)</td><td class="n">{{ $fmt($stats['unique_players']) }}</td></tr>
        <tr><td class="k">Jornadas (calendarizadas)</td><td class="n">{{ $fmt($stats['jornadas']) }} ({{ $fmt($stats['jornadas_done']) }})</td></tr>
        <tr><td class="k">Enfrentamientos equipo vs equipo</td><td class="n">{{ $fmt($stats['fixtures']) }}</td></tr>
        <tr><td class="k">Parejas armadas</td><td class="n">{{ $fmt($stats['pairs']) }}</td></tr>
        <tr><td class="k">Duelos jugados / totales</td><td class="n">{{ $fmt($stats['matchups_played']) }} / {{ $fmt($stats['matchups_total']) }}</td></tr>
        @if($stats['leader'])
        <tr><td class="k">Líder actual de la tabla</td><td class="n">{{ $stats['leader']['name'] }} ({{ $stats['leader']['pts'] }} pts)</td></tr>
        @endif
    </table>

    @if(!empty($stats['standings']) && $stats['leader'])
    <div class="section">Tabla de posiciones</div>
    <table class="st">
        <thead><tr><th>#</th><th>Equipo</th><th class="n">PJ</th><th class="n">G</th><th class="n">E</th><th class="n">P</th><th class="n">Pts</th></tr></thead>
        <tbody>
            @foreach($stats['standings'] as $r)
            <tr>
                <td>{{ $r['rank'] }}</td><td>{{ $r['name'] }}</td>
                <td class="n">{{ $r['P'] }}</td><td class="n">{{ $r['W'] }}</td>
                <td class="n">{{ $r['D'] }}</td><td class="n">{{ $r['L'] }}</td>
                <td class="n"><strong>{{ $r['pts'] }}</strong></td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    <div class="foot">
        Datos de la plataforma Voleo. «Jugadores únicos» consolida nombres equivalentes entre equipos.
        Puntos de liga: 3 victoria, 1 empate, 0 derrota.
    </div>
</body>
</html>
