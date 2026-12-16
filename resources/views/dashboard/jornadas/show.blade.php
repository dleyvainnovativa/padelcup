@extends('layouts.app')

@section('title', $jornada->name . ' · ' . $league->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Ligas', 'url' => route('leagues.index')],
        ['label' => $league->name, 'url' => route('leagues.edit', $league)],
        ['label' => $jornada->name],
    ]" />

<div class="page-head">
    <div>
        <h1>{{ $jornada->name }}</h1>
        <div class="page-sub">
            {{ $jornada->starts_on?->isoFormat('D MMM') }} – {{ $jornada->ends_on?->isoFormat('D MMM YYYY') }}
            @if($jornada->submission_deadline) · límite {{ $jornada->submission_deadline->isoFormat('D MMM, HH:mm') }}@endif
        </div>
    </div>
    <div>
        @php $badge = ['abierta'=>'success','cerrada'=>'secondary','calendarizada'=>'info'][$jornada->status] ?? 'secondary'; @endphp
        <span class="badge bg-{{ $badge }}-subtle text-{{ $badge }}">{{ $jornada->statusLabel() }}</span>
    </div>
</div>

@include('dashboard.partials.flash')

{{-- Status controls --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h6 mb-2">Estado</h2>
    <div class="d-flex gap-2 flex-wrap">
        @foreach(\App\Models\Jornada::STATUSES as $s)
        <form method="POST" action="{{ route('leagues.jornadas.status', [$league, $jornada]) }}" class="d-inline">
            @csrf
            <input type="hidden" name="status" value="{{ $s }}">
            <button class="btn btn-sm {{ $jornada->status === $s ? 'btn-accent' : 'btn-soft' }}">
                {{ ['abierta'=>'Abrir','cerrada'=>'Cerrar','calendarizada'=>'Marcar calendarizada'][$s] }}
            </button>
        </form>
        @endforeach
    </div>
    <div class="page-sub mt-2">Mientras está <strong>abierta</strong>, los líderes pueden editar preferencias y parejas. Al cerrarla, se bloquean.</div>
</div></div>

{{-- Submissions per team --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h6 mb-2">Envíos por equipo</h2>
    @if($teams->isEmpty())
    <div style="color:var(--text-muted);">La liga aún no tiene equipos.</div>
    @else
    @foreach($teams as $t)
    @php
        $teamPairs = $pairs[$t->id] ?? collect();
        $hasAvail = count(array_intersect($rosterNormByTeam[$t->id] ?? [], $availTeams->all())) > 0;
    @endphp
    <div style="border:1px solid var(--border);border-radius:var(--radius);padding:.75rem;margin-bottom:.75rem;">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <strong>{{ $t->name }}</strong>
                @if($t->region)<span class="page-sub"> · {{ $t->region }}</span>@endif
            </div>
            <div class="d-flex gap-2">
                <span class="badge {{ $hasAvail ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                    {{ $hasAvail ? 'Preferencias ✓' : 'Sin preferencias' }}
                </span>
                <span class="badge {{ $teamPairs->count() ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                    {{ $teamPairs->count() }} parejas
                </span>
            </div>
        </div>
        @if($teamPairs->count())
        <ul class="mb-0 mt-2" style="font-size:.9rem;color:var(--text-muted);">
            @foreach($teamPairs as $p)
            <li>{{ $p->name() }}@if($p->category_label) — <em>{{ $p->category_label }}</em>@endif</li>
            @endforeach
        </ul>
        @endif
    </div>
    @endforeach
    @endif
</div></div>

{{-- Fixtures --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
            <h2 class="h6 mb-1">Enfrentamientos</h2>
            <div class="page-sub">Equipo vs equipo. Genera round-robin o agrégalos a mano; dentro de cada uno arma los duelos de parejas.</div>
        </div>
        <form method="POST" action="{{ route('leagues.jornadas.fixtures.generate', [$league, $jornada]) }}"
              onsubmit="return confirm('¿Generar round-robin? Reemplaza los enfrentamientos actuales.');">
            @csrf
            <button class="btn btn-soft btn-sm"><i class="fa-solid fa-rotate me-1"></i> Generar round-robin</button>
        </form>
    </div>

    @php $fixtures = $jornada->fixtures()->with('homeTeam:id,name','awayTeam:id,name')->withCount('matchups')->get(); @endphp
    @if($fixtures->isNotEmpty())
    <table class="table align-middle mt-3 mb-3">
        <thead><tr><th>Ronda</th><th>Enfrentamiento</th><th class="text-center">Duelos</th><th class="text-end"></th></tr></thead>
        <tbody>
            @foreach($fixtures as $f)
            <tr>
                <td>{{ $f->round ? 'R'.$f->round : '—' }}</td>
                <td><strong>{{ $f->homeTeam->name ?? '—' }}</strong> vs <strong>{{ $f->awayTeam->name ?? '—' }}</strong></td>
                <td class="text-center">{{ $f->matchups_count }}</td>
                <td class="text-end">
                    <a href="{{ route('leagues.jornadas.fixtures.show', [$league, $jornada, $f]) }}" class="btn btn-soft btn-sm">
                        <i class="fa-solid fa-user-group me-1"></i> Duelos
                    </a>
                    <form method="POST" action="{{ route('leagues.jornadas.fixtures.destroy', [$league, $jornada, $f]) }}" class="d-inline"
                          onsubmit="return confirm('¿Eliminar el enfrentamiento?');">
                        @csrf @method('DELETE')
                        <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    <form method="POST" action="{{ route('leagues.jornadas.fixtures.store', [$league, $jornada]) }}" class="row g-2 align-items-end mt-1">
        @csrf
        <div class="col-md-5">
            <label class="form-label">Local</label>
            <select name="home_team_id" class="form-select" required>
                <option value="">—</option>
                @foreach($teams as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-5">
            <label class="form-label">Visitante</label>
            <select name="away_team_id" class="form-select" required>
                <option value="">—</option>
                @foreach($teams as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2">
            <button class="btn btn-accent w-100"><i class="fa-solid fa-plus me-1"></i> Agregar</button>
        </div>
    </form>
</div></div>

{{-- Calendar --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
            <h2 class="h6 mb-1">Calendario</h2>
            <div class="page-sub">Asigna día, hora y cancha a cada duelo según la disponibilidad. Ventana: {{ substr($jornada->day_start,0,5) }}–{{ substr($jornada->day_end,0,5) }}, bloques de {{ $jornada->slot_minutes }} min, {{ $jornada->courts }} canchas.</div>
        </div>
        <form method="POST" action="{{ route('leagues.jornadas.schedule', [$league, $jornada]) }}">
            @csrf
            <button class="btn btn-accent btn-sm"><i class="fa-solid fa-wand-magic-sparkles me-1"></i> Generar calendario</button>
        </form>
    </div>

    @if(session('schedule_warnings'))
    <div class="mt-2" style="font-size:.85rem;color:var(--text-muted);">
        <strong>Sin cupo (ajusta disponibilidad, ventana o canchas):</strong>
        <ul class="mb-0">@foreach(session('schedule_warnings') as $w)<li>{{ $w }}</li>@endforeach</ul>
    </div>
    @endif

    @php $sched = $jornada->matchups()->whereNotNull('scheduled_day')
            ->with('homePair.player1','homePair.player2','awayPair.player1','awayPair.player2','fixture.homeTeam:id,name','fixture.awayTeam:id,name')
            ->orderBy('scheduled_day')->orderBy('start_time')->orderBy('court')->get()->groupBy(fn($m)=>$m->scheduled_day->toDateString()); @endphp
    @if($sched->isNotEmpty())
    @foreach($sched as $day => $rows)
    <div class="mt-3"><strong>{{ \Illuminate\Support\Carbon::parse($day)->isoFormat('ddd D MMM') }}</strong></div>
    <table class="table table-sm align-middle mb-2">
        <tbody>
            @foreach($rows as $m)
            <tr>
                <td style="width:70px;">{{ $m->startLabel() }}</td>
                <td style="width:90px;">Cancha {{ $m->court }}</td>
                <td>{{ $m->fixture->homeTeam->name ?? '' }} ({{ $m->homePair?->name() }}) vs {{ $m->fixture->awayTeam->name ?? '' }} ({{ $m->awayPair?->name() }})</td>
                <td>@if($m->category_label)<span class="badge bg-secondary-subtle text-secondary">{{ $m->category_label }}</span>@endif</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endforeach
    @endif
</div></div>

{{-- Settings --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h6 mb-2">Ajustes</h2>
    <form method="POST" action="{{ route('leagues.jornadas.update', [$league, $jornada]) }}">
        @method('PUT') @csrf
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Nombre</label>
                <input type="text" name="name" class="form-control" required value="{{ old('name', $jornada->name) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Del</label>
                <input type="date" name="starts_on" class="form-control" required value="{{ old('starts_on', $jornada->starts_on?->toDateString()) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Al</label>
                <input type="date" name="ends_on" class="form-control" required value="{{ old('ends_on', $jornada->ends_on?->toDateString()) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Límite</label>
                <input type="datetime-local" name="submission_deadline" class="form-control"
                       value="{{ old('submission_deadline', $jornada->submission_deadline?->format('Y-m-d\TH:i')) }}">
            </div>
        </div>
        <div class="row g-3 mt-0">
            <div class="col-md-3">
                <label class="form-label">Inicio del día</label>
                <input type="time" name="day_start" class="form-control" value="{{ old('day_start', substr($jornada->day_start,0,5)) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Fin del día</label>
                <input type="time" name="day_end" class="form-control" value="{{ old('day_end', substr($jornada->day_end,0,5)) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Minutos por partido</label>
                <input type="number" name="slot_minutes" class="form-control" min="15" max="240" value="{{ old('slot_minutes', $jornada->slot_minutes) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Canchas</label>
                <input type="number" name="courts" class="form-control" min="1" max="30" value="{{ old('courts', $jornada->courts) }}">
            </div>
        </div>
        <div class="mt-3"><button class="btn btn-accent"><i class="fa-solid fa-check me-1"></i> Guardar</button></div>
    </form>

    <hr style="border-color:var(--border);">
    <form method="POST" action="{{ route('leagues.jornadas.destroy', [$league, $jornada]) }}"
          onsubmit="return confirm('¿Eliminar la jornada? Se borran sus parejas y preferencias.');">
        @csrf @method('DELETE')
        <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-trash me-1"></i> Eliminar jornada</button>
    </form>
</div></div>
@endsection
