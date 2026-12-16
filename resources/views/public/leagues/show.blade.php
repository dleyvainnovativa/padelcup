@extends('layouts.public')

@section('title', $league->name)

@section('content')
<div class="pp">
    <div class="pp-head">
        <div class="pp-head__inner">
            @if($league->coverImageUrl())
            <div class="pp-circuit__cover"><img src="{{ $league->coverImageUrl() }}" alt="{{ $league->name }}"></div>
            @endif
            @if($league->region)<div class="pp-circuit__eyebrow">{{ $league->region }}</div>@endif
            <h1>{{ $league->name }}</h1>
            @if($league->description)<p>{{ $league->description }}</p>@endif
        </div>
    </div>
    <div class="pp-body">
        @if(isset($standings) && collect($standings)->contains(fn($r) => $r['P'] > 0))
        <h2 class="pp-section-title"><i class="fa-solid fa-ranking-star"></i> Posiciones</h2>
        <div class="tc-card" style="margin-bottom:1.5rem;"><div class="tc-card__body" style="padding:0;">
            <table class="table mb-0 align-middle">
                <thead><tr>
                    <th>#</th><th>Equipo</th>
                    <th class="text-center">PJ</th><th class="text-center">G</th>
                    <th class="text-center">E</th><th class="text-center">P</th>
                    <th class="text-center">Duelos</th><th class="text-center">Pts</th>
                </tr></thead>
                <tbody>
                    @foreach($standings as $r)
                    <tr>
                        <td>{{ $r['rank'] }}</td>
                        <td><strong>{{ $r['name'] }}</strong></td>
                        <td class="text-center">{{ $r['P'] }}</td>
                        <td class="text-center">{{ $r['W'] }}</td>
                        <td class="text-center">{{ $r['D'] }}</td>
                        <td class="text-center">{{ $r['L'] }}</td>
                        <td class="text-center">{{ $r['dw'] }}-{{ $r['dl'] }}</td>
                        <td class="text-center"><strong>{{ $r['pts'] }}</strong></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div></div>
        @endif

        @if(isset($teams) && $teams->isNotEmpty())
        <h2 class="pp-section-title"><i class="fa-solid fa-people-group"></i> Equipos</h2>
        <div class="pp-grid" style="margin-bottom:1.5rem;">
            @foreach($teams as $t)
            <div class="pp-card" style="cursor:default;">
                <div class="pp-card__body">
                    <div class="pp-card__name">{{ $t->name }}</div>
                    <div class="pp-card__chips">
                        @if($t->region)<span class="pp-chip">{{ $t->region }}</span>@endif
                        <span class="pp-chip pp-chip--accent">{{ $t->players_count }} jugadores</span>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
        @endif

        <h2 class="pp-section-title"><i class="fa-solid fa-calendar-days"></i> Calendario por jornada</h2>
        @if($jornadas->isEmpty())
        <div class="pp-empty">El calendario aparecerá aquí cuando se publiquen las jornadas.</div>
        @else
        <div class="tc-card"><div class="tc-card__body" style="padding:0;">
            <table class="table mb-0 align-middle">
                <tbody>
                    @foreach($jornadas as $j)
                    <tr>
                        <td>
                            <strong>{{ $j->name }}</strong>
                            <div class="page-sub">{{ $j->starts_on?->isoFormat('D MMM') }} – {{ $j->ends_on?->isoFormat('D MMM YYYY') }}</div>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('league.public.jornada', ['league' => $league->slug, 'jornada' => $j->id]) }}" class="pp-btn pp-btn--ghost">Ver calendario</a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div></div>
        @endif
    </div>
</div>
@endsection
