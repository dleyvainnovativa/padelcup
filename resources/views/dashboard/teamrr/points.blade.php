@extends('layouts.app')

@section('title', 'Puntos por horario · ' . $tournament->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Torneos', 'url' => route('tournaments.index')],
        ['label' => $tournament->name, 'url' => route('tournaments.show', $tournament)],
        ['label' => 'Puntos por horario'],
    ]" />

<div class="page-head"><div>
    <h1>Puntos por horario</h1>
    <div class="page-sub">Cada partido vale puntos según cuándo se juega. Sin ventana que aplique, vale <strong>1</strong> punto. El valor se congela al confirmar el resultado.</div>
</div></div>

@include('dashboard.partials.flash')
@error('starts_at')<div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:var(--danger-soft,#fde8e8);color:var(--danger-text,#b42318);">{{ $message }}</div>@enderror

<div class="tc-card mb-3"><div class="tc-card__body">
    @if($pointWindows->isEmpty())
    <div style="color:var(--text-muted);" class="mb-3">Sin ventanas. Todos los partidos valen 1 punto.</div>
    @else
    <table class="table align-middle mb-0">
        <thead><tr><th>Día</th><th>Desde</th><th>Hasta</th><th class="text-center">Puntos</th><th class="text-end"></th></tr></thead>
        <tbody>
            @foreach($pointWindows as $w)
            <tr>
                <td>{{ \App\Models\TournamentPointWindow::weekdayLabel($w->weekday) }}</td>
                <td>{{ \Illuminate\Support\Str::of($w->starts_at)->substr(0,5) }}</td>
                <td>{{ \Illuminate\Support\Str::of($w->ends_at)->substr(0,5) }}</td>
                <td class="text-center"><span class="badge bg-success-subtle text-success">{{ $w->points }}</span></td>
                <td class="text-end">
                    <form method="POST" action="{{ route('tournament.points.destroy', [$tournament, $w]) }}" onsubmit="return confirm('¿Eliminar esta ventana?');">
                        @csrf @method('DELETE')
                        <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif
</div></div>

<div class="tc-card"><div class="tc-card__body">
    <h2 class="h6 mb-3">Agregar ventana</h2>
    <form method="POST" action="{{ route('tournament.points.store', $tournament) }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-3">
            <label class="form-label">Día</label>
            <select name="weekday" class="form-select" required>
                @foreach([1=>'Lunes',2=>'Martes',3=>'Miércoles',4=>'Jueves',5=>'Viernes',6=>'Sábado',0=>'Domingo'] as $v=>$lbl)
                <option value="{{ $v }}" @selected((string)old('weekday')===(string)$v)>{{ $lbl }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Desde</label>
            <input type="time" name="starts_at" class="form-control" required value="{{ old('starts_at') }}">
        </div>
        <div class="col-md-3">
            <label class="form-label">Hasta</label>
            <input type="time" name="ends_at" class="form-control" required value="{{ old('ends_at') }}">
        </div>
        <div class="col-md-2">
            <label class="form-label">Puntos</label>
            <input type="number" name="points" min="1" max="999" class="form-control" required value="{{ old('points', 1) }}">
        </div>
        <div class="col-md-1">
            <button class="btn btn-accent w-100"><i class="fa-solid fa-plus"></i></button>
        </div>
    </form>
</div></div>
@endsection
