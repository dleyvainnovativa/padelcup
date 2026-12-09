@extends('layouts.app')

@section('title', 'Grupos y posiciones')

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Torneos', 'url' => route('tournaments.index')],
        ['label' => $tournament->name, 'url' => route('tournaments.show', $tournament)],
        ['label' => $category->name, 'url' => route('categories.show', [$tournament, $category])],
        ['label' => 'Grupos'],
    ]" />
<div class="page-head">
    <div>
        <h1>Grupos · {{ $category->name }}</h1>
        <div class="page-sub">{{ $tournament->name }} · {{ $category->format->label() }}</div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        @unless($tournament->isLocked())
        <a href="{{ route('draw.groups.preview', [$tournament, $category]) }}"
            class="btn btn-soft"
            data-confirm="Regenerar reemplaza el acomodo manual actual de TODAS las parejas. Para añadir parejas nuevas sin perder tu acomodo, usa «Sin asignar»."
            data-confirm-title="Regenerar grupos"
            data-confirm-variant="danger"
            data-confirm-ok="Regenerar todo">
            <i class="fa-solid fa-rotate me-1"></i> Regenerar
        </a>
        @endunless
        @if($category->format->hasBracket())
        <form method="POST" action="{{ route('draw.bracket.build', [$tournament, $category]) }}" data-bracket-build-form>
            @csrf
            <button class="btn btn-accent"><i class="fa-solid fa-sitemap me-1"></i> Generar llave</button>
        </form>
        @endif
    </div>
</div>

@include('dashboard.partials.flash')

@if($canSeed)
@php
    $seedGroupCount = $groups->count();
    $seedTotalPairs = $groups->sum(fn($g) => $g->pairs->count()) + $unassigned->count();
@endphp
<div class="tc-card mb-3" data-seed-panel>
    <div class="tc-card__body">
        <form method="POST" action="{{ route('draw.groups.seed', [$tournament, $category]) }}"
            class="d-flex flex-wrap align-items-center gap-2">
            @csrf
            <div class="me-auto">
                <strong><i class="fa-solid fa-ranking-star me-1"></i> Sembrar por ranking</strong>
                <div class="page-sub">Reparte según los puntos del ranking del circuito. Solo la fase de grupos; la llave no cambia.</div>
            </div>

            @if($rankingSystems->count() === 1)
                <input type="hidden" name="ranking_system_id" value="{{ $rankingSystems->first()->id }}">
                <span style="font-weight:600;">{{ $rankingSystems->first()->name }}</span>
            @else
                <select name="ranking_system_id" class="form-select form-select-sm" style="width:auto;">
                    @foreach($rankingSystems as $rs)
                        <option value="{{ $rs->id }}">{{ $rs->name }}</option>
                    @endforeach
                </select>
            @endif

            @if($seedGroupCount > 1)
            <button type="submit" name="mode" value="heads" class="btn btn-soft btn-sm"
                data-confirm="Coloca a las mejores parejas por ranking como cabeza de cada grupo. Las demás parejas se quedan donde están."
                data-confirm-title="Sembrar cabezas de grupo"
                data-confirm-ok="Sembrar cabezas">
                <i class="fa-solid fa-crown me-1"></i> Sembrar cabezas
            </button>
            @endif

            @if($seedTotalPairs >= 2)
            <button type="submit" name="mode" value="full" class="btn btn-accent btn-sm"
                data-confirm="Regenera TODOS los grupos repartiendo a las parejas por puntos de ranking (serpentina). Reemplaza el acomodo manual actual."
                data-confirm-title="Sembrar grupos completos"
                data-confirm-variant="danger"
                data-confirm-ok="Sembrar todo">
                <i class="fa-solid fa-dice me-1"></i> Sembrar grupos completos
            </button>
            @endif
        </form>

        @if(session('seed_warnings'))
        <ul class="mt-2 mb-0" style="color:var(--text-muted); font-size:.85rem;">
            @foreach(session('seed_warnings') as $w)
                <li>{{ $w }}</li>
            @endforeach
        </ul>
        @endif
    </div>
</div>
@endif

@if($groups->isEmpty())
<div class="tc-card">
    <div class="tc-card__body" style="color:var(--text-muted);">
        Aún no hay grupos. <a href="{{ route('draw.groups.preview', [$tournament, $category]) }}">Generar grupos</a>.
    </div>
