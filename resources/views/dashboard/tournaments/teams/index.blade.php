@extends('layouts.app')

@section('title', 'Equipos · ' . $tournament->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Torneos', 'url' => route('tournaments.index')],
        ['label' => $tournament->name, 'url' => route('tournaments.show', $tournament)],
        ['label' => 'Equipos'],
    ]" />

<div class="page-head">
    <div>
        <h1>Equipos</h1>
        <div class="page-sub">Las escuadras de este torneo por equipos. Cada equipo tiene un líder que arma sus parejas por categoría.</div>
    </div>
    @if(\Route::has('tournament.teams.import.form'))
    <a href="{{ route('tournament.teams.import.form', $tournament) }}" class="btn btn-soft">
        <i class="fa-solid fa-file-import me-1"></i> Importar
    </a>
    @endif
</div>

@include('dashboard.partials.flash')

@if($tournament->teams->isEmpty())
<div class="tc-card mb-3"><div class="tc-card__body text-center" style="padding:2.5rem 1rem;">
    <div style="font-size:2rem;color:var(--accent);" class="mb-2"><i class="fa-solid fa-people-group"></i></div>
    <h2 class="h5 mb-1">Aún no hay equipos</h2>
    <div class="page-sub" style="max-width:460px;margin:0 auto;">Agrega las escuadras del torneo abajo. Luego configura las categorías con el formato “Round-robin por equipos”.</div>
</div></div>
@else
<div class="tc-card mb-3"><div class="tc-card__body">
    <table class="table align-middle mb-0">
        <thead><tr><th>Equipo</th><th>Región</th><th>Líder</th><th class="text-center">Parejas</th><th class="text-end">Acciones</th></tr></thead>
        <tbody>
            @foreach($tournament->teams as $t)
            @php $leaderUrl = $t->leaderUrl(); @endphp
            <tr>
                <td><strong>{{ $t->name }}</strong>@unless($t->is_active) <span class="badge bg-secondary-subtle text-secondary">inactivo</span>@endunless</td>
                <td>{{ $t->region ?? '—' }}</td>
                <td>{{ $t->leader_name ?? '—' }}</td>
                <td class="text-center"><span class="badge bg-secondary-subtle text-secondary">{{ $t->pairs_count ?? 0 }}</span></td>
                <td class="text-end">
                    <div class="d-inline-flex gap-2">
                        @if($leaderUrl)
                        <span x-data="{ copied:false }">
                            <button type="button" class="btn btn-soft btn-sm" title="Copiar enlace del líder"
                                @click="navigator.clipboard.writeText('{{ $leaderUrl }}'); copied=true; setTimeout(()=>copied=false,1500)">
                                <span x-show="!copied"><i class="fa-regular fa-copy me-1"></i> Enlace</span>
                                <span x-show="copied" x-cloak><i class="fa-solid fa-check me-1"></i> Copiado</span>
                            </button>
                        </span>
                        @endif
                        <a href="{{ route('tournament.teams.edit', [$tournament, $t]) }}" class="btn btn-soft btn-sm"><i class="fa-solid fa-pen me-1"></i> Gestionar</a>
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div></div>
@endif

<div class="tc-card"><div class="tc-card__body">
    <h2 class="h6 mb-3">Agregar equipo</h2>
    <form method="POST" action="{{ route('tournament.teams.store', $tournament) }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-3">
            <label class="form-label">Nombre del equipo</label>
            <input type="text" name="name" class="form-control" required placeholder="Veracruz">
        </div>
        <div class="col-md-2">
            <label class="form-label">Región</label>
            <input type="text" name="region" class="form-control" placeholder="Golfo">
        </div>
        <div class="col-md-3">
            <label class="form-label">Líder (nombre)</label>
            <input type="text" name="leader_name" class="form-control" placeholder="Opcional">
        </div>
        <div class="col-md-3">
            <label class="form-label">Líder (email)</label>
            <input type="email" name="leader_email" class="form-control" placeholder="Opcional">
        </div>
        <div class="col-md-1">
            <button class="btn btn-accent w-100"><i class="fa-solid fa-plus"></i></button>
        </div>
    </form>
</div></div>
@endsection
