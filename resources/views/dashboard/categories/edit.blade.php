@extends('layouts.app')

@section('title', 'Editar categoría')

@section('content')
<div class="page-head">
    <div>
        <h1>Editar categoría</h1>
        <div class="page-sub">{{ $category->name }} · {{ $tournament->name }}</div>
    </div>
</div>

<div class="tc-card" style="max-width:680px;">
    <div class="tc-card__body">
        @php $catHasResults = $category->matches()->where('state', \App\Enums\MatchState::Confirmed)->exists(); @endphp
        <form method="POST" action="{{ route('categories.update', [$tournament, $category]) }}"
            id="categoryEditForm" data-orig-format="{{ $category->format->value }}"
            data-has-results="{{ $catHasResults ? '1' : '0' }}">
            @csrf @method('PUT')
            <input type="hidden" name="confirm_structure_reset" value="" id="confirmStructureReset">
            <div class="mb-3">
                <label class="form-label" style="font-size:13px;font-weight:500;">Nombre</label>
                <input type="text" name="name" value="{{ old('name', $category->name) }}" required
                    class="form-control @error('name') is-invalid @enderror" style="border-radius:var(--radius);">
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            @php
                $trrTiersInit = old('tiers', $category->pointTiers->map(fn($t) => ['points' => (int) $t->points, 'count' => (int) $t->matches_per_player])->values()->all());
                if (empty($trrTiersInit)) $trrTiersInit = [['points'=>1,'count'=>3],['points'=>2,'count'=>2],['points'=>3,'count'=>1]];
            @endphp
            <div class="row g-3" x-data="{ fmt: '{{ old('format', $category->format->value) }}', T: {{ (int) ($teamCount ?? 0) }}, J: {{ (int) old('trr_players_per_team', $category->trr_players_per_team ?? 4) }}, tiers: {{ \Illuminate\Support\Js::from($trrTiersInit) }}, tierOk(c){ c=parseInt(c)||0; if(c<1||this.T<2||this.J<2) return false; let p=this.J*c; return p%2===0 && (p/2)%(this.T-1)===0; }, tierMatches(c){ c=parseInt(c)||0; if(!this.tierOk(c)) return 0; return Math.floor(this.T*this.J*c/4); }, mPerPlayer(){ return this.tiers.reduce((s,r)=>s+(parseInt(r.count)||0),0); }, totalMatches(){ return this.tiers.reduce((s,r)=>s+this.tierMatches(r.count),0); }, allowedCounts(){ let out=[]; if(this.T<2||this.J<2) return out; for(let c=1;c<=24;c++){ let p=this.J*c; if(p%2) continue; if((p/2)%(this.T-1)) continue; out.push(c);} return out; }, addTier(){ let mx=this.tiers.reduce((m,r)=>Math.max(m,parseInt(r.points)||0),0); this.tiers.push({points:mx+1,count:1}); }, removeTier(i){ this.tiers.splice(i,1); } }">
                <div class="col-12 col-md-6">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Formato</label>
                    <select name="format" x-model="fmt" class="form-select" style="border-radius:var(--radius);">
                        <option value="round_robin" @selected($category->format->value==='round_robin')>Round-robin</option>
                        <option value="elimination" @selected($category->format->value==='elimination')>Eliminación</option>
                        <option value="hybrid" @selected($category->format->value==='hybrid')>Grupos → eliminación</option>
                        @if($tournament->team_mode || $category->isTeamRoundRobin())
                        <option value="team_round_robin" @selected($category->format->value==='team_round_robin')>Round-robin por equipos</option>
                        @endif
                    </select>
                    @error('format')<div class="text-danger" style="font-size:12px;margin-top:4px;">{{ $message }}</div>@enderror
                    @if($catHasResults)
                    <div style="font-size:12px;color:var(--text-faint);margin-top:6px;">
                        Cambiar el formato reconstruye la estructura y borra los partidos y resultados actuales.
                    </div>
                    @endif
                </div>

                {{-- Team *player* format config — shown only for that format --}}
                <div class="col-12" x-show="fmt==='team_round_robin'" x-cloak>
                    <div class="tc-card" style="background:var(--bg-subtle);"><div class="tc-card__body">
                        <div style="font-size:13px;font-weight:600;" class="mb-2">Configuración por equipos</div>
                        <div class="page-sub mb-3">Equipos activos en el torneo: <strong>{{ $teamCount ?? 0 }}</strong> (T). Define los <strong>jugadores por equipo (J)</strong> y el <strong>esquema de puntos</strong>.</div>

                        <div class="row g-3 mb-3">
                            <div class="col-6 col-md-4">
                                <label class="form-label" style="font-size:13px;font-weight:500;">Jugadores por equipo (J)</label>
                                <input type="number" name="trr_players_per_team" x-model.number="J" min="2" max="64"
                                    value="{{ old('trr_players_per_team', $category->trr_players_per_team) }}" class="form-control @error('trr_players_per_team') is-invalid @enderror" style="border-radius:var(--radius);">
                                @error('trr_players_per_team')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <label class="form-label" style="font-size:13px;font-weight:500;">Esquema de puntos (partidos por jugador en cada valor)</label>
                        @error('tiers')<div class="text-danger" style="font-size:12px;margin-bottom:6px;">{{ $message }}</div>@enderror
                        <template x-for="(row, i) in tiers" :key="i">
                            <div class="row g-2 align-items-end mb-2">
                                <div class="col-4 col-md-3">
                                    <label class="form-label" style="font-size:12px;color:var(--text-muted);">Puntos</label>
                                    <input type="number" min="1" :name="`tiers[${i}][points]`" x-model.number="row.points"
                                        class="form-control form-control-sm" style="border-radius:var(--radius);">
                                </div>
                                <div class="col-5 col-md-4">
                                    <label class="form-label" style="font-size:12px;color:var(--text-muted);">Partidos por jugador</label>
                                    <input type="number" min="1" :name="`tiers[${i}][count]`" x-model.number="row.count"
                                        class="form-control form-control-sm" :class="tierOk(row.count) ? '' : 'is-invalid'" style="border-radius:var(--radius);">
                                </div>
                                <div class="col-2 col-md-4" style="font-size:12px;padding-bottom:7px;">
                                    <span x-show="tierOk(row.count)" style="color:var(--text-muted);"><span x-text="tierMatches(row.count)"></span> partidos</span>
                                    <span x-show="!tierOk(row.count)" style="color:var(--danger-text);">no balancea</span>
                                </div>
                                <div class="col-1" style="padding-bottom:4px;">
                                    <button type="button" class="btn btn-soft btn-sm" x-on:click="removeTier(i)" x-show="tiers.length > 1" title="Quitar">&times;</button>
                                </div>
                            </div>
                        </template>
                        <button type="button" class="btn btn-soft btn-sm mt-1" x-on:click="addTier()">+ Agregar entrada</button>

                        <div style="font-size:12px;color:var(--text-muted);margin-top:10px;">
                            <template x-if="T < 2"><span>Agrega al menos 2 equipos activos para poder generar.</span></template>
                            <template x-if="T >= 2 && J >= 2">
                                <span>Cada jugador juega <strong x-text="mPerPlayer()"></strong> partidos (M). Total de la categoría: <strong x-text="totalMatches()"></strong>. Cantidades que equilibran para J=<span x-text="J"></span>, T=<span x-text="T"></span>: <strong x-text="allowedCounts().join(', ')"></strong>.</span>
                            </template>
                        </div>
                    </div></div>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Modalidad</label>
                    @php $hasPairs = $category->pairs()->exists(); @endphp
                    <select name="play_format" class="form-select @error('play_format') is-invalid @enderror"
                        style="border-radius:var(--radius);" @disabled($hasPairs)>
                        <option value="doubles" @selected(old('play_format', $category->play_format?->value)==='doubles')>Dobles</option>
                        <option value="singles" @selected(old('play_format', $category->play_format?->value)==='singles')>Singles</option>
                    </select>
                    @error('play_format')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @if($hasPairs)
                    <div style="font-size:11px;color:var(--text-faint);margin-top:4px;">
                        No se puede cambiar con inscripciones existentes.
                    </div>
                    {{-- Disabled selects don't submit; keep the value so validation passes. --}}
                    <input type="hidden" name="play_format" value="{{ $category->play_format?->value }}">
                    @endif
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Grupo preferido</label>
                    <select name="preferred_group_size" class="form-select" style="border-radius:var(--radius);">
                        <option value="3" @selected($category->preferred_group_size===3)>3 parejas</option>
                        <option value="4" @selected($category->preferred_group_size===4)>4 parejas</option>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Avanzan/grupo</label>
                    <input type="number" name="advance_per_group" value="{{ old('advance_per_group', $category->advance_per_group) }}" min="1" max="5" class="form-control" style="border-radius:var(--radius);">
                </div>
            </div>

            <div class="row g-3 mt-0" x-data="{ gf: '{{ old('group_format', $category->group_format instanceof \App\Enums\GroupFormat ? $category->group_format->value : ($category->group_format ?? 'round_robin')) }}' }">
                <div class="col-12 col-md-6">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Formato de grupos de 4</label>
                    @php
                    $gfVal = old('group_format', $category->group_format instanceof \App\Enums\GroupFormat
                    ? $category->group_format->value
                    : ($category->group_format ?? 'round_robin'));
                    @endphp
                    <select name="group_format" x-model="gf" class="form-select" style="border-radius:var(--radius);">
                        <option value="round_robin" @selected($gfVal==='round_robin' )>Round robin (todos contra todos)</option>
                        <option value="mexicano" @selected($gfVal==='mexicano' )>Mexicano (2 rondas)</option>
                    </select>
                    <div style="font-size:11px;color:var(--text-faint);margin-top:4px;">
                        Solo aplica a grupos de 4 parejas. Los grupos de 3 y 5 siempre juegan round robin.
                    </div>
                </div>
                <div class="col-12 col-md-6" x-show="gf === 'mexicano'" x-cloak>
                    <label class="form-label" style="font-size:13px;font-weight:500;">Emparejamiento ronda 2</label>
                    @php
                    $pairingVal = old('mexicano_pairing', $category->mexicano_pairing instanceof \App\Enums\MexicanoPairing
                    ? $category->mexicano_pairing->value
                    : ($category->mexicano_pairing ?? 'cross'));
                    @endphp
                    <select name="mexicano_pairing" class="form-select" style="border-radius:var(--radius);">
                        <option value="cross" @selected($pairingVal==='cross' )>Cruzado (ganador vs perdedor)</option>
                        <option value="classic" @selected($pairingVal==='classic' )>Clásico (ganadores y perdedores)</option>
                    </select>
                </div>
            </div>

            <div class="row g-3 mt-0">
                <div class="col-6 col-md-3">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Clasificados extra</label>
                    <input type="number" name="extra_qualifiers" value="{{ old('extra_qualifiers', $category->extra_qualifiers) }}" min="0" max="16" class="form-control" style="border-radius:var(--radius);">
                    <div style="font-size:12px;color:var(--text-faint);margin-top:4px;">
                        Mejores no clasificados (a través de los grupos) para completar la llave.
                    </div>
                </div>
                @php $seedVal = old('bracket_seeding', $category->bracket_seeding?->value ?? 'group'); @endphp
                <div class="col-6 col-md-4">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Siembra de la llave</label>
                    <select name="bracket_seeding" class="form-select" style="border-radius:var(--radius);">
                        <option value="group" @selected($seedVal==='group')>Por posición de grupo (A1, B2…)</option>
                        <option value="overall" @selected($seedVal==='overall')>Por tabla general</option>
                    </select>
                    <div style="font-size:12px;color:var(--text-faint);margin-top:4px;">
                        Solo para «Grupos → eliminación». «Tabla general» siembra según la tabla general; vuelve a generar la llave al terminar los grupos.
                    </div>
                </div>
            </div>

            <div class="row g-3 mt-0">
                <div class="col-4">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Cupo mín.</label>
                    <input type="number" name="min_pairs" value="{{ old('min_pairs', $category->min_pairs) }}" min="0" class="form-control" style="border-radius:var(--radius);">
                </div>
                <div class="col-4">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Cupo máx.</label>
                    <input type="number" name="max_pairs" value="{{ old('max_pairs', $category->max_pairs) }}" min="1"
                        class="form-control @error('max_pairs') is-invalid @enderror" style="border-radius:var(--radius);">
                    @error('max_pairs')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-4">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Precio (centavos)</label>
                    <input type="number" name="price_centavos" value="{{ old('price_centavos', $category->price_centavos) }}" min="0" class="form-control" style="border-radius:var(--radius);">
                </div>
            </div>

            <div class="mb-3 mt-3">
                <label class="form-label" style="font-size:13px;font-weight:500;">Grupo de WhatsApp</label>
                <input type="url" name="whatsapp_group_url" value="{{ old('whatsapp_group_url', $category->whatsapp_group_url) }}"
                    class="form-control @error('whatsapp_group_url') is-invalid @enderror" style="border-radius:var(--radius);">
                @error('whatsapp_group_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="form-check mb-3">
                <input type="checkbox" name="has_third_place" id="htp" value="1" class="form-check-input" @checked($category->has_third_place)>
                <label for="htp" class="form-check-label" style="font-size:13px;">Incluir partido por 3er lugar</label>
            </div>

            <div class="form-check mb-3">
                <input type="checkbox" name="public_hidden" id="phid" value="1" class="form-check-input" @checked($category->public_hidden)>
                <label for="phid" class="form-check-label" style="font-size:13px;">Ocultar en vistas públicas</label>
                <div style="font-size:12px;color:var(--text-faint);margin-top:2px;">
                    No aparece en el calendario público, la pantalla ni la lista de categorías. El panel de organización la sigue mostrando.
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-accent">Guardar</button>
                <a href="{{ route('categories.show', [$tournament, $category]) }}" class="btn btn-soft">Cancelar</a>
            </div>
        </form>

        <hr style="border-color:var(--border);margin:20px 0;">
        <form method="POST" action="{{ route('categories.destroy', [$tournament, $category]) }}"
            data-confirm="Se eliminará la categoría y todas sus parejas. Esta acción no se puede deshacer." data-confirm-title="Eliminar categoría" data-confirm-variant="danger" data-confirm-ok="Eliminar">
            @csrf @method('DELETE')
            <button class="btn btn-soft" style="color:var(--danger-text);"><i class="fa-solid fa-trash me-1"></i> Eliminar categoría</button>
        </form>
    </div>
</div>
@endsection
