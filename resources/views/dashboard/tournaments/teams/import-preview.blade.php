@extends('layouts.app')

@section('title', 'Previsualizar importación · ' . $tournament->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Torneos', 'url' => route('tournaments.index')],
        ['label' => $tournament->name, 'url' => route('tournaments.show', $tournament)],
        ['label' => 'Equipos', 'url' => route('tournament.teams.index', $tournament)],
        ['label' => 'Importar'],
    ]" />

<div class="page-head">
    <div>
        <h1>Previsualizar importación</h1>
        <div class="page-sub">{{ $tournament->name }}</div>
    </div>
    <a href="{{ route('tournament.teams.import.form', $tournament) }}" class="btn btn-soft"><i class="fa-solid fa-arrow-left me-1"></i> Cambiar archivo</a>
</div>

@if(!empty($errors) && (is_array($errors) ? count($errors) : 0))
<div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:color-mix(in srgb, var(--warning,#f5a623) 12%, var(--surface));border:1px solid color-mix(in srgb, var(--warning,#f5a623) 35%, transparent);">
    <strong>{{ count($errors) }} filas con problemas (se omitirán):</strong>
    @foreach(array_slice($errors, 0, 8) as $e)<div>{{ $e }}</div>@endforeach
</div>
@endif

@if(!empty($preview['new_categories']))
<div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:color-mix(in srgb, var(--accent) 10%, var(--surface));border:1px solid color-mix(in srgb, var(--accent) 30%, transparent);">
    <strong>Categorías nuevas (se crearán como “Round-robin por equipos”):</strong> {{ implode(', ', $preview['new_categories']) }}.
</div>
@endif

@php $t = $preview['totals']; @endphp
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-user-plus" label="A roster" value="{{ $t['to_add'] }}" accent /></div>
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-people-group" label="Equipos" value="{{ $t['teams'] }}" /></div>
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-layer-group" label="Categorías" value="{{ count($preview['categories']) }}" /></div>
    <div class="col-6 col-lg-3"><x-stat-tile icon="fa-user-shield" label="Líderes" value="{{ $t['leaders'] }}" /></div>
</div>

<div x-data="{ tab: 'jugadores' }">
    {{-- Tabs --}}
    <div class="d-flex gap-2 mb-3" role="tablist">
        <button type="button" class="btn btn-sm" :class="tab==='jugadores' ? 'btn-accent' : 'btn-soft'" @click="tab='jugadores'">
            <i class="fa-solid fa-user-group me-1"></i> Jugadores
        </button>
        <button type="button" class="btn btn-sm" :class="tab==='categorias' ? 'btn-accent' : 'btn-soft'" @click="tab='categorias'">
            <i class="fa-solid fa-layer-group me-1"></i> Categorías (J / puntos)
        </button>
    </div>

    <form method="POST" action="{{ route('tournament.teams.import.commit', $tournament) }}">
        @csrf

        {{-- Tab 1: players per team/category --}}
        <div x-show="tab==='jugadores'">
            @foreach($preview['teams'] as $team)
            <div class="tc-card mb-3">
                <div class="tc-card__body">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <div>
                            <strong>{{ $team['name'] }}</strong>
                            @if($team['leader'])<span class="page-sub ms-1">· líder: {{ $team['leader'] }}</span>@endif
                        </div>
                        <span class="badge bg-{{ $team['exists'] ? 'secondary' : 'success' }}-subtle text-{{ $team['exists'] ? 'secondary' : 'success' }}">
                            {{ $team['exists'] ? 'Equipo existente' : 'Equipo nuevo' }}
                        </span>
                    </div>
                    @foreach($team['categories'] as $catName => $players)
                    <div style="margin-top:.4rem;">
                        <div style="font-size:12px;font-weight:600;color:var(--text-muted);">{{ $catName }}</div>
                        <div class="d-flex flex-wrap gap-1 mt-1">
                            @foreach($players as $p)
                            @php $color = ['nuevo'=>'success','existente'=>'info','en_roster'=>'secondary'][$p['status']] ?? 'secondary'; @endphp
                            <span class="badge bg-{{ $color }}-subtle text-{{ $color }}">{{ $p['name'] }}@if($p['leader']) <i class="fa-solid fa-crown"></i>@endif
                                @if(!empty($p['eligibility'])) <span style="opacity:.75;">({{ implode(',', $p['eligibility']) }} pts)</span>@endif</span>
                            @endforeach
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endforeach
            @if($t['with_eligibility'] > 0)
            <div style="font-size:12px;color:var(--text-muted);margin-bottom:1rem;">
                ({{ $t['with_eligibility'] }}) jugadores con elegibilidad de puntos definida; el resto juega todos los valores. La elegibilidad se aplica solo si la categoría tiene su esquema de puntos configurado.
            </div>
            @endif
        </div>

        {{-- Tab 2: configure J + points schedule per category --}}
        <div x-show="tab==='categorias'" x-cloak>
            <div class="tc-card mb-3">
                <div class="tc-card__body">
                    <div class="page-sub mb-3">Define los <strong>jugadores por equipo (J)</strong> y el <strong>esquema de puntos</strong> (partidos por jugador en cada valor) de cada categoría. Puedes dejarlas en blanco y configurarlas después en la categoría. T = equipos participantes en la importación.</div>

                    @foreach($preview['categories'] as $cat)
                    <div class="tc-card mb-3" style="background:var(--bg-subtle);"
                        x-data="catCfg({ J: {{ $cat['J'] ?? 'null' }}, T: {{ (int) $cat['T'] }}, min: {{ (int) $cat['min_players'] }}, tiers: {{ \Illuminate\Support\Js::from($cat['tiers']) }} })">
                        <div class="tc-card__body">
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                                <div>
                                    <strong>{{ $cat['name'] }}</strong>
                                    @unless($cat['exists'])<span class="badge bg-success-subtle text-success ms-1">nueva</span>@endunless
                                    @if($cat['configured'])<span class="badge bg-secondary-subtle text-secondary ms-1">ya configurada</span>@endif
                                </div>
                                <div style="font-size:12px;">
                                    @if($cat['T'] < 2)<span class="badge bg-warning-subtle text-warning" title="Se necesitan ≥2 equipos">T = {{ $cat['T'] }}</span>
                                        @else<span class="badge bg-secondary-subtle text-secondary">T = {{ $cat['T'] }}</span>@endif
                                </div>
                            </div>

                            <div class="row g-2 align-items-end mb-2">
                                <div class="col-6 col-md-4">
                                    <label class="form-label" style="font-size:12px;">Jugadores por equipo (J)</label>
                                    <input type="number" name="cfg[{{ $cat['key'] }}][J]" min="2" max="64" x-model.number="J"
                                        value="{{ $cat['J'] }}" class="form-control form-control-sm" placeholder="—">
                                    <template x-if="J && min && J > min">
                                        <div style="font-size:11px;color:var(--warning,#b26a00);">Algún equipo tiene menos de J jugadores (mín. {{ $cat['min_players'] }}).</div>
                                    </template>
                                </div>
                            </div>

                            <label class="form-label" style="font-size:12px;">Esquema de puntos</label>
                            <template x-for="(row, i) in tiers" :key="i">
                                <div class="row g-2 align-items-center mb-1">
                                    <div class="col-3"><input type="number" min="1" :name="`cfg[{{ $cat['key'] }}][tiers][${i}][points]`" x-model.number="row.points" class="form-control form-control-sm" placeholder="pts"></div>
                                    <div class="col-4"><input type="number" min="1" :name="`cfg[{{ $cat['key'] }}][tiers][${i}][count]`" x-model.number="row.count" class="form-control form-control-sm" :class="tierOk(row.count)?'':'is-invalid'" placeholder="partidos/jugador"></div>
                                    <div class="col-3" style="font-size:12px;">
                                        <span x-show="tierOk(row.count)" style="color:var(--text-muted);"><span x-text="tierMatches(row.count)"></span> part.</span>
                                        <span x-show="!tierOk(row.count)" style="color:var(--danger-text);">no bal.</span>
                                    </div>
                                    <div class="col-2"><button type="button" class="btn btn-soft btn-sm" @click="removeTier(i)" x-show="tiers.length>1">&times;</button></div>
                                </div>
                            </template>
                            <button type="button" class="btn btn-soft btn-sm mt-1" @click="addTier()">+ Entrada</button>

                            <div style="font-size:12px;color:var(--text-muted);margin-top:8px;">
                                <template x-if="T<2"><span>Necesita ≥2 equipos participantes.</span></template>
                                <template x-if="T>=2 && J>=2">
                                    <span>M por jugador: <strong x-text="mPerPlayer()"></strong> · Total: <strong x-text="totalMatches()"></strong> · Cantidades que equilibran: <strong x-text="allowedCounts().join(', ')"></strong></span>
                                </template>
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-accent"><i class="fa-solid fa-check me-1"></i> Confirmar importación</button>
            <a href="{{ route('tournament.teams.import.form', $tournament) }}" class="btn btn-soft">Cancelar</a>
        </div>
    </form>
</div>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('catCfg', (init) => ({
            J: init.J || null,
            T: init.T || 0,
            min: init.min || 0,
            tiers: (init.tiers && init.tiers.length) ? init.tiers : [{
                points: 1,
                count: 1
            }],
            tierOk(c) {
                c = parseInt(c) || 0;
                if (c < 1 || this.T < 2 || !this.J || this.J < 2) return false;
                let p = this.J * c;
                return p % 2 === 0 && (p / 2) % (this.T - 1) === 0;
            },
            tierMatches(c) {
                c = parseInt(c) || 0;
                if (!this.tierOk(c)) return 0;
                return Math.floor(this.T * this.J * c / 4);
            },
            mPerPlayer() {
                return this.tiers.reduce((s, r) => s + (parseInt(r.count) || 0), 0);
            },
            totalMatches() {
                return this.tiers.reduce((s, r) => s + this.tierMatches(r.count), 0);
            },
            allowedCounts() {
                let o = [];
                if (this.T < 2 || !this.J || this.J < 2) return o;
                for (let c = 1; c <= 24; c++) {
                    let p = this.J * c;
                    if (p % 2) continue;
                    if ((p / 2) % (this.T - 1)) continue;
                    o.push(c);
                }
                return o;
            },
            addTier() {
                let mx = this.tiers.reduce((m, r) => Math.max(m, parseInt(r.points) || 0), 0);
                this.tiers.push({
                    points: mx + 1,
                    count: 1
                });
            },
            removeTier(i) {
                this.tiers.splice(i, 1);
            },
        }));
    });
</script>
@endsection