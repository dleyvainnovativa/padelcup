@extends('layouts.app')

@section('title', 'Equipos · ' . $league->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Ligas', 'url' => route('leagues.index')],
        ['label' => $league->name, 'url' => route('leagues.show', $league)],
        ['label' => 'Equipos'],
    ]" />

<div class="page-head">
    <div>
        <h1>Equipos</h1>
        <div class="page-sub">Cada equipo tiene una región, un líder (con enlace de acceso) y su roster.</div>
    </div>
    @if(\Route::has('leagues.import.form'))
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('leagues.import.form', $league) }}" class="btn btn-soft">
            <i class="fa-solid fa-file-import me-1"></i> Importar
        </a>
    </div>
    @endif
</div>

@include('dashboard.partials.flash')

<div class="tc-card mb-3"><div class="tc-card__body">
    @if($league->teams->isEmpty())
    <div style="color:var(--text-muted);" class="mb-3">Aún no hay equipos. Agrega el primero abajo.</div>
    @else
    <table class="table align-middle mb-3">
        <thead><tr>
            <th>Equipo</th><th>Región</th><th>Líder</th><th class="text-center">Roster</th><th class="text-end">Acciones</th>
        </tr></thead>
        <tbody>
            @foreach($league->teams as $t)
            <tr>
                <td><strong>{{ $t->name }}</strong></td>
                <td>{{ $t->region ?? '—' }}</td>
                <td>{{ $t->leader_name ?? '—' }}</td>
                <td class="text-center">{{ $t->players_count ?? $t->players->count() }}</td>
                <td class="text-end">
                    <a href="{{ route('leagues.teams.edit', [$league, $t]) }}" class="btn btn-soft btn-sm">
                        <i class="fa-solid fa-pen me-1"></i> Gestionar
                    </a>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    <form method="POST" action="{{ route('leagues.teams.store', $league) }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-3">
            <label class="form-label">Nombre del equipo</label>
            <input type="text" name="name" class="form-control" required placeholder="Veracruz">
        </div>
        <div class="col-md-2">
            <label class="form-label">Región</label>
            <input type="text" name="region" class="form-control" placeholder="Golfo">
        </div>
        <div class="col-md-3">
            <label class="form-label">Líder (nombre)</label>
            <input type="text" name="leader_name" class="form-control" placeholder="Opcional">
        </div>
        <div class="col-md-3">
            <label class="form-label">Líder (email/tel)</label>
            <input type="text" name="leader_email" class="form-control" placeholder="correo (opcional)">
        </div>
        <div class="col-md-1">
            <button class="btn btn-accent w-100"><i class="fa-solid fa-plus"></i></button>
        </div>
    </form>
</div></div>
@endsection
