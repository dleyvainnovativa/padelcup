@extends('layouts.app')

@section('title', 'Editar liga')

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
        @endif
    </div>
</div>

@include('dashboard.partials.flash')

<div class="tc-card mb-3"><div class="tc-card__body">
    <form method="POST" action="{{ route('leagues.update', $league) }}" enctype="multipart/form-data">
        @method('PUT')
        @include('dashboard.leagues._form')
        <div class="mt-3 d-flex gap-2">
            <button class="btn btn-accent"><i class="fa-solid fa-check me-1"></i> Guardar</button>
            <form method="POST" action="{{ route('leagues.destroy', $league) }}"
                  onsubmit="return confirm('¿Eliminar la liga?');" class="d-inline">
                @csrf @method('DELETE')
                <button class="btn btn-soft text-danger"><i class="fa-solid fa-trash me-1"></i> Eliminar</button>
            </form>
        </div>
    </form>
</div></div>

{{-- Next phases land here --}}
<div class="tc-card"><div class="tc-card__body" style="color:var(--text-muted);">
    <strong>Próximamente:</strong> equipos y líderes (Fase 1), jornadas y preferencias
    (Fase 2), enfrentamientos y calendario (Fase 3), resultados y tabla de posiciones (Fase 4).
</div></div>
@endsection
