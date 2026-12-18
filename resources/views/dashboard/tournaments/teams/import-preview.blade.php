@extends('layouts.app')

@section('title', 'Previsualizar importación · ' . $tournament->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Torneos', 'url' => route('tournaments.index')],
        ['label' => $tournament->name, 'url' => route('tournaments.show', $tournament)],
        ['label' => 'Equipos', 'url' => route('tournament.teams.index', $tournament)],
        ['label' => 'Importar'],
    ]" />

<div class="page-head">
    <div><h1>Previsualizar importación</h1><div class="page-sub">{{ $tournament->name }}</div></div>
    <a href="{{ route('tournament.teams.import.form', $tournament) }}" class="btn btn-soft"><i class="fa-solid fa-arrow-left me-1"></i> Cambiar archivo</a>
</div>

@if(!empty($errors) && (is_array($errors) ? count($errors) : 0))
<div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:color-mix(in srgb, var(--warning,#f5a623) 12%, var(--surface));border:1px solid color-mix(in srgb, var(--warning,#f5a623) 35%, transparent);">
    <strong>{{ count($errors) }} filas con problemas (se omitirán):</strong>
    @foreach(array_slice($errors, 0, 8) as $e)<div>{{ $e }}</div>@endforeach
</div>
@endif

@if(!empty($preview['new_categories']))
<div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:color-mix(in srgb, var(--accent) 10%, var(--surface));border:1px solid color-mix(in srgb, var(--accent) 30%, transparent);">
    <strong>Categorías nuevas (se crearán como “Round-robin por equipos”):</strong> {{ implode(', ', $preview['new_categories']) }}.
    Después define P (parejas por equipo) y M (partidos por pareja) en cada una antes de generar el rol.
</div>
@endif

@php $t = $preview['totals']; @endphp
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-user-plus" label="A roster" value="{{ $t['to_add'] }}" accent /></div>
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-people-group" label="Equipos" value="{{ $t['teams'] }}" /></div>
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-plus" label="Equipos nuevos" value="{{ $t['new_teams'] }}" /></div>
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-user-shield" label="Líderes" value="{{ $t['leaders'] }}" /></div>
</div>

@foreach($preview['teams'] as $team)
<div class="tc-card mb-3"><div class="tc-card__body">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
        <div>
            <strong>{{ $team['name'] }}</strong>
            @if($team['leader'])<span class="page-sub ms-1">· líder: {{ $team['leader'] }}</span>@endif
        </div>
        <span class="badge bg-{{ $team['exists'] ? 'secondary' : 'success' }}-subtle text-{{ $team['exists'] ? 'secondary' : 'success' }}">
            {{ $team['exists'] ? 'Equipo existente' : 'Equipo nuevo' }}
        </span>
    </div>
    @foreach($team['categories'] as $catName => $players)
    <div style="margin-top:.4rem;">
        <div style="font-size:12px;font-weight:600;color:var(--text-muted);">{{ $catName }}</div>
        <div class="d-flex flex-wrap gap-1 mt-1">
            @foreach($players as $p)
            @php $color = ['nuevo'=>'success','existente'=>'info','en_roster'=>'secondary'][$p['status']] ?? 'secondary'; @endphp
            <span class="badge bg-{{ $color }}-subtle text-{{ $color }}">{{ $p['name'] }}@if($p['leader']) ⭐@endif</span>
            @endforeach
        </div>
    </div>
    @endforeach
</div></div>
@endforeach

<form method="POST" action="{{ route('tournament.teams.import.commit', $tournament) }}">
    @csrf
    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-accent"><i class="fa-solid fa-check me-1"></i> Confirmar importación</button>
        <a href="{{ route('tournament.teams.import.form', $tournament) }}" class="btn btn-soft">Cancelar</a>
    </div>
</form>
@endsection
