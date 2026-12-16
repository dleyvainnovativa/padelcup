@extends('layouts.app')

@section('title', 'Previsualizar importación · ' . $league->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Ligas', 'url' => route('leagues.index')],
        ['label' => $league->name, 'url' => route('leagues.show', $league)],
        ['label' => 'Equipos', 'url' => route('leagues.teams.index', $league)],
        ['label' => 'Importar'],
    ]" />

<div class="page-head">
    <div>
        <h1>Previsualizar importación</h1>
        <div class="page-sub">{{ $league->name }}</div>
    </div>
    <a href="{{ route('leagues.import.form', $league) }}" class="btn btn-soft">
        <i class="fa-solid fa-arrow-left me-1"></i> Cambiar archivo
    </a>
</div>

@if(!empty($errors) && count($errors))
<div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:color-mix(in srgb, var(--warning,#f5a623) 12%, var(--surface));color:var(--text);border:1px solid color-mix(in srgb, var(--warning,#f5a623) 35%, transparent);">
    <strong>{{ count($errors) }} filas con problemas (se omitirán):</strong>
    @foreach(array_slice($errors, 0, 8) as $e)<div>{{ $e }}</div>@endforeach
    @if(count($errors) > 8)<div>… y {{ count($errors) - 8 }} más.</div>@endif
</div>
@endif

@php $t = $preview['totals']; @endphp
<div class="row g-3 mb-2">
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-user-plus" label="Jugadores a agregar" value="{{ $t['to_add'] }}" accent /></div>
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-user-group" label="Equipos" value="{{ $t['teams'] }}" /></div>
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-plus" label="Equipos nuevos" value="{{ $t['new_teams'] }}" /></div>
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-check" label="Ya en roster" value="{{ $t['already'] }}" /></div>
</div>

@if($t['dupes'] > 0)
<div class="page-sub mb-3">{{ $t['dupes'] }} fila(s) duplicada(s) dentro del archivo se omitirán.</div>
@endif

@php
    $badge = [
        'nuevo'     => ['success',  'Nuevo'],
        'existente' => ['info',     'Existe → se vincula'],
        'en_roster' => ['secondary','Ya en roster'],
        'duplicado' => ['warning',  'Duplicado (omitido)'],
    ];
@endphp

@foreach($preview['teams'] as $team)
<div class="tc-card mb-3"><div class="tc-card__body">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
        <div>
            <strong>{{ $team['name'] }}</strong>
            @if($team['region'])<span class="page-sub ms-1">· {{ $team['region'] }}</span>@endif
        </div>
        @if($team['exists'])
            <span class="badge bg-secondary-subtle text-secondary">Equipo existente</span>
        @else
            <span class="badge bg-success-subtle text-success">Equipo nuevo</span>
        @endif
    </div>

    <table class="table align-middle mb-0">
        <tbody>
            @foreach($team['players'] as $p)
            <tr>
                <td>{{ $p['name'] }}</td>
                <td class="text-end">
                    @php [$color, $label] = $badge[$p['status']] ?? ['secondary', $p['status']]; @endphp
                    <span class="badge bg-{{ $color }}-subtle text-{{ $color }}">{{ $label }}</span>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div></div>
@endforeach

<form method="POST" action="{{ route('leagues.import.commit', $league) }}">
    @csrf
    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-accent">
            <i class="fa-solid fa-check me-1"></i> Confirmar importación
        </button>
        <a href="{{ route('leagues.import.form', $league) }}" class="btn btn-soft">Cancelar</a>
    </div>
</form>
@endsection
