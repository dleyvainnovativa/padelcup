@extends('layouts.app')

@section('title', 'Importar equipos · ' . $league->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Ligas', 'url' => route('leagues.index')],
        ['label' => $league->name, 'url' => route('leagues.show', $league)],
        ['label' => 'Equipos', 'url' => route('leagues.teams.index', $league)],
        ['label' => 'Importar'],
    ]" />

<div class="page-head">
    <div>
        <h1>Importar equipos</h1>
        <div class="page-sub">Un jugador por fila. Crea los equipos que falten y arma sus rosters.</div>
    </div>
</div>

@include('dashboard.partials.flash')

<div class="tc-card" style="max-width:720px;"><div class="tc-card__body">
    <p style="font-size:13px;color:var(--text-muted);margin-bottom:6px;">
        Sube un CSV/XLSX (o pega los datos) con <strong>un jugador por fila</strong>. Columnas:
    </p>
    <pre style="font-size:12px;background:var(--bg-subtle);padding:10px 12px;border-radius:var(--radius);overflow:auto;color:var(--text-muted);">equipo,región,jugador,email,teléfono
Veracruz,Golfo,Ana Pérez,ana@mail.com,2291234567
Veracruz,Golfo,Luis Soto,,
Xalapa,Centro,María Ruiz,maria@mail.com,</pre>
    <p style="font-size:12px;color:var(--text-faint);margin-top:8px;">
        Solo <strong>equipo</strong> y <strong>jugador</strong> son obligatorios. La región se toma de
        la primera fila de cada equipo nuevo. Los jugadores ya existentes en el sistema (por nombre)
        se vinculan sin duplicarse. Revisarás todo antes de confirmar.
    </p>

    <form method="POST" action="{{ route('leagues.import.preview', $league) }}" enctype="multipart/form-data" class="mt-3">
        @csrf
        <div class="mb-3">
            <label class="form-label">Archivo (CSV o XLSX)</label>
            <input type="file" name="file" accept=".csv,.txt,.xlsx,.xls"
                   class="form-control @error('file') is-invalid @enderror">
            @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label class="form-label">…o pega los datos</label>
            <textarea name="pasted" rows="6" class="form-control" style="font-family:var(--font-mono,monospace);font-size:12px;"
                      placeholder="equipo,región,jugador,email,teléfono&#10;Veracruz,Golfo,Ana Pérez,ana@mail.com,2291234567">{{ old('pasted') }}</textarea>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-accent"><i class="fa-solid fa-eye me-1"></i> Previsualizar</button>
            <a href="{{ route('leagues.teams.index', $league) }}" class="btn btn-soft">Cancelar</a>
        </div>
    </form>
</div></div>
@endsection
