<!DOCTYPE html>
<html lang="es" class="theme-dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $tournament->name }} — Posiciones</title>
    @vite(['resources/css/app.css'])
    <style>
        .dlb-body { background: var(--bg, #0b0f0d); color: var(--text, #e9f0ec); margin: 0; }
        .dlb { min-height: 100vh; padding: 2.2vh 2.4vw; display: flex; flex-direction: column; }
        .dlb__top { display: flex; align-items: center; justify-content: space-between; margin-bottom: 2vh; }
        .dlb__brand { display: flex; align-items: center; gap: 14px; }
        .dlb__title { text-align: center; }
        .dlb__title h1 { font-size: 2.2vw; margin: 0; line-height: 1.1; }
        .dlb__title .dlb__section { font-size: 1.5vw; color: var(--accent, #d9f27a); font-weight: 700; margin-top: 2px; }
        .dlb__clock { font-size: 1.6vw; font-weight: 700; text-align: right; }
        .dlb__clock small { display: block; font-size: .9vw; color: var(--text-muted, #9fb0a8); font-weight: 500; }
        .dlb__board { flex: 1; display: flex; align-items: flex-start; }
        table.dlb__t { width: 100%; border-collapse: collapse; font-size: 1.7vw; }
        .dlb__t th { text-align: center; color: var(--text-muted, #9fb0a8); font-size: 1.05vw; text-transform: uppercase; letter-spacing: .04em; padding: 1vh 1vw; border-bottom: 2px solid var(--border, #243029); }
        .dlb__t th.l, .dlb__t td.l { text-align: left; }
        .dlb__t th.r, .dlb__t td.r { text-align: right; }
        .dlb__t td { padding: 1.15vh 1vw; border-bottom: 1px solid var(--border, #1b241f); }
        .dlb__t tr:nth-child(odd) td { background: color-mix(in srgb, var(--surface, #141a16) 55%, transparent); }
        .dlb__pos { color: var(--text-muted, #9fb0a8); width: 3vw; text-align: center; }
        .dlb__team { font-weight: 700; }
        .dlb__region { color: var(--text-muted, #9fb0a8); font-weight: 500; font-size: .75em; }
        .dlb__pts { color: var(--accent, #d9f27a); font-weight: 800; font-size: 2vw; }
        .dlb__empty { font-size: 1.6vw; color: var(--text-muted, #9fb0a8); margin: auto; }
        .dlb__foot { text-align: center; color: var(--text-muted, #9fb0a8); font-size: .9vw; margin-top: 1.5vh; }
    </style>
</head>
<body class="dlb-body">
@php
    $sections = [];
    if (!empty($overall)) $sections[] = ['title' => 'General', 'rows' => $overall];
    foreach ($categories as $entry) {
        if (!empty($entry['rows'])) $sections[] = ['title' => $entry['category']->name, 'rows' => $entry['rows']];
    }
@endphp
<div class="dlb">
    <header class="dlb__top">
        <div class="dlb__brand"><x-logo :height="42" /></div>
        <div class="dlb__title">
            <h1>{{ $tournament->name }}</h1>
            <div class="dlb__section" data-board-title>Posiciones por equipos</div>
        </div>
        <div class="dlb__clock">
            <span data-clock>--:--</span>
            <small>{{ \Carbon\Carbon::now('America/Mexico_City')->translatedFormat('D d M') }}</small>
        </div>
    </header>

    <div class="dlb__board">
        @if(empty($sections))
        <div class="dlb__empty">Aún no hay resultados confirmados.</div>
        @else
        @foreach($sections as $si => $sec)
        <section data-board-section data-title="{{ $sec['title'] }}" style="width:100%;{{ $si === 0 ? '' : 'display:none;' }}">
            <table class="dlb__t">
                <thead><tr>
                    <th class="dlb__pos">#</th><th class="l">Equipo</th>
                    <th>PJ</th><th>PG</th><th>Dif S</th><th>Dif J</th><th class="r">Pts</th>
                </tr></thead>
                <tbody>
                    @foreach($sec['rows'] as $i => $row)
                    @php $ds = $row['sets_diff']; $dj = $row['games_diff']; @endphp
                    <tr>
                        <td class="dlb__pos">{{ $i + 1 }}</td>
                        <td class="l"><span class="dlb__team">{{ $row['team']->name }}</span>@if($si===0 && $row['team']->region) <span class="dlb__region">{{ $row['team']->region }}</span>@endif</td>
                        <td>{{ $row['played'] }}</td>
                        <td>{{ $row['wins'] }}</td>
                        <td>{{ ($ds > 0 ? '+' : '') . $ds }}</td>
                        <td>{{ ($dj > 0 ? '+' : '') . $dj }}</td>
                        <td class="r dlb__pts">{{ $row['points'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
        @endforeach
        @endif
    </div>

    <div class="dlb__foot">voleo.mx</div>
</div>

<script>
(function () {
    // Clock
    function tick() {
        var el = document.querySelector('[data-clock]');
        if (el) el.textContent = new Date().toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'America/Mexico_City' });
    }
    tick(); setInterval(tick, 1000 * 20);

    // Rotate sections
    var sections = Array.prototype.slice.call(document.querySelectorAll('[data-board-section]'));
    var titleEl = document.querySelector('[data-board-title]');
    var i = 0;
    function show(n) {
        sections.forEach(function (s, k) { s.style.display = k === n ? 'block' : 'none'; });
        if (titleEl && sections[n]) titleEl.textContent = sections[n].getAttribute('data-title');
    }
    if (sections.length) {
        show(0);
        if (sections.length > 1) setInterval(function () { i = (i + 1) % sections.length; show(i); }, {{ $rotate }} * 1000);
    }

    // Refresh data by reloading periodically.
    setTimeout(function () { location.reload(); }, {{ $refresh }} * 1000);
})();
</script>
</body>
</html>
