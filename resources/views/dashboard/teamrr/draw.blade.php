@extends('layouts.app')

@section('title', 'Rol por equipos · ' . $category->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Torneos', 'url' => route('tournaments.index')],
        ['label' => $tournament->name, 'url' => route('tournaments.show', $tournament)],
        ['label' => $category->name, 'url' => route('categories.show', [$tournament, $category])],
        ['label' => 'Rol por equipos'],
    ]" />

<div class="page-head"><div>
    <h1>Rol por equipos</h1>
    <div class="page-sub">{{ $category->name }} · {{ $tournament->name }}</div>
</div></div>

@include('dashboard.partials.flash')
@error('draw')
<div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:var(--danger-soft,#fde8e8);color:var(--danger-text,#b42318);">{{ $message }}</div>
@enderror

{{-- Readiness --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
        <div>
            <h2 class="h5 mb-1">Configuración</h2>
            <div class="page-sub">
                Jugadores por equipo (J): <strong>{{ $readiness['J'] ?? '—' }}</strong> ·
                Equipos (T): <strong>{{ $readiness['T'] }}</strong>
                @if($readiness['ready']) · Total de partidos: <strong>{{ $readiness['total'] }}</strong>@endif
            </div>
            @if(!empty($readiness['tiers']))
            <div class="d-flex flex-wrap gap-1 mt-2">
                @foreach($readiness['tiers'] as $tier)
                <span class="badge bg-secondary-subtle text-secondary">{{ $tier['points'] }} pts × {{ $tier['count'] }}/jugador</span>
                @endforeach
            </div>
            @endif
        </div>
        <a href="{{ route('categories.edit', [$tournament, $category]) }}" class="btn btn-soft btn-sm"><i class="fa-solid fa-pen me-1"></i> Editar J / esquema</a>
    </div>

    <table class="table align-middle mb-0" style="max-width:420px;">
        <thead><tr><th>Equipo</th><th class="text-center">Jugadores</th></tr></thead>
        <tbody>
            @foreach($readiness['teams'] as $t)
            <tr>
                <td>{{ $t['name'] }}</td>
                <td class="text-center">
                    @if($readiness['J'] !== null && $t['players'] === 0)
                        <span class="badge bg-secondary-subtle text-secondary">0</span>
                    @elseif($t['ok'])
                        <span class="badge bg-success-subtle text-success">{{ $t['players'] }} ✓</span>
                    @else
                        <span class="badge bg-warning-subtle text-warning">{{ $t['players'] }} / {{ $readiness['J'] }}</span>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div></div>

{{-- Generate / status --}}
<div class="tc-card mb-3"><div class="tc-card__body d-flex align-items-center justify-content-between flex-wrap gap-2">
    @if($readiness['has_results'])
        <div style="font-size:13px;">Ya hay resultados capturados. Borra los resultados para poder regenerar el rol.</div>
    @elseif($readiness['ready'])
        <div style="font-size:13px;">
            {{ $readiness['existing_matches'] > 0
                ? 'Ya hay un rol generado ('.$readiness['existing_matches'].' partidos). Puedes regenerarlo.'
                : 'Todo listo para generar el rol.' }}
        </div>
        <form method="POST" action="{{ route('draw.teamrr.generate', [$tournament, $category]) }}"
              @if($readiness['existing_matches'] > 0) onsubmit="return confirm('¿Regenerar el rol? Se reemplazan los partidos y las parejas actuales (sin resultados).');" @endif>
            @csrf
            <button class="btn btn-accent">
                <i class="fa-solid fa-wand-magic-sparkles me-1"></i>
                {{ $readiness['existing_matches'] > 0 ? 'Regenerar rol' : 'Generar rol' }}
            </button>
        </form>
    @else
        <div style="font-size:13px;color:var(--text-muted);">{{ $readiness['reason'] }}</div>
    @endif
</div></div>

{{-- Fixtures --}}
@if($matches->isNotEmpty())
<div class="tc-card"><div class="tc-card__body">
    <h2 class="h6 mb-3">Partidos ({{ $matches->count() }})</h2>
    <table class="table align-middle mb-0">
        <thead><tr><th>#</th><th class="text-center">Pts</th><th>Pareja A</th><th></th><th>Pareja B</th><th>Estado</th></tr></thead>
        <tbody>
            @foreach($matches as $i => $m)
            <tr>
                <td style="color:var(--text-faint);">{{ $i + 1 }}</td>
                <td class="text-center"><span class="badge bg-accent-subtle text-accent">{{ $m->pointTier?->points ?? '—' }}</span></td>
                <td>{{ $m->pairA?->name() }} <span class="page-sub">· {{ $m->pairA?->team?->name }}</span></td>
                <td class="text-center" style="color:var(--text-faint);">vs</td>
                <td>{{ $m->pairB?->name() }} <span class="page-sub">· {{ $m->pairB?->team?->name }}</span></td>
                <td><span class="badge bg-secondary-subtle text-secondary">{{ $m->controlStatusLabel() }}</span></td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <div class="page-sub mt-2">Programa estos partidos en el calendario y captura resultados en la mesa de control como cualquier otro partido. El valor en puntos de cada partido se define por su entrada de puntos (y, opcionalmente, por horario — Fase 5).</div>
</div></div>
@endif
@endsection
