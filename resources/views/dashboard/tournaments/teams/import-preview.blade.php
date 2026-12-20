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
    <div><h1>Previsualizar importación</h1><div class="page-sub">{{ $tournament->name }}</div></div>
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
            <i class="fa-solid fa-layer-group me-1"></i> Categorías (P / M)
        </button>
    </div>

    <form method="POST" action="{{ route('tournament.teams.import.commit', $tournament) }}">
        @csrf

        {{-- Tab 1: players per team/category --}}
        <div x-show="tab==='jugadores'">
            @foreach($preview['teams'] as $team)
            <div class="tc-card mb-3"><div class="tc-card__body">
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
                        <span class="badge bg-{{ $color }}-subtle text-{{ $color }}">{{ $p['name'] }}@if($p['leader']) ⭐@endif</span>
                        @endforeach
                    </div>
                </div>
                @endforeach
            </div></div>
            @endforeach
        </div>

        {{-- Tab 2: configure P / M per category --}}
        <div x-show="tab==='categorias'" x-cloak>
            <div class="tc-card mb-3"><div class="tc-card__body">
                <div class="page-sub mb-3">Define parejas por equipo (P) y partidos por pareja (M) en cada categoría. Puedes dejarlas en blanco y configurarlas después. La lista de M permitidos se calcula con T = equipos participantes.</div>
                <table class="table align-middle mb-0">
                    <thead><tr><th>Categoría</th><th class="text-center">T</th><th>P (parejas/equipo)</th><th>M (partidos/pareja)</th><th>M permitidos</th></tr></thead>
                    <tbody>
                        @foreach($preview['categories'] as $cat)
                        <tr x-data="{ P: {{ $cat['P'] ?? 'null' }}, T: {{ $cat['T'] }}, min: {{ $cat['min_players'] }},
                                      allowed(){ let a=this.T-1, b=this.P; if(a<1||!b||b<1) return []; let g=(x,y)=>y?g(y,x%y):x; let s=a/g(b,a); let o=[]; for(let m=s;m<=b*a;m+=s) o.push(m); return o; } }">
                            <td>
                                <strong>{{ $cat['name'] }}</strong>
                                @unless($cat['exists'])<span class="badge bg-success-subtle text-success ms-1">nueva</span>@endunless
                            </td>
                            <td class="text-center">
                                @if($cat['T'] < 2)<span class="badge bg-warning-subtle text-warning" title="Se necesitan ≥2 equipos">{{ $cat['T'] }}</span>
                                @else<span class="badge bg-secondary-subtle text-secondary">{{ $cat['T'] }}</span>@endif
                            </td>
                            <td style="max-width:130px;">
                                <input type="number" name="pm[{{ $cat['key'] }}][pairs]" min="1" max="64" x-model.number="P"
                                       value="{{ $cat['P'] }}" class="form-control form-control-sm" placeholder="—">
                                <template x-if="P && (P*2 > min)">
                                    <div style="font-size:11px;color:var(--warning,#b26a00);">Algún equipo no tiene suficientes jugadores (mín. {{ $cat['min_players'] }}).</div>
                                </template>
                            </td>
                            <td style="max-width:130px;">
                                <input type="number" name="pm[{{ $cat['key'] }}][matches]" min="1"
                                       value="{{ $cat['M'] }}" class="form-control form-control-sm" placeholder="—">
                            </td>
                            <td style="font-size:12px;color:var(--text-muted);">
                                <template x-if="T<2"><span>Necesita ≥2 equipos</span></template>
                                <template x-if="T>=2 && P && allowed().length"><span x-text="allowed().join(', ')"></span></template>
                                <template x-if="T>=2 && !P"><span class="muted">—</span></template>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div></div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-accent"><i class="fa-solid fa-check me-1"></i> Confirmar importación</button>
            <a href="{{ route('tournament.teams.import.form', $tournament) }}" class="btn btn-soft">Cancelar</a>
        </div>
    </form>
</div>
@endsection
