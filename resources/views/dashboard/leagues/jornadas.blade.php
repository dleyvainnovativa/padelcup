@extends('layouts.app')

@section('title', 'Jornadas · ' . $league->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Ligas', 'url' => route('leagues.index')],
        ['label' => $league->name, 'url' => route('leagues.show', $league)],
        ['label' => 'Jornadas'],
    ]" />

<div class="page-head">
    <div>
        <h1>Jornadas</h1>
        <div class="page-sub">Cada jornada los líderes registran preferencias de fecha y arman parejas. Tú abres, cierras y calendarizas.</div>
    </div>
</div>

@include('dashboard.partials.flash')

<div class="tc-card mb-3"><div class="tc-card__body">
    @if($league->jornadas->isEmpty())
    <div style="color:var(--text-muted);" class="mb-3">Aún no hay jornadas. Crea la primera abajo.</div>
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
                        Abrir <i class="fa-solid fa-arrow-right ms-1"></i>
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
