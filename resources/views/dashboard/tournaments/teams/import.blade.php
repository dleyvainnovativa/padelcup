@extends('layouts.app')

@section('title', 'Importar jugadores · ' . $tournament->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Torneos', 'url' => route('tournaments.index')],
        ['label' => $tournament->name, 'url' => route('tournaments.show', $tournament)],
        ['label' => 'Equipos', 'url' => route('tournament.teams.index', $tournament)],
        ['label' => 'Importar'],
    ]" />

<div class="page-head"><div>
    <h1>Importar jugadores por equipo</h1>
    <div class="page-sub">Un jugador por fila, con su equipo y categoría. Crea los equipos que falten y arma los rosters.</div>
</div></div>

@include('dashboard.partials.flash')

<div class="tc-card" style="max-width:760px;"><div class="tc-card__body">
    <p style="font-size:13px;color:var(--text-muted);margin-bottom:6px;">Columnas (un jugador por fila):</p>
    <pre style="font-size:12px;background:var(--bg-subtle);padding:10px 12px;border-radius:var(--radius);overflow:auto;color:var(--text-muted);">jugador,equipo,categoría,email,teléfono,líder,elegibilidad
Ana Pérez,Veracruz,1ra Fuerza,ana@mail.com,2291234567,sí,
Luis Soto,Veracruz,1ra Fuerza,,,,2;3
María Ruiz,Xalapa,2da Fuerza,maria@mail.com,,sí,</pre>
    <p style="font-size:12px;color:var(--text-faint);margin-top:8px;">
        <strong>jugador</strong>, <strong>equipo</strong> y <strong>categoría</strong> son obligatorios.
        Los equipos y las categorías que no existan <strong>se crean automáticamente</strong> (las categorías
        como “Round-robin por equipos”). Marca <strong>líder</strong> con “sí” en una fila por equipo; ese jugador
        queda como líder (recibe el enlace de acceso). Los jugadores se reutilizan por nombre.
    </p>
    <p style="font-size:12px;color:var(--text-faint);margin-top:6px;">
        <strong>elegibilidad</strong> (opcional): los valores de puntos que puede jugar el jugador, separados por
        “;” (por ejemplo <code>2;3</code> = solo partidos de 2 y 3 puntos). Vacío = juega todos los valores.
        En el siguiente paso defines, por categoría, los <strong>jugadores por equipo (J)</strong> y el
        <strong>esquema de puntos</strong>.
    </p>

    <form method="POST" action="{{ route('tournament.teams.import.preview', $tournament) }}" enctype="multipart/form-data" class="mt-3">
        @csrf
        <div class="mb-3">
            <label class="form-label">Archivo (CSV o XLSX)</label>
            <input type="file" name="file" accept=".csv,.txt,.xlsx,.xls" class="form-control @error('file') is-invalid @enderror">
            @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label class="form-label">…o pega los datos</label>
            <textarea name="pasted" rows="6" class="form-control" style="font-family:var(--font-mono,monospace);font-size:12px;" placeholder="jugador,equipo,categoría,email,teléfono,líder,elegibilidad">{{ old('pasted') }}</textarea>
        </div>
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-accent"><i class="fa-solid fa-eye me-1"></i> Previsualizar</button>
            <a href="{{ route('tournament.teams.index', $tournament) }}" class="btn btn-soft">Cancelar</a>
        </div>
    </form>
</div></div>
@endsection
