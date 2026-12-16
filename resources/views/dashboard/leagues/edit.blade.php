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
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('leagues.standings', $league) }}" class="btn btn-soft">
            <i class="fa-solid fa-ranking-star me-1"></i> Posiciones
        </a>
        <a href="{{ route('leagues.stats', $league) }}" class="btn btn-soft">
            <i class="fa-solid fa-file-pdf me-1"></i> Estadísticas (PDF)
        </a>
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
          onsubmit="return confirm('¿Eliminar la liga?');">
        @csrf @method('DELETE')
        <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-trash me-1"></i> Eliminar liga</button>
    </form>
</div></div>

{{-- Teams --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h5 mb-1">Equipos</h2>
    <div class="page-sub mb-3">Cada equipo tiene una región, un líder (con enlace de acceso) y su roster.</div>

    @if($league->teams->isEmpty())
    <div style="color:var(--text-muted);" class="mb-3">Aún no hay equipos.</div>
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

{{-- Jornadas --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h5 mb-1">Jornadas</h2>
    <div class="page-sub mb-3">Cada jornada los líderes registran preferencias de fecha y arman parejas. Tú abres, cierras y calendarizas.</div>

    @if($league->jornadas->isEmpty())
    <div style="color:var(--text-muted);" class="mb-3">Aún no hay jornadas.</div>
    @else
    <table class="table align-middle mb-3">
        <thead><tr><th>Jornada</th><th>Fechas</th><th>Límite</th><th class="text-center">Estado</th><th class="text-end"></th></tr></thead>
        <tbody>
            @foreach($league->jornadas as $j)
            <tr>
                <td><strong>{{ $j->name }}</strong></td>
                <td>{{ $j->starts_on?->isoFormat('D MMM') }} – {{ $j->ends_on?->isoFormat('D MMM YYYY') }}</td>
                <td>{{ $j->submission_deadline?->isoFormat('D MMM, HH:mm') ?? '—' }}</td>
                <td class="text-center">
                    @php $badge = ['abierta'=>'success','cerrada'=>'secondary','calendarizada'=>'info'][$j->status] ?? 'secondary'; @endphp
                    <span class="badge bg-{{ $badge }}-subtle text-{{ $badge }}">{{ $j->statusLabel() }}</span>
                </td>
                <td class="text-end">
                    <a href="{{ route('leagues.jornadas.show', [$league, $j]) }}" class="btn btn-soft btn-sm">
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    <form method="POST" action="{{ route('leagues.jornadas.store', $league) }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-3">
            <label class="form-label">Nombre</label>
            <input type="text" name="name" class="form-control" required placeholder="Jornada 1">
        </div>
        <div class="col-md-3">
            <label class="form-label">Del</label>
            <input type="date" name="starts_on" class="form-control" required>
        </div>
        <div class="col-md-3">
            <label class="form-label">Al</label>
            <input type="date" name="ends_on" class="form-control" required>
        </div>
        <div class="col-md-2">
            <label class="form-label">Límite (opcional)</label>
            <input type="datetime-local" name="submission_deadline" class="form-control">
        </div>
        <div class="col-md-1">
            <button class="btn btn-accent w-100"><i class="fa-solid fa-plus"></i></button>
        </div>
    </form>
</div></div>
@endsection
