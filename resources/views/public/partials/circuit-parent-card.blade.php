@php
    /** @var \App\Models\Circuit $c */
    $def = $c->defaultSeason();
    $count = $c->seasons->where('is_active', true)->count();
@endphp
<a href="{{ route('public.circuits.circuit', $c->slug) }}" class="pp-card">
    <div class="pp-card__cover">
        @if($c->coverImageUrl())
        <img src="{{ $c->coverImageUrl() }}" alt="{{ $c->name }}" loading="lazy">
        @else
        <span class="pp-card__cover-fallback"><i class="fa-solid fa-trophy"></i></span>
        @endif
    </div>
    <div class="pp-card__body">
        <div class="pp-card__name">{{ $c->name }}</div>
        <div class="pp-card__chips">
            <span class="pp-chip pp-chip--accent">
                {{ $count }} {{ $count === 1 ? 'temporada' : 'temporadas' }}
            </span>
            @if($def && $def->season_label)
            <span class="pp-chip">Actual: {{ $def->season_label }}</span>
            @endif
        </div>
        <div class="pp-card__meta">
            @if($c->owner_label)
            <span><i class="fa-solid fa-shield-halved"></i> {{ $c->owner_label }}</span>
            @endif
        </div>
    </div>
</a>
