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
        <div class="page-sub">Puntos por partido ganado, según la ventana horaria. Desempate: puntos → dif. sets → dif. juegos → ganados.</div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('tournament.leaderboard.pdf', $tournament) }}" class="btn btn-soft"><i class="fa-solid fa-file-pdf me-1"></i> PDF</a>
        <a href="{{ route('public.teamrr.leaderboard', $tournament) }}" target="_blank" rel="noopener" class="btn btn-soft"><i class="fa-solid fa-up-right-from-square me-1"></i> Ver público</a>
    </div>
</div>

@include('dashboard.partials.flash')

<div x-data="{ tab: 'general' }">
    <div class="d-flex gap-2 mb-3 flex-wrap" role="tablist">
        <button type="button" class="btn btn-sm" :class="tab==='general' ? 'btn-accent' : 'btn-soft'" @click="tab='general'">General</button>
        @foreach($categories as $entry)
        <button type="button" class="btn btn-sm" :class="tab==='c{{ $entry['category']->id }}' ? 'btn-accent' : 'btn-soft'" @click="tab='c{{ $entry['category']->id }}'">{{ $entry['category']->name }}</button>
        @endforeach
    </div>

    <div x-show="tab==='general'">
        <div class="tc-card"><div class="tc-card__body">
            @include('dashboard.teamrr._standings', ['rows' => $overall])
        </div></div>
    </div>

    @foreach($categories as $entry)
    <div x-show="tab==='c{{ $entry['category']->id }}'" x-cloak>
        <div class="tc-card"><div class="tc-card__body">
            @include('dashboard.teamrr._standings', ['rows' => $entry['rows'], 'showRegion' => false])
        </div></div>
    </div>
    @endforeach
</div>
@endsection
