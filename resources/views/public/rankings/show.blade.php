@extends('layouts.public')

@section('title', $system->name)

@section('content')
<div class="pub-rank" data-ranking-filter>

    @if($system->coverImageUrl())
    <div class="pub-rank__cover">
        <img src="{{ $system->coverImageUrl() }}" alt="{{ $system->name }}">
    </div>
    @endif

    <div class="pub-rank__head">
        <div class="pub-rank__eyebrow">Ranking
            @if($system->owner_label) · {{ $system->owner_label }}
            @endif
        </div>
        <h1 class="pub-rank__title">{{ $system->name }}</h1>
        <div class="pub-rank__sub">
            @if($activeTourLabel){{ $activeTourLabel }}@else Puntos acumulados de todos los torneos @endif
            <span class="pub-rank__sub-cat" data-ranking-scope-label>@if(($activeLabel ?? 'General') !== 'General') · {{ $activeLabel }}@endif</span>
        </div>
    </div>

    {{-- Tournament selector stays server-side (reloads to rebuild category boards). --}}
    @include('dashboard.rankings.partials.filter-bar', ['routeName' => 'public.rankings.show', 'hideCategories' => true])

    {{-- Category chips: real ?cat= links (work with JS off), upgraded to instant
         board-switching by rankingFilter.js. --}}
    @if(count($boards) > 1)
    <div class="pub-rank__cats rk-cats" data-ranking-cats>
        @foreach($boards as $b)
        <a href="{{ route('public.rankings.show', [$system, 'tournament' => $activeTour, 'cat' => $b['cat']]) }}"
            class="rk-cat {{ $b['cat'] === ($activeCat ?? 'all') ? 'is-active' : '' }}"
            data-cat-filter="{{ $b['cat'] }}"
            data-cat-label="{{ $b['label'] }}">{{ $b['label'] }}</a>
        @endforeach
        <a href="{{ route('public.rankings.show', [$system, 'view' => 'summary']) }}" class="rk-cat rk-cat--summary">
            <i class="fa-solid fa-layer-group"></i> Resumen
        </a>
    </div>
    @endif

    {{-- Name search (accent-insensitive). Hidden until JS enables it. --}}
    <div class="pub-rank__search" data-ranking-search-wrap hidden>
        <i class="fa-solid fa-magnifying-glass pub-rank__search-icon" aria-hidden="true"></i>
        <input type="search" class="pub-rank__search-input" data-ranking-search
            placeholder="Buscar jugador…" autocomplete="off" spellcheck="false" aria-label="Buscar jugador">
        <button type="button" class="pub-rank__search-clear" data-ranking-search-clear hidden aria-label="Limpiar búsqueda">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    {{-- One board per category (General first). Only the active one is visible;
         JS toggles the rest instantly. --}}
    @foreach($boards as $b)
    <div class="pub-rank__board" data-cat-board="{{ $b['cat'] }}" @if($b['cat'] !== ($activeCat ?? 'all')) hidden @endif>
        @if($b['board']->isEmpty())
        <div class="pub-rank__empty">Esta tabla todavía no tiene puntos.</div>
        @else
        <div class="pub-rank__list">
            @foreach($b['board'] as $row)
            <a href="{{ route('public.rankings.player', [$system, $row['key'], 'cat' => $b['cat']]) }}"
                class="pub-rank__row {{ $row['rank'] <= 3 ? 'pub-rank__row--podium' : '' }}">
                <div class="pub-rank__pos">
                    @if($row['rank'] === 1) 🥇
                    @elseif($row['rank'] === 2) 🥈
                    @elseif($row['rank'] === 3) 🥉
                    @else <span class="pub-rank__num">{{ $row['rank'] }}</span>
                    @endif
                </div>
                <div class="pub-rank__name">{{ $row['name'] }}</div>
                <div class="pub-rank__pts">{{ number_format($row['points']) }}<span class="pub-rank__pts-label">pts</span></div>
            </a>
            @endforeach
        </div>
        <div class="pub-rank__noresults" data-ranking-noresults hidden>
            No se encontró ningún jugador con ese nombre.
        </div>
        @endif
    </div>
    @endforeach

</div>
@endsection
