@extends('layouts.public')

@section('title', 'Portal del líder · ' . $team->name)

@section('content')
<div class="pp trr-leader">
    <div class="pp-head">
        <div class="pp-head__inner">
            <div class="pp-circuit__eyebrow">
                Portal del líder · {{ $team->tournament->name }}@if($team->region) · {{ $team->region }}@endif
            </div>
            <h1>{{ $team->name }}</h1>
            <p>Define la <strong>disponibilidad</strong> de tus jugadores y en qué <strong>valores de puntos</strong> juega cada uno. Las parejas y el rol los genera la organización.</p>
        </div>
    </div>

    <div class="pp-body">
        @if(session('status'))
        <div style="margin-bottom:1rem;padding:.6rem .9rem;border-radius:var(--radius);background:var(--bg-subtle);color:var(--text);">{{ session('status') }}</div>
        @endif
        @if($errors->any())
        <div style="margin-bottom:1rem;padding:.6rem .9rem;border-radius:var(--radius);background:color-mix(in srgb, var(--danger,#e5484d) 12%, var(--surface));color:var(--text);">{{ $errors->first() }}</div>
        @endif

        @if($categories->isEmpty())
        <div class="pp-empty">
            <h2 class="h5">Aún no hay categorías por equipos</h2>
            <p style="color:var(--text-muted);">La organización todavía no configura categorías de round-robin por equipos.</p>
        </div>
        @else

        {{-- ============================ AVAILABILITY ============================ --}}
        <div class="tc-card" id="disponibilidad" style="margin-bottom:1.25rem;"><div class="tc-card__body">
            <strong>Disponibilidad</strong>
            <div style="font-size:13px;color:var(--text-muted);margin:.25rem 0 .75rem;">
                Marca «No disp.» un día en que el jugador no puede, o acota un horario (desde / hasta). Vacío = disponible todo el día.
            </div>

            @if(empty($days))
            <div style="color:var(--text-muted);font-size:14px;">El torneo aún no tiene fechas definidas.</div>
            @elseif($players->isEmpty())
            <div style="color:var(--text-muted);font-size:14px;">Aún no hay jugadores en el roster del equipo.</div>
            @else
            <form method="POST" action="{{ route('tournament.team.availability.save') }}">
                @csrf
                <div style="overflow-x:auto;">
                    <table class="table" style="font-size:13px;min-width:{{ 180 + count($days) * 190 }}px;">
                        <thead>
                            <tr>
                                <th style="min-width:160px;">Jugador</th>
                                @foreach($days as $d)
                                <th style="min-width:180px;">{{ ucfirst($d->locale('es')->isoFormat('ddd D MMM')) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($players as $pl)
                            <tr>
                                <td style="vertical-align:middle;">{{ $pl->name }}</td>
                                @foreach($days as $d)
                                    @php
                                        $ds = $d->toDateString();
                                        $cell = $avail[$pl->id][$ds] ?? ['off'=>false,'from'=>'','until'=>''];
                                    @endphp
                                    <td x-data="{ off: {{ $cell['off'] ? 'true' : 'false' }} }">
                                        <label style="display:flex;align-items:center;gap:.3rem;font-size:12px;margin-bottom:.25rem;">
                                            <input type="checkbox" name="avail[{{ $pl->id }}][{{ $ds }}][off]" value="1" x-model="off"> No disp.
                                        </label>
                                        <div class="d-flex gap-1" :style="off ? 'opacity:.4' : ''">
                                            <input type="time" name="avail[{{ $pl->id }}][{{ $ds }}][from]" value="{{ $cell['from'] }}"
                                                :disabled="off" class="form-control form-control-sm" style="border-radius:var(--radius);" title="Desde">
                                            <input type="time" name="avail[{{ $pl->id }}][{{ $ds }}][until]" value="{{ $cell['until'] }}"
                                                :disabled="off" class="form-control form-control-sm" style="border-radius:var(--radius);" title="Hasta">
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <button class="btn btn-accent btn-sm mt-2">Guardar disponibilidad</button>
            </form>
            @endif
        </div></div>

        {{-- ============================ ELIGIBILITY ============================ --}}
        @foreach($categories as $category)
            @php
                $catRoster = ($roster[$category->id] ?? collect())->map->player->filter()->sortBy('name')->values();
                $catTiers = $category->pointTiers;
                $eligInit = [];
                foreach ($catRoster as $pl) {
                    $set = $eligibility[$category->id][$pl->id] ?? [];
                    foreach ($catTiers as $tier) {
                        $eligInit[$pl->id][$tier->id] = empty($set) ? true : in_array((int) $tier->id, $set, true);
                    }
                }
                $tiersJs = $catTiers->map(fn($t) => ['id'=>(int)$t->id,'points'=>(int)$t->points,'count'=>(int)$t->matches_per_player])->values();
            @endphp
            <div class="tc-card" id="cat-{{ $category->id }}" style="margin-bottom:1rem;"><div class="tc-card__body">
                <strong>{{ $category->name }}</strong>
                <div style="font-size:13px;color:var(--text-muted);margin:.25rem 0 .5rem;">
                    Marca en qué valores de puntos puede jugar cada jugador. Sin marcar nada = juega todos los valores.
                </div>

                @if($catRoster->isEmpty())
                <div style="color:var(--text-muted);font-size:14px;">Sin jugadores en el roster de esta categoría todavía.</div>
                @elseif($catTiers->isEmpty())
                <div style="color:var(--text-muted);font-size:14px;">Esta categoría aún no tiene esquema de puntos configurado.</div>
                @else
                <form method="POST" action="{{ route('tournament.team.eligibility.save') }}"
                    x-data="{ elig: {{ \Illuminate\Support\Js::from($eligInit) }}, tiers: {{ \Illuminate\Support\Js::from($tiersJs) }}, count(tid){ let n=0; for(const pid in this.elig){ if(this.elig[pid][tid]) n++; } return n; }, tierOk(tid,c){ let e=this.count(tid); return e>=2 && (e*c)%2===0; }, tierMatches(tid,c){ let e=this.count(tid); if(!this.tierOk(tid,c)) return 0; return Math.floor(e*c/2); } }">
                    @csrf
                    <input type="hidden" name="category_id" value="{{ $category->id }}">
                    <div style="overflow-x:auto;">
                        <table class="table" style="font-size:13px;">
                            <thead>
                                <tr>
                                    <th style="min-width:160px;">Jugador</th>
                                    @foreach($catTiers as $tier)
                                    <th style="text-align:center;min-width:90px;">{{ $tier->points }} pts</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($catRoster as $pl)
                                <tr>
                                    <td style="vertical-align:middle;">{{ $pl->name }}</td>
                                    @foreach($catTiers as $tier)
                                    <td style="text-align:center;vertical-align:middle;">
                                        <input type="checkbox" name="elig[{{ $pl->id }}][]" value="{{ $tier->id }}"
                                            x-model="elig[{{ $pl->id }}][{{ $tier->id }}]" class="form-check-input">
                                    </td>
                                    @endforeach
                                </tr>
                                @endforeach
                                <tr style="border-top:2px solid var(--border);">
                                    <td style="font-size:12px;color:var(--text-muted);vertical-align:middle;">Habilitados → partidos (en este equipo)</td>
                                    @foreach($catTiers as $tier)
                                    <td style="text-align:center;font-size:12px;" x-data>
                                        <template x-if="tierOk({{ $tier->id }}, {{ (int) $tier->matches_per_player }})">
                                            <span style="color:var(--text-muted);"><span x-text="count({{ $tier->id }})"></span> → <strong x-text="tierMatches({{ $tier->id }}, {{ (int) $tier->matches_per_player }})"></strong></span>
                                        </template>
                                        <template x-if="!tierOk({{ $tier->id }}, {{ (int) $tier->matches_per_player }})">
                                            <span style="color:var(--danger-text);"><span x-text="count({{ $tier->id }})"></span> · impar</span>
                                        </template>
                                    </td>
                                    @endforeach
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div style="font-size:12px;color:var(--text-muted);margin-bottom:.5rem;">
                        «impar» = la cantidad de habilitados × partidos no es par en tu equipo, no se pueden emparejar. El balance final entre equipos lo revisa la organización al generar el rol.
                    </div>
                    <button class="btn btn-accent btn-sm">Guardar elegibilidad</button>
                </form>
                @endif
            </div></div>
        @endforeach
        @endif

        <form method="POST" action="{{ route('tournament.team.exit') }}" class="mt-3">
            @csrf
            <button class="btn btn-soft btn-sm">Salir del portal</button>
        </form>
    </div>
</div>
@endsection
