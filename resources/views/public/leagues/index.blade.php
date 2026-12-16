@extends('layouts.public')

@section('title', 'Ligas')

@section('content')
<div class="pp">
    <div class="pp-head">
        <div class="pp-head__inner">
            <h1>Ligas</h1>
            <p>Ligas por equipos y regiones.</p>
        </div>
    </div>
    <div class="pp-body">
        @if($leagues->isEmpty())
        <div class="pp-empty">No hay ligas publicadas por ahora.</div>
        @else
        <div class="pp-grid">
            @foreach($leagues as $l)
            <a href="{{ route('league.public.show', $l->slug) }}" class="pp-card">
                <div class="pp-card__cover">
                    @if($l->coverImageUrl())
                    <img src="{{ $l->coverImageUrl() }}" alt="{{ $l->name }}" loading="lazy">
                    @else
                    <span class="pp-card__cover-fallback"><i class="fa-solid fa-people-group"></i></span>
                    @endif
                </div>
                <div class="pp-card__body">
                    <div class="pp-card__name">{{ $l->name }}</div>
                    @if($l->region)
                    <div class="pp-card__meta"><span><i class="fa-solid fa-location-dot"></i> {{ $l->region }}</span></div>
                    @endif
                </div>
            </a>
            @endforeach
        </div>
        @endif
    </div>
</div>
@endsection
