@extends('layouts.app')

@section('title', 'Posiciones por equipos · ' . $tournament->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Torneos', 'url' => route('tournaments.index')],
        ['label' => $tournament->name, 'url' => route('tournaments.show', $tournament)],
        ['label' => 'Posiciones'],
    ]" />

<div class="page-head">
    <div>
        <h1>Posiciones por equipos</h1>
        <div class="page-sub">Puntos por partido ganado, según la ventana horaria. Agregado y por categoría.</div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('tournament.leaderboard.pdf', $tournament) }}" class="btn btn-soft"><i class="fa-solid fa-file-pdf me-1"></i> PDF</a>
        <a href="{{ route('public.teamrr.leaderboard', $tournament) }}" target="_blank" rel="noopener" class="btn btn-soft"><i class="fa-solid fa-up-right-from-square me-1"></i> Ver público</a>
    </div>
</div>

@include('dashboard.partials.flash')

<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h5 mb-3">General</h2>
    @if(empty($overall))
    <div style="color:var(--text-muted);">Aún no hay resultados confirmados.</div>
    @else
    <table class="table align-middle mb-0">
        <thead><tr><th>#</th><th>Equipo</th><th class="text-center">PJ</th><th class="text-center">PG</th><th class="text-end">Puntos</th></tr></thead>
        <tbody>
            @foreach($overall as $i => $row)
            <tr>
                <td style="color:var(--text-faint);">{{ $i + 1 }}</td>
                <td><strong>{{ $row['team']->name }}</strong>@if($row['team']->region) <span class="page-sub">· {{ $row['team']->region }}</span>@endif</td>
                <td class="text-center">{{ $row['played'] }}</td>
                <td class="text-center">{{ $row['wins'] }}</td>
                <td class="text-end"><strong>{{ $row['points'] }}</strong></td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif
</div></div>

@foreach($categories as $entry)
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h6 mb-3">{{ $entry['category']->name }}</h2>
    @if(empty($entry['rows']))
    <div style="color:var(--text-muted);font-size:14px;">Sin resultados confirmados.</div>
    @else
    <table class="table align-middle mb-0">
        <thead><tr><th>#</th><th>Equipo</th><th class="text-center">PJ</th><th class="text-center">PG</th><th class="text-end">Puntos</th></tr></thead>
        <tbody>
            @foreach($entry['rows'] as $i => $row)
            <tr>
                <td style="color:var(--text-faint);">{{ $i + 1 }}</td>
                <td>{{ $row['team']->name }}</td>
                <td class="text-center">{{ $row['played'] }}</td>
                <td class="text-center">{{ $row['wins'] }}</td>
                <td class="text-end"><strong>{{ $row['points'] }}</strong></td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif
</div></div>
@endforeach
@endsection
