@extends('layouts.public')

@section('title', 'Posiciones por equipos · ' . $tournament->name)

@section('content')
<div class="pp">
    <div class="pp-head"><div class="pp-head__inner">
        <a href="{{ route('public.tournament', $tournament) }}" class="pp-circuit__eyebrow" style="text-decoration:none;display:inline-block;">
            <i class="fa-solid fa-chevron-left" style="font-size:.8em;"></i> {{ $tournament->name }}
        </a>
        <h1>Posiciones por equipos</h1>
        <p>Puntos por partido ganado según la ventana horaria.</p>
    </div></div>

    <div class="pp-body" x-data="{ tab: 'general' }">
        @include('public._ads')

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
</div>
@endsection
