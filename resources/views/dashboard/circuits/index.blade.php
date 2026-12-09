@extends('layouts.app')

@section('title', 'Circuitos')

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Circuitos'],
    ]" />

<div class="page-head">
    <div>
        <h1>Circuitos</h1>
        <div class="page-sub">Agrupa varios rankings como las temporadas de una misma serie.</div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('circuits.create') }}" class="btn btn-accent">
            <i class="fa-solid fa-plus me-1"></i> Nuevo circuito
        </a>
    </div>
</div>

@include('dashboard.partials.flash')

@if($circuits->isEmpty())
<div class="tc-card"><div class="tc-card__body" style="color:var(--text-muted);">
    Aún no hay circuitos. Crea uno y vincula sus temporadas (rankings globales).
</div></div>
@else
<div class="tc-card">
    <div class="tc-card__body" style="padding:0;">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Circuito</th>
                    <th>Asociación</th>
                    <th class="text-center">Temporadas</th>
                    <th class="text-center">Estado</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @foreach($circuits as $c)
                <tr>
                    <td>
                        <strong>{{ $c->name }}</strong>
                        <div class="page-sub">/circuitos/{{ $c->slug }}</div>
                    </td>
                    <td>{{ $c->owner_label ?? '—' }}</td>
                    <td class="text-center">{{ $c->seasons_count }}</td>
                    <td class="text-center">
                        @if($c->is_active)
                            <span class="badge bg-success-subtle text-success">Activo</span>
                        @else
                            <span class="badge bg-secondary-subtle text-secondary">Inactivo</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('public.circuits.circuit', $c->slug) }}" target="_blank" rel="noopener"
                           class="btn btn-soft btn-sm" title="Ver página pública">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i>
                        </a>
                        <a href="{{ route('circuits.edit', $c) }}" class="btn btn-soft btn-sm">
                            <i class="fa-solid fa-pen me-1"></i> Editar
                        </a>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
