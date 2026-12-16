@extends('layouts.public')

@section('title', 'Portal del líder · ' . $team->name)

@section('content')
<div class="pp">
    <div class="pp-head">
        <div class="pp-head__inner">
            <div class="pp-circuit__eyebrow">
                Portal del líder · {{ $team->league->name }}@if($team->region) · {{ $team->region }}@endif
            </div>
            <h1>{{ $team->name }}</h1>
            <p>Administra el roster de tu equipo. Pronto podrás registrar preferencias de fechas y armar las parejas por jornada.</p>
        </div>
    </div>

    <div class="pp-body">
        @if(session('status'))
        <div style="margin-bottom:1rem;padding:.6rem .9rem;border-radius:var(--radius);background:var(--bg-subtle);color:var(--text);">{{ session('status') }}</div>
        @endif
        @if($errors->any())
        <div style="margin-bottom:1rem;padding:.6rem .9rem;border-radius:var(--radius);background:var(--danger-soft);color:var(--text);">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
        @endif

        <h2 class="pp-section-title"><i class="fa-solid fa-calendar-days"></i> Jornadas</h2>
        <div class="tc-card" style="margin-bottom:1.5rem;"><div class="tc-card__body">
            @if(!isset($jornadas) || $jornadas->isEmpty())
            <div style="color:var(--text-muted);">Aún no hay jornadas publicadas.</div>
            @else
            <table class="table align-middle mb-0">
                <tbody>
                    @foreach($jornadas as $j)
                    <tr>
                        <td>
                            <strong>{{ $j->name }}</strong>
                            <div class="page-sub">{{ $j->starts_on?->isoFormat('D MMM') }} – {{ $j->ends_on?->isoFormat('D MMM YYYY') }}
                                @if($j->submission_deadline) · límite {{ $j->submission_deadline->isoFormat('D MMM, HH:mm') }}@endif
                            </div>
                        </td>
                        <td>
                            @if($j->isOpen())<span class="pp-chip pp-chip--accent">Abierta</span>
                            @else<span class="pp-chip">{{ $j->statusLabel() }}</span>@endif
                        </td>
                        <td class="text-end">
                            <a href="{{ route('league.leader.jornada', $j->id) }}" class="pp-btn pp-btn--ghost">
                                {{ $j->isOpen() ? 'Registrar' : 'Ver' }}
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @endif
        </div></div>

        <h2 class="pp-section-title"><i class="fa-solid fa-people-group"></i> Roster</h2>
        <div class="tc-card" style="margin-bottom:1.5rem;"><div class="tc-card__body">
            @if($team->players->isEmpty())
            <div style="color:var(--text-muted);" class="mb-3">Aún no has agregado jugadores.</div>
            @else
            <table class="table align-middle mb-3">
                <tbody>
                    @foreach($team->players as $p)
                    <tr>
                        <td><strong>{{ $p->name }}</strong></td>
                        <td>{{ $p->email ?? $p->phone ?? '' }}</td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('league.leader.roster.remove', $p) }}" class="d-inline"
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

            <form method="POST" action="{{ route('league.leader.roster.add') }}" class="row g-2 align-items-end">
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

        <form method="POST" action="{{ route('league.leader.exit') }}">
            @csrf
            <button class="btn btn-soft btn-sm"><i class="fa-solid fa-right-from-bracket me-1"></i> Salir</button>
        </form>
    </div>
</div>
@endsection
