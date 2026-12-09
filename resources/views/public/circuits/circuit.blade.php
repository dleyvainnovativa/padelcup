@extends('layouts.public')

@section('title', $circuit->name . ' · ' . ($current->season_label ?? ''))

@section('content')
<div class="pp">
    <div class="pp-head pp-head--circuit">
        <div class="pp-head__inner">
            @php $cover = $circuit->coverImageUrl() ?? $current->coverImageUrl(); @endphp
            @if($cover)
            <div class="pp-circuit__cover">
                <img src="{{ $cover }}" alt="{{ $circuit->name }}">
            </div>
            @endif
            <div class="pp-circuit__eyebrow">Circuito @if($circuit->owner_label) · {{ $circuit->owner_label }}@endif</div>
            <h1>{{ $circuit->name }}</h1>

            {{-- Season switcher (reuses pp-btn styles; no extra CSS) --}}
            @if($seasons->count() > 1)
            <div style="display:flex; flex-wrap:wrap; gap:.5rem; margin:.75rem 0;" role="tablist" aria-label="Temporadas">
                @foreach($seasons as $s)
                <a href="{{ route('public.circuits.circuit', ['circuit' => $circuit->slug, 'temporada' => $s->id]) }}"
                   class="pp-btn {{ $s->id === $current->id ? 'pp-btn--primary' : 'pp-btn--ghost' }}"
                   @if($s->id === $current->id) aria-current="true" @endif>
                    {{ $s->season_label ?? $s->name }}
                </a>
                @endforeach
            </div>
            @elseif($current->season_label)
            <div class="pp-circuit__eyebrow">Temporada {{ $current->season_label }}</div>
            @endif

            <div class="pp-circuit__actions">
                <a href="{{ route('public.rankings.show', $current) }}" class="pp-btn pp-btn--primary">
                    <i class="fa-solid fa-ranking-star"></i> Ver ranking
                    @if($current->season_label) {{ $current->season_label }}@endif
                </a>
            </div>
        </div>
    </div>

    <div class="pp-body">
        @include('public.circuits.partials.season-info', ['system' => $current])

        @if($active->isEmpty() && $past->isEmpty() && ! $current->hasPublicInfo())
        <div class="pp-empty">Esta temporada todavía no tiene torneos ni información publicada.</div>
        @endif

        @if($active->isNotEmpty())
        <h2 class="pp-section-title"><i class="fa-solid fa-bolt"></i> En curso y próximos</h2>
        <div class="pp-grid">
            @foreach($active as $t)
            @include('public.partials.tournament-card', ['t' => $t, 'live' => true])
            @endforeach
        </div>
        @endif

        @if($past->isNotEmpty())
        <h2 class="pp-section-title"><i class="fa-solid fa-flag-checkered"></i> Finalizados</h2>
        <div class="pp-grid">
            @foreach($past as $t)
            @include('public.partials.tournament-card', ['t' => $t, 'live' => false])
            @endforeach
        </div>
        @endif
    </div>
</div>
@endsection
