@extends('layouts.app')

@section('title', 'Ajustes · ' . $league->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Ligas', 'url' => route('leagues.index')],
        ['label' => $league->name, 'url' => route('leagues.show', $league)],
        ['label' => 'Ajustes'],
    ]" />

<div class="page-head">
    <div>
        <h1>Ajustes de la liga</h1>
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
        <div class="mt-3">
            <button class="btn btn-accent"><i class="fa-solid fa-check me-1"></i> Guardar</button>
        </div>
    </form>

    <hr style="border-color:var(--border);">
    <form method="POST" action="{{ route('leagues.destroy', $league) }}"
          onsubmit="return confirm('¿Eliminar la liga? Esto borra equipos, jornadas y resultados.');">
        @csrf @method('DELETE')
        <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-trash me-1"></i> Eliminar liga</button>
    </form>
</div></div>
@endsection
