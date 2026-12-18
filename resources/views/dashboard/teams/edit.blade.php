@extends('layouts.app')

@section('title', 'Equipo · ' . $team->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Ligas', 'url' => route('leagues.index')],
        ['label' => $league->name, 'url' => route('leagues.show', $league)],
        ['label' => $team->name],
    ]" />

<div class="page-head"><div><h1>{{ $team->name }}</h1>
    <div class="page-sub">{{ $league->name }}@if($team->region) · {{ $team->region }}@endif</div>
</div></div>

@include('dashboard.partials.flash')

{{-- Leader magic link --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h5 mb-1">Acceso del líder</h2>
    <div class="page-sub mb-3">Comparte este enlace con el líder del equipo. Le da acceso solo a este equipo, sin contraseña.</div>

    @php $url = $team->leaderUrl(); @endphp
    @if($url)
    <div class="d-flex gap-2 align-items-center flex-wrap" x-data="{ copied:false }">
        <input type="text" class="form-control" style="max-width:520px;" readonly value="{{ $url }}" x-ref="lk">
        <button type="button" class="btn btn-soft"
            @click="navigator.clipboard.writeText($refs.lk.value); copied=true; setTimeout(()=>copied=false,1500)">
            <span x-show="!copied"><i class="fa-regular fa-copy me-1"></i> Copiar</span>
            <span x-show="copied" x-cloak><i class="fa-solid fa-check me-1"></i> Copiado</span>
        </button>
    </div>
    @else
    <div style="color:var(--text-muted);">
        El enlace estará disponible cuando el subdominio de ligas esté activo
        (<code>LEAGUE_DOMAIN</code>). El token ya está generado.
    </div>
    @endif

    <form method="POST" action="{{ route('leagues.teams.link', [$league, $team]) }}" class="mt-3"
          onsubmit="return confirm('¿Regenerar el enlace? El anterior dejará de funcionar.');">
        @csrf
        <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-rotate me-1"></i> Regenerar enlace</button>
    </form>
</div></div>

{{-- Roster --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h5 mb-1">Roster</h2>
    <div class="page-sub mb-3">Jugadores del equipo. Se reutilizan jugadores existentes por nombre.</div>

    @if($team->players->isEmpty())
    <div style="color:var(--text-muted);" class="mb-3">Sin jugadores todavía.</div>
    @else
    <table class="table align-middle mb-3">
        <tbody>
            @foreach($team->players as $p)
            <tr>
                <td><strong>{{ $p->name }}</strong></td>
                <td>{{ $p->email ?? $p->phone ?? '' }}</td>
                <td class="text-end">
                    <form method="POST" action="{{ route('leagues.teams.roster.remove', [$league, $team, $p]) }}" class="d-inline"
                          onsubmit="return confirm('¿Quitar del roster?');">
                        @csrf @method('DELETE')
                        <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-user-minus"></i></button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    <form method="POST" action="{{ route('leagues.teams.roster.add', [$league, $team]) }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-5">
            <label class="form-label">Nombre del jugador</label>
            <input type="text" name="name" class="form-control" required>
        </div>
        <div class="col-md-3">
            <label class="form-label">Email (opcional)</label>
            <input type="email" name="email" class="form-control">
        </div>
        <div class="col-md-3">
            <label class="form-label">Teléfono (opcional)</label>
            <input type="text" name="phone" class="form-control">
        </div>
        <div class="col-md-1">
            <button class="btn btn-accent w-100"><i class="fa-solid fa-user-plus"></i></button>
        </div>
    </form>
</div></div>

{{-- Team settings --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h5 mb-1">Datos del equipo</h2>
    <form method="POST" action="{{ route('leagues.teams.update', [$league, $team]) }}" class="mt-2">
        @method('PUT') @csrf
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Nombre</label>
                <input type="text" name="name" class="form-control" required value="{{ old('name', $team->name) }}">
            </div>
            <div class="col-md-4">
                <label class="form-label">Región</label>
                <input type="text" name="region" class="form-control" value="{{ old('region', $team->region) }}">
            </div>
            <div class="col-md-4">
                <label class="form-label">Líder (nombre)</label>
                <input type="text" name="leader_name" class="form-control" value="{{ old('leader_name', $team->leader_name) }}">
            </div>
            <div class="col-md-4">
                <label class="form-label">Líder (email)</label>
                <input type="email" name="leader_email" class="form-control" value="{{ old('leader_email', $team->leader_email) }}">
            </div>
            <div class="col-md-4">
                <label class="form-label">Líder (teléfono)</label>
                <input type="text" name="leader_phone" class="form-control" value="{{ old('leader_phone', $team->leader_phone) }}">
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <div class="form-check form-switch">
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="team_active"
                        {{ old('is_active', $team->is_active) ? 'checked' : '' }}>
                    <label class="form-check-label" for="team_active">Equipo activo</label>
                </div>
            </div>
        </div>
        <div class="mt-3">
            <button class="btn btn-accent"><i class="fa-solid fa-check me-1"></i> Guardar</button>
        </div>
    </form>

    <hr style="border-color:var(--border);">
    <form method="POST" action="{{ route('leagues.teams.destroy', [$league, $team]) }}"
          onsubmit="return confirm('¿Eliminar el equipo?');">
        @csrf @method('DELETE')
        <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-trash me-1"></i> Eliminar equipo</button>
    </form>
</div></div>
@endsection
