@extends('layouts.public')

@section('title', $tournament->name)
@section('og-type', 'article')
@section('og-title', $tournament->name)
@if($tournament->description)
@section('og-description', Str::limit(strip_tags($tournament->description), 180))
@endif
@if($tournament->coverImageUrl())
@section('og-image', $tournament->coverImageUrl())
@endif

@section('content')
<div class="pub-wrap">
    @if($tournament->coverImageUrl())
    <div class="pub-cover">
        <img src="{{ $tournament->coverImageUrl() }}" alt="{{ $tournament->name }}">
    </div>
    @endif
    <div class="pub-header">
        <div class="pub-status">
            <span class="pub-status__dot pub-status__dot--{{ $tournament->isLocked() ? 'live' : 'soon' }}"></span>
            {{ $tournament->phase->label() }}
        </div>
        <h1>{{ $tournament->name }}</h1>
        @if($tournament->starts_on)
        <div class="pub-sub">
            <i class="fa-regular fa-calendar"></i>
            {{ $tournament->starts_on->translatedFormat('d M Y') }}
            @if($tournament->ends_on && !$tournament->ends_on->equalTo($tournament->starts_on))
            – {{ $tournament->ends_on->translatedFormat('d M Y') }}
            @endif
        </div>
        @endif
        @if($tournament->description)
        <p class="pub-desc">{{ $tournament->description }}</p>
        @endif
    </div>

    @if(!empty($scheduleDelay) && $scheduleDelay > 0)
    <div class="pub-delay">
        <i class="fa-solid fa-hourglass-half"></i>
        El torneo lleva aproximadamente <strong>{{ $scheduleDelay }} min</strong> de retraso. Los horarios pueden ajustarse.
    </div>
    @endif

    @include('public._ads')

    <div class="pub-actions row g-2">
        <div class="col-auto">

            <a href="{{ route('public.schedule', $tournament) }}" class="pub-btn pub-btn--primary">
                <i class="fa-solid fa-calendar-days"></i> Calendario
            </a>
        </div>
        <div class="col-auto">
            <a href="{{ route('public.players', $tournament) }}" class="pub-btn">
                <i class="fa-solid fa-users"></i> Jugadores
            </a>
        </div>
        @if($tournament->team_mode)
        <div class="col-auto">
            <a href="{{ route('public.teamrr.leaderboard', $tournament) }}" class="pub-btn">
                <i class="fa-solid fa-ranking-star"></i> Posiciones
            </a>
        </div>
        @endif
        <div class="col-auto">
            <button type="button" class="pub-btn"
                data-changes-url="{{ route('public.changes', $tournament) }}"
                data-changes-title="Últimos cambios">
                <i class="fa-solid fa-clock-rotate-left"></i> Cambios
            </button>
        </div>
        <div class="col-auto">

            <a href="{{ route('public.predictions.leaderboard', $tournament) }}" class="pub-btn">
                <i class="fa-solid fa-hand-sparkles"></i> Predicciones
            </a>
        </div>
        <div class="col-auto">

            <button type="button" class="pub-btn" data-share="{{ route('public.tournament', $tournament) }}" data-share-title="{{ $tournament->name }}">
                ‎ <i class="fa-solid fa-share-nodes"></i>‎
            </button>
        </div>
    </div>

    <h2 class="pub-section-title">Categorías</h2>
    @if($categories->isEmpty())
    <div class="pub-empty">Aún no hay categorías publicadas.</div>
    @else
    <div class="pub-grid">
        @foreach($categories as $category)
        <a href="{{ route('public.category', [$tournament, $category]) }}" class="pub-cat-card">
            <div class="pub-cat-card__name">{{ $category->name }}</div>
            <div class="pub-cat-card__meta">
                <span><i class="fa-solid fa-users"></i> {{ $category->pairs_count }} parejas</span>
                <span class="pub-cat-card__fmt">{{ $category->format->label() }}</span>
            </div>
            <span class="pub-cat-card__go"><i class="fa-solid fa-arrow-right"></i></span>
        </a>
        @endforeach
    </div>
    @endif

    @if($sponsors->isNotEmpty())
    <h2 class="pub-section-title" style="margin-top:32px;">Patrocinadores</h2>
    <div class="pub-sponsors">
        <div class="pub-sponsors__track" data-sponsor-carousel>
            @foreach($sponsors as $sponsor)
            @php $inner = '<img src="'.$sponsor->imageUrl().'" alt="'.e($sponsor->name).'">'; @endphp
            @if($sponsor->link_url)
            <a href="{{ $sponsor->link_url }}" target="_blank" rel="noopener" class="pub-sponsor @if($sponsor->original_logo)is-original @endif">{!! $inner !!}</a>
            @else
            <div class="pub-sponsor @if($sponsor->original_logo)is-original @endif">{!! $inner !!}</div>
            @endif
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection