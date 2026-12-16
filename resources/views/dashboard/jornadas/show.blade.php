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