</div>
@else
@php $canEdit = ! $tournament->isLocked(); @endphp
<div x-data="{ tab: '{{ $canEdit ? 'arrange' : 'standings' }}' }">
    {{-- Tab bar --}}
    <div class="tc-tabs mb-3">
        @if($canEdit)
        <button type="button" class="tc-tab" :class="{ 'is-active': tab === 'arrange' }" @click="tab = 'arrange'">
            <i class="fa-solid fa-arrows-up-down-left-right me-1"></i> Acomodar
        </button>
        @endif
        <button type="button" class="tc-tab" :class="{ 'is-active': tab === 'standings' }" @click="tab = 'standings'">
            <i class="fa-solid fa-ranking-star me-1"></i> Posiciones
        </button>
    </div>

    {{-- Reordenar / renombrar grupos (letras). Always available — even on a
         started tournament — because relabeling must not drop any match. --}}
    @php
        $gl_hasBracket = $category->format->hasBracket();
        $gl_tooMany = $gl_hasBracket && $groups->count() > \App\Support\GroupLetter::BRACKET_MAX;
        $gl_bracketResults = $gl_hasBracket
            ? \App\Models\GameMatch::where('category_id', $category->id)
                ->whereNull('group_id')
                ->where('state', \App\Enums\MatchState::Confirmed)->count()
            : 0;
    @endphp
    <details class="grp-letters">
        <summary>
            <span><i class="fa-solid fa-arrow-down-a-z me-1"></i> Reordenar grupos y letras</span>
            <i class="fa-solid fa-chevron-down grp-letters__caret"></i>
        </summary>
        <div class="grp-letters__body">
            <p class="grp-letters__note">
                Cambia el orden y la <strong>letra</strong> de cada grupo. No mueve parejas ni
                desprograma partidos — solo renombra y reordena.
            </p>
            @if($gl_tooMany)
            <div class="grp-letters__warn">
                <i class="fa-solid fa-triangle-exclamation me-1"></i>
                Esta categoría tiene más de {{ \App\Support\GroupLetter::BRACKET_MAX }} grupos. La llave
                usa letras de una sola letra (A–Z), así que los grupos a partir del 27 (AA, AB…) no se
                pueden sembrar en la eliminación. Reduce el número de grupos para la llave.
            </div>
            @endif
            @if($gl_bracketResults > 0)
            <div class="grp-letters__warn grp-letters__warn--soft">
                <i class="fa-solid fa-circle-info me-1"></i>
                La llave ya tiene resultados; reordenar solo cambia las letras mostradas. Revisa que los
                cruces sigan correctos.
            </div>
            @endif
            <ul class="grp-letters__list" data-group-letters
                data-url="{{ route('draw.groups.letters', [$tournament, $category]) }}">
                @foreach($groups->values() as $i => $group)
                <li class="grp-letters__item" data-group-id="{{ $group->id }}">
                    <span class="grp-letters__badge" data-gl-badge>{{ \App\Support\GroupLetter::at($i) }}</span>
                    <span class="grp-letters__name">
                        <span data-gl-name>{{ $group->name }}</span>
                        <small>({{ $group->pairs->count() }} {{ $group->pairs->count() === 1 ? 'pareja' : 'parejas' }})</small>
                    </span>
                    <span class="grp-letters__nudges">
                        <button type="button" class="grp-letters__nudge" data-gl-up aria-label="Subir" title="Subir">
                            <i class="fa-solid fa-chevron-up"></i>
                        </button>
                        <button type="button" class="grp-letters__nudge" data-gl-down aria-label="Bajar" title="Bajar">
                            <i class="fa-solid fa-chevron-down"></i>
                        </button>
                    </span>
                </li>
                @endforeach
            </ul>
            <div class="grp-letters__actions">
                <button type="button" class="btn btn-accent btn-sm" data-gl-save hidden>
                    <i class="fa-solid fa-check me-1"></i> Guardar orden
                </button>
                <button type="button" class="btn btn-soft btn-sm" data-gl-reset hidden>Deshacer</button>
                <span class="grp-letters__dirty" data-gl-dirty hidden>Cambios sin guardar</span>
            </div>
        </div>
    </details>

    @if($category->format->hasBracket() && $groups->isNotEmpty())
    <div class="bp-panel" data-bracket-preview
        data-preview-url="{{ route('draw.bracket.preview', [$tournament, $category]) }}"
        data-save-url="{{ route('draw.winnersPerGroup', [$tournament, $category]) }}"
        data-clean="0">
        <div class="bp-head">
            <span class="bp-title"><i class="fa-solid fa-sitemap me-1"></i> Vista previa de la llave</span>
        </div>
        <div class="bp-summary" data-bp-summary>—</div>
        <div class="bp-hint" data-bp-hint></div>

        <details class="bp-advanced">
            <summary>Ganadores por grupo (opcional)</summary>
            <div class="bp-groups">
                <div class="bp-groups__note">
                    Por defecto avanzan <strong>{{ $category->advance_per_group }}</strong> por grupo.
                    Ajusta un grupo puntual (p. ej. un grupo empatado) sin cambiar el global.
                </div>
                @foreach($groups->values() as $i => $group)
                <label class="bp-group-row">
                    <span class="bp-group-row__name">{{ $group->name }}
                        <span class="bp-group-row__size">({{ $group->pairs->count() }} parejas)</span>
                    </span>
                    <input type="number" min="1" max="8"
                        data-winners-input data-group-pos="{{ $i }}"
                        value="{{ $category->winnersForGroupPosition($i) }}"
                        class="form-control form-control-sm bp-group-row__input">
                </label>
                @endforeach
            </div>
        </details>
    </div>
    @endif

    @if($canEdit)
    {{-- Acomodar (drag/tap) --}}
    <div x-show="tab === 'arrange'" x-cloak>
        @if($unassigned->isNotEmpty())
        <div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:var(--warning-soft);color:var(--warning-text);">
            <i class="fa-solid fa-circle-info me-1"></i>
            Hay {{ $unassigned->count() }} {{ $unassigned->count() === 1 ? 'pareja sin asignar' : 'parejas sin asignar' }} (inscripciones recientes). Colócalas en un grupo.
        </div>
        @endif

        <div style="font-size:12px;color:var(--text-faint);margin-bottom:10px;">
            <span class="d-none d-md-inline">Arrastra una pareja a otro grupo o a «Sin asignar».</span>
            <span class="d-md-none">Toca una pareja y luego el grupo destino.</span>
        </div>

        <div class="group-board" data-group-board
            data-move-url="{{ route('draw.groups.move', [$tournament, $category]) }}"
            data-reorder-url="{{ route('draw.groups.reorder', [$tournament, $category]) }}">

            {{-- Unassigned pool (always a drop target; id 0 = pool) --}}
            <div class="group-col group-col--pool mb-3" data-group data-group-id="0">
                <div class="group-col__head d-flex align-items-center justify-content-between">
                    <span><i class="fa-solid fa-inbox me-1"></i> Sin asignar</span>
                    <span class="pool-count" data-pool-count>{{ $unassigned->count() }}</span>
                </div>
                <div class="group-col__list" data-group-list>
                    @foreach($unassigned as $pair)
                    <div class="pair-chip" data-pair data-pair-id="{{ $pair->id }}">
                        <i class="fa-solid fa-grip-vertical pair-chip__grip"></i>
                        {{ $pair->name() }}
                    </div>
                    @endforeach
                </div>
            </div>

            <div class="row g-3">
                @foreach($groups as $group)
                <div class="col-12 col-md-6 col-lg-4">
                    <div class="group-col" data-group data-group-id="{{ $group->id }}">
                        <div class="group-col__head">{{ $group->name }}</div>
                        <div class="group-col__list" data-group-list>
                            @foreach($group->pairs as $pair)
                            <div class="pair-row" data-pair-row>
                                <div class="pair-chip" data-pair data-pair-id="{{ $pair->id }}">
                                    <i class="fa-solid fa-grip-vertical pair-chip__grip"></i>
                                    <span class="pair-chip__name">{{ $pair->name() }}</span>
                                </div>
                                <div class="pair-row__reorder">
                                    <button type="button" class="pair-row__nudge" data-reorder-up
                                        aria-label="Subir" title="Subir">
                                        <i class="fa-solid fa-chevron-up"></i>
                                    </button>
                                    <button type="button" class="pair-row__nudge" data-reorder-down
                                        aria-label="Bajar" title="Bajar">
                                        <i class="fa-solid fa-chevron-down"></i>
                                    </button>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    {{-- Posiciones (standings) --}}
    <div x-show="tab === 'standings'" @if($canEdit) x-cloak @endif>
        <div class="row g-3">
            @foreach($groups as $group)
            <div class="col-12 col-lg-6">
                <div class="tc-card h-100">
                    <div class="tc-card__head">
                        <h3>{{ $group->name }}</h3>
                    </div>
                    <div class="tc-table-wrap">
                        <table class="tc-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Pareja</th>
                                    <th>PJ</th>
                                    <th>G</th>
                                    <th>P</th>
                                    <th>Pts</th>
                                    <th>Games+</th>
                                    <th>Games-</th>
                                    <th>Dif. sets</th>
                                    <th>Dif. games</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($standings[$group->id] as $pos => $row)
                                @php $pair = $group->pairs->firstWhere('id', $row['pair_id']); @endphp
                                <tr>
                                    <td style="color:var(--text-faint);">{{ $pos + 1 }}</td>
                                    <td>{{ $pair?->name() ?? '—' }}</td>
                                    <td>{{ $row['played'] }}</td>
                                    <td>{{ $row['won'] }}</td>
                                    <td>{{ $row['lost'] }}</td>
                                    <td style="font-weight:700;">{{ $row['points'] }}</td>
                                    <td style="font-weight:700;">{{ $row['games_for'] }}</td>
                                    <td style="font-weight:700;">{{ $row['games_against'] }}</td>
                                    <td class="font-mono">{{ $row['set_diff'] > 0 ? '+' : '' }}{{ $row['set_diff'] }}</td>
                                    <td class="font-mono">{{ $row['game_diff'] > 0 ? '+' : '' }}{{ $row['game_diff'] }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</div>
@endif
@endsection