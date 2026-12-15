@php
    $fmt = fn ($n) => number_format((int) $n);
    $money = fn ($c) => '$' . number_format(((int) $c) / 100, 2) . ' MXN';
    $maxPeople = collect($stats['growth'])->max('people') ?: 1;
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
    .head img { height: 30px; }
    .head { border-bottom: 2.5px solid #0e3b2e; padding-bottom: 12px; margin-bottom: 16px; }
    .head .r { float: right; text-align: right; color: #6b756f; font-size: 10px; margin-top: 4px; }
    .head h1 { font-size: 20px; margin: 2px 0 2px; color: #0e3b2e; }
    .head .sub { font-size: 11px; color: #6b756f; }
    .head .own { font-size: 10px; color: #8a948f; text-transform: uppercase; letter-spacing: .04em; }

    .tiles { width: 100%; border-collapse: separate; border-spacing: 6px; margin: 4px 0 10px; }
    .tiles td {
        width: 25%; background: #f4f6f5; border: 0.7px solid #dde4e0;
        border-radius: 6px; padding: 10px 6px; text-align: center; vertical-align: middle;
    }
    .tiles .v { font-size: 22px; font-weight: bold; color: #0e3b2e; }
    .tiles .l { font-size: 8.5px; color: #6b756f; text-transform: uppercase; letter-spacing: .03em; }
    .tiles .s { font-size: 8px; color: #9aa29d; }

    .section { font-size: 12px; font-weight: bold; color: #0e3b2e; margin: 14px 0 6px; }
    table.kv { width: 100%; border-collapse: collapse; }
    table.kv td { border-bottom: 0.7px solid #e6ebe8; padding: 6px 8px; font-size: 10.5px; }
    table.kv td.k { color: #6b756f; width: 62%; }
    table.kv td.n { text-align: right; font-weight: bold; color: #1a1a2e; }

    table.grow { width: 100%; border-collapse: collapse; }
    table.grow th { background: #0e3b2e; color: #fff; font-size: 9px; text-transform: uppercase; letter-spacing:.03em; padding: 5px 8px; text-align: left; }
    table.grow th.n, table.grow td.n { text-align: right; }
    table.grow td { border-bottom: 0.7px solid #e6ebe8; padding: 5px 8px; font-size: 10px; }
    .bar-wrap { background: #eef2f0; border-radius: 3px; height: 9px; width: 100%; }
    .bar { background: #0e3b2e; height: 9px; border-radius: 3px; }

    .muted { color: #9aa29d; font-style: italic; }
    .foot { margin-top: 18px; border-top: 0.7px solid #e6ebe8; padding-top: 8px; font-size: 8.5px; color: #9aa29d; }
    .eco { background: #0e3b2e; border-radius: 6px; padding: 12px 14px; color: #fff; margin-top: 4px; }
    .eco .v { font-size: 22px; font-weight: bold; }
    .eco .l { font-size: 9px; text-transform: uppercase; letter-spacing: .04em; opacity: .85; }
</style>
</head>
<body>
    <div class="head">
        <div class="r">
            Generado: {{ $generatedAt->isoFormat('D MMM YYYY, HH:mm') }}<br>
            @if($dr){{ $dr }}@endif
        </div>
        <img src="{{ public_path('img/voleo-logo.png') }}" alt="Voleo">
        <h1>{{ $title }}  @if($owner)<div class="own">{{ $owner }}</div>@endif</h1>
        <div class="sub">{{ $subtitle }} · Estadísticas</div>
    </div>

    {{-- Headline tiles --}}
    <table class="tiles">
        <tr>
            <td><div class="v">{{ $fmt($stats['unique_people']) }}</div><div class="l">Personas únicas</div></td>
            <td><div class="v">{{ $fmt($stats['repeat_people']) }}</div><div class="l">Repiten</div><div class="s">{{ $stats['repeat_pct'] }}% del total</div></td>
            <td><div class="v">{{ $fmt($stats['entries']) }}</div><div class="l">Inscripciones</div><div class="s">participaciones</div></td>
            <td><div class="v">{{ $fmt($stats['tournaments_count']) }}</div><div class="l">Torneos</div></td>
        </tr>
        <tr>
            <td><div class="v">{{ $fmt($stats['days']) }}</div><div class="l">Días de competencia</div></td>
            <td><div class="v">{{ $fmt($stats['matches_played']) }}</div><div class="l">Partidos jugados</div></td>
            <td><div class="v">{{ $fmt($stats['play_hours']) }}</div><div class="l">Horas de juego</div></td>
            <td><div class="v">{{ $fmt($stats['venues']) }}</div><div class="l">Sedes</div><div class="s">{{ $stats['courts_used'] }}/{{ $stats['courts_total'] }} canchas usadas</div></td>
        </tr>
    </table>

    {{-- Participation --}}
    <div class="section">Participación</div>
    <table class="kv">
        <tr><td class="k">Personas únicas (deduplicadas por nombre)</td><td class="n">{{ $fmt($stats['unique_people']) }}</td></tr>
        <tr><td class="k">Jugadores que repitieron en más de un torneo</td><td class="n">{{ $fmt($stats['repeat_people']) }} ({{ $stats['repeat_pct'] }}%)</td></tr>
        <tr><td class="k">Inscripciones totales (participaciones)</td><td class="n">{{ $fmt($stats['entries']) }}</td></tr>
        <tr><td class="k">Parejas / equipos</td><td class="n">{{ $fmt($stats['pairs']) }}</td></tr>
        <tr><td class="k">Dobles / individuales</td><td class="n">{{ $fmt($stats['doubles']) }} / {{ $fmt($stats['singles']) }}</td></tr>
        <tr><td class="k">Categorías</td><td class="n">{{ $fmt($stats['categories_count']) }}</td></tr>
        <tr><td class="k">Audiencia contactable (email o teléfono)</td><td class="n">{{ $fmt($stats['reachable']) }} ({{ $stats['reachable_pct'] }}%)</td></tr>
    </table>

    {{-- On-court --}}
    <div class="section">Actividad en cancha</div>
    <table class="kv">
        <tr><td class="k">Partidos jugados / programados</td><td class="n">{{ $fmt($stats['matches_played']) }} / {{ $fmt($stats['matches_total']) }}</td></tr>
        <tr><td class="k">Horas de juego acumuladas</td><td class="n">{{ $fmt($stats['play_hours']) }} h</td></tr>
        <tr><td class="k">Duración promedio por partido</td><td class="n">{{ $stats['avg_match_minutes'] }} min</td></tr>
        <tr><td class="k">Canchas utilizadas</td><td class="n">{{ $stats['courts_used'] }} de {{ $stats['courts_total'] }}</td></tr>
        @if($stats['busiest_day'])
        <tr><td class="k">Día más activo</td><td class="n">{{ \Illuminate\Support\Carbon::parse($stats['busiest_day'])->isoFormat('D MMM YYYY') }} ({{ $stats['busiest_day_count'] }} partidos)</td></tr>
        @endif
    </table>

    {{-- Growth --}}
    @if(count($stats['growth']) > 1)
    <div class="section">Crecimiento por torneo</div>
    <table class="grow">
        <thead><tr>
            <th>Torneo</th><th>Fecha</th><th style="width:34%;">Personas</th>
            <th class="n">Nuevos</th><th class="n">Recurrentes</th>
        </tr></thead>
        <tbody>
            @foreach($stats['growth'] as $g)
            <tr>
                <td>{{ $g['name'] }}</td>
                <td>{{ $g['label'] }}</td>
                <td>
                    <div class="bar-wrap"><div class="bar" style="width: {{ max(3, round($g['people'] / $maxPeople * 100)) }}%;"></div></div>
                    <span style="font-size:8.5px;color:#6b756f;">{{ $fmt($g['people']) }}</span>
                </td>
                <td class="n">{{ $fmt($g['new']) }}</td>
                <td class="n">{{ $fmt($g['returning']) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    {{-- Economic --}}
    @if($stats['paid_count'] > 0)
    <!-- <div class="section">Derrama económica</div>
    <table style="width:100%; border-collapse: separate; border-spacing: 6px 0;"><tr>
        <td class="eco" style="width:50%;">
            <div class="v">{{ $money($stats['revenue_centavos']) }}</div>
            <div class="l">Inscripciones pagadas (monto)</div>
        </td>
        <td class="eco" style="width:50%;">
            <div class="v">{{ $fmt($stats['paid_count']) }}</div>
            <div class="l">Inscripciones pagadas (cantidad)</div>
        </td>
    </tr></table> -->
    @endif

    <div class="foot">
        Datos de la plataforma Voleo. «Personas únicas» consolida nombres equivalentes entre torneos.
        Las horas de juego suman la duración de los partidos con resultado. Este reporte no incluye analítica web.
    </div>
</body>
</html>
