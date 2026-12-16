@extends('layouts.app')

@section('title', 'Enfrentamiento · ' . $jornada->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Ligas', 'url' => route('leagues.index')],
        ['label' => $league->name, 'url' => route('leagues.edit', $league)],
        ['label' => $jornada->name, 'url' => route('leagues.jornadas.show', [$league, $jornada])],
        ['label' => $fixture->label()],
    ]" />

<div class="page-head"><div>
    <h1>{{ $fixture->homeTeam->name ?? '—' }} vs {{ $fixture->awayTeam->name ?? '—' }}</h1>
    <div class="page-sub">{{ $jornada->name }}@if($fixture->round) · Ronda {{ $fixture->round }}@endif</div>
</div></div>

@include('dashboard.partials.flash')
@if($errors->any())
<div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:var(--danger-soft);color:var(--text);">
    @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
</div>
@endif

@php
    $homePairs = $pairsByTeam[$fixture->home_team_id] ?? collect();
    $awayPairs = $pairsByTeam[$fixture->away_team_id] ?? collect();
@endphp

{{-- Existing matchups --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h6 mb-2">Duelos de parejas</h2>
    @if($fixture->matchups->isEmpty())
    <div style="color:var(--text-muted);" class="mb-3">Aún no hay duelos. Empareja las parejas de cada equipo (normalmente misma categoría).</div>
    @else
    <table class="table align-middle mb-3">
        <thead><tr><th>{{ $fixture->homeTeam->name ?? 'Local' }}</th><th>{{ $fixture->awayTeam->name ?? 'Visitante' }}</th><th>Categoría</th><th class="text-end"></th></tr></thead>
        <tbody>
            @foreach($fixture->matchups as $m)
            <tr>
                <td>{{ $m->homePair?->name() }}</td>
                <td>{{ $m->awayPair?->name() }}</td>
                <td>@if($m->category_label)<span class="badge bg-secondary-subtle text-secondary">{{ $m->category_label }}</span>@endif</td>
                <td class="text-end">
                    <form method="POST" action="{{ route('leagues.jornadas.fixtures.matchups.remove', [$league, $jornada, $fixture, $m]) }}" class="d-inline"
                          onsubmit="return confirm('¿Eliminar el duelo?');">
                        @csrf @method('DELETE')
                        <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    @if($homePairs->isEmpty() || $awayPairs->isEmpty())
    <div style="color:var(--text-muted);">
        Falta que algún líder arme parejas:
        <strong>{{ $fixture->homeTeam->name }}</strong> tiene {{ $homePairs->count() }},
        <strong>{{ $fixture->awayTeam->name }}</strong> tiene {{ $awayPairs->count() }}.
    </div>
    @else
    <form method="POST" action="{{ route('leagues.jornadas.fixtures.matchups.add', [$league, $jornada, $fixture]) }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-4">
            <label class="form-label">{{ $fixture->homeTeam->name }}</label>
            <select name="home_pair_id" class="form-select" required>
                <option value="">—</option>
                @foreach($homePairs as $p)<option value="{{ $p->id }}">{{ $p->name() }}@if($p->category_label) · {{ $p->category_label }}@endif</option>@endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">{{ $fixture->awayTeam->name }}</label>
            <select name="away_pair_id" class="form-select" required>
                <option value="">—</option>
                @foreach($awayPairs as $p)<option value="{{ $p->id }}">{{ $p->name() }}@if($p->category_label) · {{ $p->category_label }}@endif</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Categoría (opcional)</label>
            <input type="text" name="category_label" class="form-control" placeholder="toma la del local si lo dejas vacío">
        </div>
        <div class="col-md-1">
            <button class="btn btn-accent w-100"><i class="fa-solid fa-plus"></i></button>
        </div>
    </form>
    @endif
</div></div>

{{-- Results --}}
@if($fixture->matchups->isNotEmpty())
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h6 mb-1">Resultados</h2>
    <div class="page-sub mb-3">Sets deciden al ganador; los games son el desempate de la tabla. Deja todo vacío para borrar un resultado.</div>
    <form method="POST" action="{{ route('leagues.jornadas.fixtures.results', [$league, $jornada, $fixture]) }}">
        @csrf
        <table class="table align-middle">
            <thead><tr>
                <th>Duelo</th>
                <th class="text-center" style="width:90px;">Sets L</th>
                <th class="text-center" style="width:90px;">Sets V</th>
                <th class="text-center" style="width:90px;">Games L</th>
                <th class="text-center" style="width:90px;">Games V</th>
                <th>Ganador</th>
            </tr></thead>
            <tbody>
                @foreach($fixture->matchups as $m)
                <tr>
                    <td>
                        <div style="font-size:.9rem;">{{ $m->homePair?->name() }}</div>
                        <div style="font-size:.9rem;color:var(--text-muted);">vs {{ $m->awayPair?->name() }}</div>
                        @if($m->category_label)<span class="badge bg-secondary-subtle text-secondary">{{ $m->category_label }}</span>@endif
                    </td>
                    <td><input type="number" min="0" max="9" class="form-control form-control-sm text-center" name="results[{{ $m->id }}][home_sets]" value="{{ $m->home_sets }}"></td>
                    <td><input type="number" min="0" max="9" class="form-control form-control-sm text-center" name="results[{{ $m->id }}][away_sets]" value="{{ $m->away_sets }}"></td>
                    <td><input type="number" min="0" max="99" class="form-control form-control-sm text-center" name="results[{{ $m->id }}][home_games]" value="{{ $m->home_games }}"></td>
                    <td><input type="number" min="0" max="99" class="form-control form-control-sm text-center" name="results[{{ $m->id }}][away_games]" value="{{ $m->away_games }}"></td>
                    <td>
                        @php $w = $m->winnerSide(); @endphp
                        @if($w === 'home')<span class="badge bg-success-subtle text-success">{{ $fixture->homeTeam->name }}</span>
                        @elseif($w === 'away')<span class="badge bg-success-subtle text-success">{{ $fixture->awayTeam->name }}</span>
                        @elseif($w === 'draw')<span class="badge bg-secondary-subtle text-secondary">Empate</span>
                        @else <span style="color:var(--text-faint);">—</span>@endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <button class="btn btn-accent"><i class="fa-solid fa-floppy-disk me-1"></i> Guardar resultados</button>
    </form>
</div></div>
@endif

<a href="{{ route('leagues.jornadas.show', [$league, $jornada]) }}" class="btn btn-soft">
    <i class="fa-solid fa-arrow-left me-1"></i> Volver a la jornada
</a>
@endsection
