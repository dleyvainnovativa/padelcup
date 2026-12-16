@extends('layouts.public')

@section('title', $jornada->name . ' · ' . $team->name)

@php $open = $jornada->isOpen(); @endphp

@section('content')
<div class="pp">
    <div class="pp-head">
        <div class="pp-head__inner">
            <div class="pp-circuit__eyebrow">{{ $team->name }} · {{ $team->league->name }}</div>
            <h1>{{ $jornada->name }}</h1>
            <p>
                {{ $jornada->starts_on?->isoFormat('D MMM') }} – {{ $jornada->ends_on?->isoFormat('D MMM YYYY') }}
                @if($jornada->submission_deadline) · límite {{ $jornada->submission_deadline->isoFormat('D MMM, HH:mm') }}@endif
            </p>
            @unless($open)
            <p style="color:var(--text-muted);"><strong>Jornada {{ $jornada->statusLabel() }}.</strong> Ya no se puede editar.</p>
            @endunless
            <a href="{{ route('league.leader.home') }}" class="pp-btn pp-btn--ghost"><i class="fa-solid fa-arrow-left me-1"></i> Volver</a>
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

        {{-- Pairs --}}
        <h2 class="pp-section-title"><i class="fa-solid fa-user-group"></i> Parejas</h2>
        <div class="tc-card" style="margin-bottom:1.5rem;"><div class="tc-card__body">
            @if($pairs->isEmpty())
            <div style="color:var(--text-muted);" class="mb-3">Aún no has armado parejas para esta jornada.</div>
            @else
            <table class="table align-middle mb-3">
                <tbody>
                    @foreach($pairs as $p)
                    <tr>
                        <td><strong>{{ $p->name() }}</strong></td>
                        <td>@if($p->category_label)<span class="pp-chip">{{ $p->category_label }}</span>@endif</td>
                        <td class="text-end">
                            @if($open)
                            <form method="POST" action="{{ route('league.leader.jornada.pair.remove', $p) }}" class="d-inline"
                                  onsubmit="return confirm('¿Eliminar la pareja?');">
                                @csrf @method('DELETE')
                                <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-trash"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @endif

            @if($open)
            <form method="POST" action="{{ route('league.leader.jornada.pair.add', $jornada->id) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-4">
                    <label class="form-label">Jugador 1</label>
                    <select name="player1_id" class="form-select" required>
                        <option value="">—</option>
                        @foreach($roster as $pl)<option value="{{ $pl->id }}">{{ $pl->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Jugador 2</label>
                    <select name="player2_id" class="form-select">
                        <option value="">— (individual)</option>
                        @foreach($roster as $pl)<option value="{{ $pl->id }}">{{ $pl->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Categoría (texto libre)</label>
                    <input type="text" name="category_label" class="form-control" placeholder="1ª fuerza / Mixto…">
                </div>
                <div class="col-md-1">
                    <button class="btn btn-accent w-100"><i class="fa-solid fa-plus"></i></button>
                </div>
            </form>
            @endif
        </div></div>

        {{-- Availability --}}
        <h2 class="pp-section-title"><i class="fa-solid fa-clock"></i> Preferencias de fecha</h2>
        <div class="tc-card"><div class="tc-card__body">
            @if($roster->isEmpty())
            <div style="color:var(--text-muted);">Agrega jugadores al roster primero (desde la página del equipo).</div>
            @else
            <div class="page-sub mb-3">Por jugador y día: marca «no disponible», o indica desde/hasta qué hora puede jugar. Vacío = disponible todo el día.</div>
            <form method="POST" action="{{ route('league.leader.jornada.availability', $jornada->id) }}">
                @csrf
                @foreach($roster as $pl)
                <div style="border:1px solid var(--border);border-radius:var(--radius);padding:.75rem;margin-bottom:.75rem;">
                    <strong>{{ $pl->name }}</strong>
                    <div class="table-responsive mt-2">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Día</th><th>No disp.</th><th>Desde</th><th>Hasta</th></tr></thead>
                            <tbody>
                                @foreach($jornada->days() as $day)
                                @php $c = $avail[$pl->id][$day] ?? ['off'=>false,'from'=>'','until'=>'']; @endphp
                                <tr>
                                    <td>{{ \Illuminate\Support\Carbon::parse($day)->isoFormat('ddd D MMM') }}</td>
                                    <td>
                                        <input type="checkbox" name="avail[{{ $pl->id }}][{{ $day }}][off]" value="1"
                                               {{ $c['off'] ? 'checked' : '' }} {{ $open ? '' : 'disabled' }}>
                                    </td>
                                    <td><input type="time" class="form-control form-control-sm" style="max-width:130px;"
                                               name="avail[{{ $pl->id }}][{{ $day }}][from]" value="{{ $c['from'] }}" {{ $open ? '' : 'disabled' }}></td>
                                    <td><input type="time" class="form-control form-control-sm" style="max-width:130px;"
                                               name="avail[{{ $pl->id }}][{{ $day }}][until]" value="{{ $c['until'] }}" {{ $open ? '' : 'disabled' }}></td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                @endforeach
                @if($open)
                <button class="btn btn-accent"><i class="fa-solid fa-floppy-disk me-1"></i> Guardar preferencias</button>
                @endif
            </form>
            @endif
        </div></div>
    </div>
</div>
@endsection
