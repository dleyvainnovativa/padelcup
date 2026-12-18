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

@if($league->jornadas->isEmpty())
{{-- Empty state --}}
<div class="tc-card mb-3"><div class="tc-card__body text-center" style="padding:2.5rem 1rem;">
    <div style="font-size:2rem;color:var(--accent);" class="mb-2"><i class="fa-solid fa-calendar-days"></i></div>
    <h2 class="h5 mb-1">Aún no hay jornadas</h2>
    <div class="page-sub" style="max-width:480px;margin:0 auto;">
        Una jornada es un rango de fechas. Al crearla queda <strong>abierta</strong> para que los líderes
        registren disponibilidad y armen parejas; luego la cierras y la calendarizas. Crea la primera abajo.
    </div>
</div></div>
@else
<div class="tc-card mb-3"><div class="tc-card__body">
    <table class="table align-middle mb-0">
        <thead><tr><th>Jornada</th><th>Fechas</th><th>Límite</th><th class="text-center">Estado</th><th class="text-end">Acciones</th></tr></thead>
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
                    <div class="d-inline-flex gap-2">
                        @if($j->status === \App\Models\Jornada::ABIERTA)
                        <form method="POST" action="{{ route('leagues.jornadas.status', [$league, $j]) }}" class="d-inline"
                              onsubmit="return confirm('¿Cerrar la jornada? Los líderes ya no podrán editar.');">
                            @csrf
                            <input type="hidden" name="status" value="{{ \App\Models\Jornada::CERRADA }}">
                            <button class="btn btn-soft btn-sm" title="Cerrar envíos"><i class="fa-solid fa-lock me-1"></i> Cerrar</button>
                        </form>
                        @elseif($j->status === \App\Models\Jornada::CERRADA)
                        <form method="POST" action="{{ route('leagues.jornadas.status', [$league, $j]) }}" class="d-inline"
                              onsubmit="return confirm('¿Reabrir la jornada para edición de los líderes?');">
                            @csrf
                            <input type="hidden" name="status" value="{{ \App\Models\Jornada::ABIERTA }}">
                            <button class="btn btn-soft btn-sm" title="Reabrir envíos"><i class="fa-solid fa-lock-open me-1"></i> Reabrir</button>
                        </form>
                        @endif
                        <a href="{{ route('leagues.jornadas.show', [$league, $j]) }}" class="btn btn-soft btn-sm">
                            Abrir <i class="fa-solid fa-arrow-right ms-1"></i>
                        </a>
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div></div>
@endif

{{-- Add a jornada --}}
<div class="tc-card"><div class="tc-card__body">
    <h2 class="h6 mb-3">Crear jornada</h2>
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
