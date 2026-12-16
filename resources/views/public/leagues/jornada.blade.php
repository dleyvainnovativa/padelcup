@extends('layouts.public')

@section('title', $jornada->name . ' · ' . $league->name)

@section('content')
<div class="pp">
    <div class="pp-head">
        <div class="pp-head__inner">
            <div class="pp-circuit__eyebrow">{{ $league->name }}</div>
            <h1>{{ $jornada->name }}</h1>
            <p>{{ $jornada->starts_on?->isoFormat('D MMM') }} – {{ $jornada->ends_on?->isoFormat('D MMM YYYY') }}</p>
            <a href="{{ route('league.public.show', $league->slug) }}" class="pp-btn pp-btn--ghost"><i class="fa-solid fa-arrow-left me-1"></i> Volver</a>
        </div>
    </div>

    <div class="pp-body">
        @if($matchups->isEmpty())
        <div class="pp-empty">No hay duelos programados en esta jornada.</div>
        @else
        @foreach($matchups as $day => $dayMatchups)
        <h2 class="pp-section-title">{{ \Illuminate\Support\Carbon::parse($day)->isoFormat('dddd D [de] MMMM') }}</h2>
        <div class="tc-card" style="margin-bottom:1.5rem;"><div class="tc-card__body" style="padding:0;">
            <table class="table mb-0 align-middle">
                <thead><tr><th>Hora</th><th>Cancha</th><th>Duelo</th><th>Categoría</th></tr></thead>
                <tbody>
                    @foreach($dayMatchups as $m)
                    <tr>
                        <td>{{ $m->startLabel() }}</td>
                        <td>{{ $m->court ? 'Cancha ' . $m->court : '—' }}</td>
                        <td>
                            <div><strong>{{ $m->fixture->homeTeam->name ?? '' }}</strong>: {{ $m->homePair?->name() }}</div>
                            <div style="color:var(--text-muted);">vs</div>
                            <div><strong>{{ $m->fixture->awayTeam->name ?? '' }}</strong>: {{ $m->awayPair?->name() }}</div>
                        </td>
                        <td>
                            @if($m->category_label)<span class="pp-chip">{{ $m->category_label }}</span>@endif
                            @if($m->hasResult())<div style="margin-top:.25rem;font-weight:600;">{{ $m->scoreLabel() }}</div>@endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div></div>
        @endforeach
        @endif
    </div>
</div>
@endsection
