@extends('layouts.public')

@section('title', $player->name.' · '.$tournament->name)

@section('content')
<div class="pub-wrap" data-auto-refresh="60">
    <div class="pub-crumb">
        <a href="{{ route('public.tournament', $tournament) }}"><i class="fa-solid fa-chevron-left"></i> {{ $tournament->name }}</a>
    </div>

    <div class="pub-player-head">
        <div class="pub-player-avatar">{{ \Illuminate\Support\Str::of($player->name)->explode(' ')->map(fn($w) => mb_substr($w,0,1))->take(2)->implode('') }}</div>
        <div>
            <h1 style="margin:0;">{{ $player->name }}</h1>
            <div class="pub-sub" style="margin:4px 0 0;">
                @foreach($categories as $cat)
                <a href="{{ route('public.category', [$tournament, $cat]) }}" class="pub-chip">{{ $cat->name }}</a>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Substitution notes (Level A): show who this player replaced, or who
         replaced them. Public and truthful. --}}
    @if((!empty($subsIn) && $subsIn->count()) || (!empty($subsOut) && $subsOut->count()))
    <div class="pub-subs">
        @foreach($subsIn ?? [] as $s)
        <div class="pub-sub-note">
            <i class="fa-solid fa-right-left"></i>
            Reemplazó a <strong>{{ $s->oldPlayer?->name ?? '—' }}</strong>
            @if($s->category) en {{ $s->category->name }}@endif
            <span class="pub-sub-note__when">· {{ $s->created_at->timezone('America/Mexico_City')->translatedFormat('d M') }}</span>
        </div>
        @endforeach
        @foreach($subsOut ?? [] as $s)
        <div class="pub-sub-note pub-sub-note--out">
            <i class="fa-solid fa-right-from-bracket"></i>
            Reemplazado por
            <strong><a href="{{ route('public.player', [$tournament, $s->newPlayer]) }}">{{ $s->newPlayer?->name ?? '—' }}</a></strong>
            @if($s->category) en {{ $s->category->name }}@endif
            <span class="pub-sub-note__when">· {{ $s->created_at->timezone('America/Mexico_City')->translatedFormat('d M') }}</span>
        </div>
        @endforeach
    </div>
    @endif
    <div class="pub-stats">
        <div class="pub-stat">
            <div class="pub-stat__n">{{ $stats['played'] }}</div>
            <div class="pub-stat__l">Jugados</div>
        </div>
        <div class="pub-stat">
            <div class="pub-stat__n">{{ $stats['won'] }}</div>
            <div class="pub-stat__l">Ganados</div>
        </div>
        <div class="pub-stat">
            <div class="pub-stat__n">{{ $stats['lost'] }}</div>
            <div class="pub-stat__l">Perdidos</div>
        </div>
        <div class="pub-stat">
            <div class="pub-stat__n pub-mono">{{ $stats['setsWon'] }}-{{ $stats['setsLost'] }}</div>
            <div class="pub-stat__l">Games</div>
        </div>
    </div>

    {{-- Upcoming highlight --}}
    @if($upcoming->isNotEmpty())
    @php $next = $upcoming->first(); @endphp
    <div class="pub-next">
        <div class="pub-next__tag"><span class="pub-status__dot pub-status__dot--soon"></span> Próximo partido</div>
        <div class="pub-next__body">
            <div class="pub-next__when">
                {{ $next->starts_at->timezone('America/Mexico_City')->translatedFormat('D d M · H:i') }}
                @php $nextCourtLabel = $tournament->publicCourtLabel($next->court); @endphp
                @if($nextCourtLabel) · <i class="fa-solid fa-location-dot"></i> {{ $nextCourtLabel }}@endif
            </div>
            <div class="pub-next__match">{{ $next->sideLabel('a') }} <span class="pub-muted">vs</span> {{ $next->sideLabel('b') }}</div>
            <div class="pub-next__ctx">{{ $next->category->name }} · {{ $next->contextLabel() }}</div>
        </div>
    </div>
    @endif

    {{-- All matches --}}
    <h2 class="pub-section-title" style="margin-top:24px;">Partidos</h2>
    @if($matches->isEmpty())
    <div class="pub-empty">Sin partidos todavía.</div>
    @else
    @php $multiCat = $categories->count() > 1; @endphp
    <div @if($multiCat) x-data="{ pcat: 'all' }" @endif>
        {{-- Category tabs (only when the player is in more than one category) --}}
        @if($multiCat)
        <div class="pub-cat-tabs">
            <button class="pub-cat-tab" :class="{ 'is-active': pcat === 'all' }" @click="pcat = 'all'">Todas</button>
            @foreach($categories as $cat)
            <button class="pub-cat-tab" :class="{ 'is-active': pcat === '{{ $cat->id }}' }" @click="pcat = '{{ $cat->id }}'">{{ $cat->name }}</button>
            @endforeach
        </div>
        @endif

        <div class="pub-card">
            <div class="pub-card__body" style="padding:0;">
                @foreach($matches as $m)
                @php
                $played = $m->state->value === 'confirmed';
                $mineA = in_array($m->pair_a_id, $pairIds);
                $myPairId = $mineA ? $m->pair_a_id : $m->pair_b_id;
                $iWon = $played && $m->winner_pair_id === $myPairId;
                $iLost = $played && $m->winner_pair_id && $m->winner_pair_id !== $myPairId;
                @endphp
                <div class="pub-pmatch {{ $iWon ? 'is-win' : ($iLost ? 'is-loss' : '') }}"
                    @if($multiCat) x-show="pcat === 'all' || pcat === '{{ $m->category_id }}'" x-cloak @endif>
                    <div class="pub-pmatch__res">
                        @if($iWon)<span class="pub-pmatch__badge pub-pmatch__badge--w">G</span>
                        @elseif($iLost)<span class="pub-pmatch__badge pub-pmatch__badge--l">P</span>
                        @else<span class="pub-pmatch__badge">·</span>@endif
                    </div>
                    <div class="pub-pmatch__main">
                        <div class="pub-pmatch__pairs">
                            {{ $m->sideLabel('a') }} <span class="pub-muted">vs</span> {{ $m->sideLabel('b') }}
                        </div>
                        <div class="pub-pmatch__meta">
                            {{ $m->category->name }} · {{ $m->contextLabel() }}
                            @if($m->category?->isTeamRoundRobin())
                                @php $trrPts = $played ? $m->team_points : app(\App\Services\TeamRoundRobin\PointWindowService::class)->pointsFor($tournament, $m->starts_at); @endphp
                                @if($trrPts !== null) · <span title="Puntos de este partido" style="color:var(--accent);font-weight:700;">{{ $trrPts }} pt{{ $trrPts == 1 ? '' : 's' }}</span>@endif
                            @endif
                            @if($m->starts_at) · {{ $m->starts_at->timezone('America/Mexico_City')->translatedFormat('d M H:i') }}@endif
                            @php $mCourtLabel = $tournament->publicCourtLabel($m->court); @endphp
                            @if($mCourtLabel) · {{ $mCourtLabel }}@endif
                        </div>
                    </div>
                    <div class="pub-pmatch__score pub-mono">
                        @if($played && $m->sets)
                        @foreach($m->sets as $s){{ $s[0] }}-{{ $s[1] }}@if(!$loop->last) @endif @endforeach
                        @else
                        <span class="pub-muted">—</span>
                        @endif
                    </div>
                    @if($played)
                    @php
                    $shareData = [
                    'tournament' => $tournament->name,
                    'category' => $m->category->name,
                    'context' => $m->contextLabel(),
                    'pairA' => $m->sideLabel('a'),
                    'pairB' => $m->sideLabel('b'),
                    'sets' => $m->sets ?? [],
                    'winner' => $m->winner_pair_id === $m->pair_a_id ? 'a' : ($m->winner_pair_id === $m->pair_b_id ? 'b' : null),
                    ];
                    @endphp
                    <button type="button" class="pub-share-btn" data-share-match='@json($shareData)' title="Compartir imagen">
                        <i class="fa-solid fa-image"></i>
                    </button>
                    @endif
                </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    {{-- Posibles (R2): tu partido de R1 aún no se juega, así que podrías jugar
         en una de estas ranuras según ganes o pierdas. --}}
    @if(!empty($possibleMatches))
    <h2 class="pub-section-title" style="margin-top:24px;">
        Posibles partidos <span class="pub-poss-hint">(R2, aún por confirmar)</span>
    </h2>
    <div class="pub-card">
        <div class="pub-card__body" style="padding:0;">
            @foreach($possibleMatches as $pm)
            <div class="pub-match pub-match--poss">
                <div class="pub-match__time">
                    @if($pm['when'])
                        <i class="fa-regular fa-clock"></i> {{ $pm['when'] }}
                    @else
                        <span class="pub-muted">Sin horario</span>
                    @endif
                    @if($pm['court'])<span class="pub-match__court"><i class="fa-solid fa-location-dot"></i> {{ $pm['court'] }}</span>@endif
                </div>
                <div class="pub-match__body">
                    <div class="pub-match__pairs">
                        <span class="pub-poss-tag">posible</span>
                        vs {{ $pm['vs'] }}
                    </div>
                    <div class="pub-match__ctx">
                        {{ $pm['category'] }} · {{ $pm['round'] }} — {{ $pm['reach'] }}
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    <p class="pub-poss-note">
        <i class="fa-solid fa-circle-info"></i>
        Estas ranuras dependen del resultado de tu partido anterior; el horario puede cambiar.
    </p>
    @endif
</div>
@endsection