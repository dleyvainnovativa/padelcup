<!DOCTYPE html>
<html lang="es" data-theme="{{ $theme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $tournament->name }} — Posiciones</title>
    @vite(['resources/css/app.css'])
    <style>
        .dlb-body { background: var(--bg, #0b0f0d); color: var(--text, #e9f0ec); margin: 0; }
        .dlb { --dpos:#7fd1a3; --dneg:#e5888a; min-height: 100vh; padding: 2.2vh 2.4vw; display: flex; flex-direction: column; }
        [data-theme="light"] .dlb { --dpos:#1a7f55; --dneg:#b4453f; }
        .dlb__top { display: flex; align-items: center; justify-content: space-between; margin-bottom: 2.4vh; }
        .dlb__brand { display: flex; align-items: center; gap: 14px; }
        .dlb__title { text-align: center; }
        .dlb__title h1 { font-size: 2.2vw; margin: 0; line-height: 1.1; }
        .dlb__title .dlb__section { font-size: 1.5vw; color: var(--accent, #d9f27a); font-weight: 700; margin-top: 2px; }
        .dlb__clock { font-size: 1.6vw; font-weight: 700; text-align: right; }
        .dlb__clock small { display: block; font-size: .9vw; color: var(--text-muted, #9fb0a8); font-weight: 500; }
        .dlb__board { flex: 1; }
        /* Card rows (design C), sized for a TV. */
        .dlb__cards { display: flex; flex-direction: column; gap: 1.4vh; }
        .dlb__card { display: flex; align-items: center; gap: 1.8vw; background: var(--surface, #141a16); border: 1px solid var(--border, #243029); border-radius: 1vw; padding: 1.7vh 2vw; }
        .dlb__card--lead { border-color: var(--accent, #d9f27a); }
        .dlb__rk { width: 3.2vw; height: 3.2vw; flex: none; border-radius: 50%; display: grid; place-items: center; font-weight: 800; font-size: 1.5vw; background: var(--bg-subtle, #1b241f); color: var(--text-muted, #9fb0a8); }
        .dlb__card--lead .dlb__rk { background: var(--accent, #d9f27a); color: var(--on-accent, #0e3b2e); }
        .dlb__nm { flex: 1; min-width: 0; }
        .dlb__nm b { font-size: 2.1vw; }
        .dlb__nm .dlb__reg { color: var(--text-muted, #9fb0a8); font-size: 1vw; font-weight: 500; }
        .dlb__st { display: flex; gap: 2.2vw; color: var(--text-muted, #9fb0a8); font-size: 1vw; text-align: center; text-transform: uppercase; letter-spacing: .03em; }
        .dlb__st b { display: block; color: var(--text, #e9f0ec); font-size: 1.6vw; font-weight: 700; letter-spacing: 0; text-transform: none; margin-top: .3vh; }
        .dlb__pos { color: var(--dpos) !important; }
        .dlb__neg { color: var(--dneg) !important; }
        .dlb__pt { flex: none; text-align: right; min-width: 4.5vw; }
        .dlb__pt b { font-size: 3.2vw; font-weight: 800; color: var(--accent, #d9f27a); line-height: 1; }
        .dlb__pt span { display: block; font-size: .95vw; color: var(--text-muted, #9fb0a8); text-transform: uppercase; letter-spacing: .05em; }
        .dlb__empty { font-size: 1.6vw; color: var(--text-muted, #9fb0a8); margin: auto; text-align: center; }
        .dlb__foot { text-align: center; color: var(--text-muted, #9fb0a8); font-size: .9vw; margin-top: 1.5vh; }
    </style>
</head>
<body class="dlb-body">
@php
    $sections = [];
    if (!empty($overall)) $sections[] = ['title' => 'General', 'rows' => $overall, 'general' => true];
    foreach ($categories as $entry) {
        if (!empty($entry['rows'])) $sections[] = ['title' => $entry['category']->name, 'rows' => $entry['rows'], 'general' => false];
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
        <section data-board-section data-title="{{ $sec['title'] }}" style="{{ $si === 0 ? '' : 'display:none;' }}">
            <div class="dlb__cards">
                @foreach($sec['rows'] as $i => $row)
                @php $ds = $row['sets_diff']; $dj = $row['games_diff']; @endphp
                <div class="dlb__card {{ $i === 0 ? 'dlb__card--lead' : '' }}">
                    <div class="dlb__rk">{{ $i + 1 }}</div>
                    <div class="dlb__nm">
                        <b>{{ $row['team']->name }}</b>
                        @if($sec['general'] && $row['team']->region)<span class="dlb__reg"> · {{ $row['team']->region }}</span>@endif
                    </div>
                    <div class="dlb__st">
                        <div>PJ<b>{{ $row['played'] }}</b></div>
                        <div>PG<b>{{ $row['wins'] }}</b></div>
                        <div>Sets<b>{{ $row['sets_for'] }}-{{ $row['sets_against'] }}</b></div>
                        <div>Dif S<b class="{{ $ds > 0 ? 'dlb__pos' : ($ds < 0 ? 'dlb__neg' : '') }}">{{ ($ds > 0 ? '+' : '') . $ds }}</b></div>
                        <div>Juegos<b>{{ $row['games_for'] }}-{{ $row['games_against'] }}</b></div>
                        <div>Dif J<b class="{{ $dj > 0 ? 'dlb__pos' : ($dj < 0 ? 'dlb__neg' : '') }}">{{ ($dj > 0 ? '+' : '') . $dj }}</b></div>
                    </div>
                    <div class="dlb__pt"><b>{{ $row['points'] }}</b><span>Pts</span></div>
                </div>
                @endforeach
            </div>
        </section>
        @endforeach
        @endif
    </div>

    <div class="dlb__foot">voleo.mx</div>
</div>

<script>
(function () {
    function tick() {
        var el = document.querySelector('[data-clock]');
        if (el) el.textContent = new Date().toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'America/Mexico_City' });
    }
    tick(); setInterval(tick, 1000 * 20);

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

    setTimeout(function () { location.reload(); }, {{ $refresh }} * 1000);
})();
</script>
</body>
</html>
