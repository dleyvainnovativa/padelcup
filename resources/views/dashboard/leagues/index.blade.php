@extends('layouts.app')

@section('title', 'Ligas')

@section('content')
<x-breadcrumb :items="[['label' => 'Ligas']]" />

<div class="page-head">
    <div>
        <h1>Ligas</h1>
        <div class="page-sub">Ligas por equipos y regiones, con jornadas y calendario propio.</div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('leagues.create') }}" class="btn btn-accent">
            <i class="fa-solid fa-plus me-1"></i> Nueva liga
        </a>
    </div>
</div>

@include('dashboard.partials.flash')

@if($leagues->isEmpty())
<div class="tc-card"><div class="tc-card__body" style="color:var(--text-muted);">
    Aún no hay ligas. Crea una para empezar a configurar equipos y jornadas.
</div></div>
@else
<div class="tc-card"><div class="tc-card__body" style="padding:0;">
    <table class="table mb-0 align-middle">
        <thead><tr>
            <th>Liga</th><th>Región</th><th class="text-center">Estado</th><th class="text-end">Acciones</th>
        </tr></thead>
        <tbody>
            @foreach($leagues as $l)
            <tr>
                <td>
                    <strong>{{ $l->name }}</strong>
                    <div class="page-sub">/{{ $l->slug }}</div>
                </td>
                <td>{{ $l->region ?? '—' }}</td>
                <td class="text-center">
                    @if($l->is_active)
                        <span class="badge bg-success-subtle text-success">Activa</span>
                    @else
                        <span class="badge bg-secondary-subtle text-secondary">Inactiva</span>
                    @endif
                </td>
                <td class="text-end">
                    @if(\Route::has('league.public.show'))
                    <a href="{{ route('league.public.show', $l->slug) }}" target="_blank" rel="noopener"
                       class="btn btn-soft btn-sm" title="Ver página pública">
                        <i class="fa-solid fa-arrow-up-right-from-square"></i>
                    </a>
                    @endif
                    <a href="{{ route('leagues.show', $l) }}" class="btn btn-accent btn-sm">
                        Abrir <i class="fa-solid fa-arrow-right ms-1"></i>
                    </a>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div></div>
@endif
@endsection
