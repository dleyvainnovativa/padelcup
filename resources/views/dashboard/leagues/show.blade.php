@extends('layouts.app')

@section('title', $league->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Ligas', 'url' => route('leagues.index')],
        ['label' => $league->name],
    ]" />

<div class="page-head">
    <div>
        <h1>{{ $league->name }}</h1>
        @if(\Route::has('league.public.show'))
        <div class="page-sub">
            <a href="{{ route('league.public.show', $league->slug) }}" target="_blank" rel="noopener">
                liga.voleo.mx/{{ $league->slug }} <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i>
            </a>
        </div>
        @else
        <div class="page-sub">/{{ $league->slug }}{{ $league->region ? ' · ' . $league->region : '' }}</div>
        @endif
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('leagues.standings', $league) }}" class="btn btn-soft">
            <i class="fa-solid fa-ranking-star me-1"></i> Posiciones
        </a>
        <a href="{{ route('leagues.stats', $league) }}" class="btn btn-soft">
            <i class="fa-solid fa-file-pdf me-1"></i> Estadísticas
        </a>
    </div>
</div>

@include('dashboard.partials.flash')

@php
    $teams = $league->teams_count ?? 0;
    $jornadas = $league->jornadas_count ?? 0;
    $openJornadas = $league->open_jornadas_count ?? 0;
    $scheduledJornadas = $league->scheduled_jornadas_count ?? 0;

    // Guided setup: the first incomplete step is highlighted as the next action.
    $hasTeams = $teams > 0;
    $hasJornadas = $jornadas > 0;
    $allSet = $hasTeams && $hasJornadas;
@endphp

{{-- Guided setup — only while something is still pending --}}
@unless($allSet)
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h5 mb-1">Primeros pasos</h2>
    <div class="page-sub mb-3">Configura la liga en dos pasos. Después abres cada jornada para que los líderes carguen sus parejas.</div>

    <div class="row g-3">
        {{-- Step 1: teams --}}
        <div class="col-md-6">
            <div class="tc-card h-100" style="border:1px solid var(--border);">
                <div class="tc-card__body d-flex flex-column">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        @if($hasTeams)
                        <span class="badge bg-success-subtle text-success"><i class="fa-solid fa-check"></i></span>
                        @else
                        <span class="badge" style="background:color-mix(in srgb, var(--accent) 15%, transparent); color:var(--accent);">1</span>
                        @endif
                        <strong>Agrega equipos</strong>
                    </div>
                    <div class="page-sub mb-3">
                        @if($hasTeams)
                            {{ $teams }} {{ $teams === 1 ? 'equipo' : 'equipos' }} con región, líder y roster.
                        @else
                            Cada equipo tiene una región, un líder (con enlace de acceso) y su roster.
                        @endif
                    </div>
                    <div class="mt-auto d-flex gap-2 flex-wrap">
                        <a href="{{ route('leagues.teams.index', $league) }}"
                           class="btn btn-sm {{ $hasTeams ? 'btn-soft' : 'btn-accent' }}">
                            <i class="fa-solid fa-user-group me-1"></i> {{ $hasTeams ? 'Ver equipos' : 'Agregar equipos' }}
                        </a>
                        @if(\Route::has('leagues.import.form'))
                        <a href="{{ route('leagues.import.form', $league) }}" class="btn btn-sm btn-soft">
                            <i class="fa-solid fa-file-import me-1"></i> Importar
                        </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- Step 2: jornadas --}}
        <div class="col-md-6">
            <div class="tc-card h-100" style="border:1px solid var(--border);">
                <div class="tc-card__body d-flex flex-column">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        @if($hasJornadas)
                        <span class="badge bg-success-subtle text-success"><i class="fa-solid fa-check"></i></span>
                        @else
                        <span class="badge" style="background:color-mix(in srgb, var(--accent) 15%, transparent); color:var(--accent);">2</span>
                        @endif
                        <strong>Crea tu primera jornada</strong>
                    </div>
                    <div class="page-sub mb-3">
                        @if($hasJornadas)
                            {{ $jornadas }} {{ $jornadas === 1 ? 'jornada' : 'jornadas' }} en la liga.
                        @else
                            Una jornada es un rango de fechas; los líderes registran disponibilidad y arman parejas.
                        @endif
                    </div>
                    <div class="mt-auto">
                        <a href="{{ route('leagues.jornadas.index', $league) }}"
                           class="btn btn-sm {{ $hasJornadas ? 'btn-soft' : ($hasTeams ? 'btn-accent' : 'btn-soft') }}">
                            <i class="fa-solid fa-calendar-days me-1"></i> {{ $hasJornadas ? 'Ver jornadas' : 'Crear jornada' }}
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div></div>
@endunless

{{-- Quick stats --}}
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="tc-card h-100"><div class="tc-card__body">
            <div class="page-sub">Equipos</div>
            <div class="h3 mb-0">{{ $teams }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tc-card h-100"><div class="tc-card__body">
            <div class="page-sub">Jornadas</div>
            <div class="h3 mb-0">{{ $jornadas }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tc-card h-100"><div class="tc-card__body">
            <div class="page-sub">Abiertas</div>
            <div class="h3 mb-0">{{ $openJornadas }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tc-card h-100"><div class="tc-card__body">
            <div class="page-sub">Calendarizadas</div>
            <div class="h3 mb-0">{{ $scheduledJornadas }}</div>
        </div></div>
    </div>
</div>

{{-- Section shortcuts --}}
<div class="row g-3">
    <div class="col-md-4">
        <a href="{{ route('leagues.teams.index', $league) }}" class="tc-card h-100 text-decoration-none d-block">
            <div class="tc-card__body">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="fa-solid fa-user-group" style="color:var(--accent);"></i>
                    <strong>Equipos</strong>
                </div>
                <div class="page-sub">Regiones, líderes y rosters.</div>
            </div>
        </a>
    </div>
    <div class="col-md-4">
        <a href="{{ route('leagues.jornadas.index', $league) }}" class="tc-card h-100 text-decoration-none d-block">
            <div class="tc-card__body">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="fa-solid fa-calendar-days" style="color:var(--accent);"></i>
                    <strong>Jornadas</strong>
                </div>
                <div class="page-sub">Rondas, fixtures y calendario.</div>
            </div>
        </a>
    </div>
    <div class="col-md-4">
        <a href="{{ route('leagues.standings', $league) }}" class="tc-card h-100 text-decoration-none d-block">
            <div class="tc-card__body">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="fa-solid fa-ranking-star" style="color:var(--accent);"></i>
                    <strong>Posiciones</strong>
                </div>
                <div class="page-sub">Tabla general en vivo.</div>
            </div>
        </a>
    </div>
</div>
@endsection
