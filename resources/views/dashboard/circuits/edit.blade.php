@extends('layouts.app')

@section('title', 'Editar circuito')

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Circuitos', 'url' => route('circuits.index')],
        ['label' => $circuit->name],
    ]" />

<div class="page-head">
    <div>
        <h1>{{ $circuit->name }}</h1>
        <div class="page-sub">
            <a href="{{ route('public.circuits.circuit', $circuit->slug) }}" target="_blank" rel="noopener">
                /circuitos/{{ $circuit->slug }} <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i>
            </a>
        </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('circuits.stats', $circuit) }}" class="btn btn-soft">
            <i class="fa-solid fa-file-pdf me-1"></i> Estadísticas (PDF)
        </a>
    </div>
</div>

@include('dashboard.partials.flash')

{{-- Circuit settings --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <form method="POST" action="{{ route('circuits.update', $circuit) }}" enctype="multipart/form-data">
        @method('PUT')
        @include('dashboard.circuits._form')
        <div class="mt-3 d-flex gap-2">
            <button class="btn btn-accent"><i class="fa-solid fa-check me-1"></i> Guardar</button>
            <form method="POST" action="{{ route('circuits.destroy', $circuit) }}"
                  onsubmit="return confirm('¿Eliminar el circuito? Sus temporadas quedarán como rankings sueltos.');"
                  class="d-inline">
                @csrf @method('DELETE')
                <button class="btn btn-soft text-danger"><i class="fa-solid fa-trash me-1"></i> Eliminar circuito</button>
            </form>
        </div>
    </form>
</div></div>

{{-- Seasons --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h5 mb-1">Temporadas</h2>
    <div class="page-sub mb-3">La temporada por defecto es la que abre la página pública del circuito.</div>

    @if($circuit->seasons->isEmpty())
    <div style="color:var(--text-muted);">Este circuito aún no tiene temporadas. Agrega una abajo.</div>
    @else
    <table class="table align-middle">
        <thead><tr>
            <th>Temporada</th><th>Ranking</th><th class="text-center">Por defecto</th><th class="text-end">Acciones</th>
        </tr></thead>
        <tbody>
            @foreach($circuit->seasons as $s)
            <tr>
                <td><strong>{{ $s->season_label ?? '—' }}</strong></td>
                <td>
                    {{ $s->name }}
                    @unless($s->is_active)<span class="badge bg-secondary-subtle text-secondary ms-1">inactivo</span>@endunless
                    <div class="page-sub">
                        <a href="{{ route('ranking-systems.edit', $s) }}">Configurar puntos y torneos</a>
                    </div>
                </td>
                <td class="text-center">
                    @if($s->is_default_season)
                        <span class="badge bg-success-subtle text-success"><i class="fa-solid fa-star me-1"></i> Actual</span>
                    @else
                        <form method="POST" action="{{ route('circuits.seasons.default', [$circuit, $s]) }}" class="d-inline">
                            @csrf
                            <button class="btn btn-soft btn-sm">Marcar actual</button>
                        </form>
                    @endif
                </td>
                <td class="text-end">
                    <form method="POST" action="{{ route('circuits.seasons.detach', [$circuit, $s]) }}" class="d-inline"
                          onsubmit="return confirm('¿Desvincular esta temporada del circuito? El ranking no se borra.');">
                        @csrf @method('DELETE')
                        <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-link-slash"></i> Desvincular</button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif
</div></div>

<div class="row g-3">
    {{-- Attach an existing admin-managed ranking as a season --}}
    <div class="col-md-6">
        <div class="tc-card h-100"><div class="tc-card__body">
            <h3 class="h6">Agregar temporada existente</h3>
            <div class="page-sub mb-2">Vincula un ranking global que aún no pertenezca a ningún circuito.</div>
            @if($attachable->isEmpty())
            <div style="color:var(--text-muted);">No hay rankings globales libres. Crea uno en
                <a href="{{ route('ranking-systems.index') }}">Rankings</a> (marcado como global).</div>
            @else
            <form method="POST" action="{{ route('circuits.seasons.attach', $circuit) }}">
                @csrf
                <label class="form-label">Ranking</label>
                <select name="ranking_system_id" class="form-select mb-2" required>
                    @foreach($attachable as $rs)
                    <option value="{{ $rs->id }}">{{ $rs->name }}@if($rs->owner_label) · {{ $rs->owner_label }}@endif</option>
                    @endforeach
                </select>
                <label class="form-label">Etiqueta de temporada</label>
                <input type="text" name="season_label" class="form-control mb-2" placeholder="2026" required>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="make_default" value="1" id="attach_default">
                    <label class="form-check-label" for="attach_default">Marcar como temporada actual</label>
                </div>
                <button class="btn btn-accent btn-sm"><i class="fa-solid fa-link me-1"></i> Agregar</button>
            </form>
            @endif
        </div></div>
    </div>

    {{-- Clone a season into a new one --}}
    <div class="col-md-6">
        <div class="tc-card h-100"><div class="tc-card__body">
            <h3 class="h6">Nueva temporada (copiar configuración)</h3>
            <div class="page-sub mb-2">Crea una temporada nueva copiando los puntos y ajustes de otra. No copia torneos ni puntos acumulados.</div>
            @if($circuit->seasons->isEmpty())
            <div style="color:var(--text-muted);">Primero agrega una temporada para poder copiarla.</div>
            @else
            <form method="POST" action="{{ route('circuits.seasons.new', $circuit) }}">
                @csrf
                <label class="form-label">Copiar de</label>
                <select name="source_id" class="form-select mb-2" required>
                    @foreach($circuit->seasons as $s)
                    <option value="{{ $s->id }}">{{ $s->season_label ?? $s->name }}</option>
                    @endforeach
                </select>
                <label class="form-label">Etiqueta de la nueva temporada</label>
                <input type="text" name="season_label" class="form-control mb-2" placeholder="2027" required>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="make_default" value="1" id="clone_default">
                    <label class="form-check-label" for="clone_default">Marcar como temporada actual</label>
                </div>
                <button class="btn btn-accent btn-sm"><i class="fa-solid fa-copy me-1"></i> Crear temporada</button>
            </form>
            @endif
        </div></div>
    </div>
</div>
@endsection
