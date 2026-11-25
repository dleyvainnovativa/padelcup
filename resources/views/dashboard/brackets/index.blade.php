@extends('layouts.app')

@section('title', 'Llave')

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Torneos', 'url' => route('tournaments.index')],
        ['label' => $tournament->name, 'url' => route('tournaments.show', $tournament)],
        ['label' => $category->name, 'url' => route('categories.show', [$tournament, $category])],
        ['label' => 'Llave'],
    ]" />
<div class="page-head">
    <div>
        <h1>Llave · {{ $category->name }}</h1>
        <div class="page-sub">{{ $tournament->name }}</div>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <a href="{{ route('results.index', [$tournament, $category]) }}" class="btn btn-soft">
            <i class="fa-solid fa-flag-checkered me-1"></i> Resultados
        </a>
        @unless($matches->isEmpty())
        {{-- One-page bracket PDF. Main button = auto layout (mirror for big draws,
             linear for small); the split picks a layout explicitly. --}}
        <div class="btn-group">
            <a href="{{ route('draw.bracket.pdf', [$tournament, $category]) }}" class="btn btn-soft" target="_blank" rel="noopener">
                <i class="fa-solid fa-file-pdf me-1"></i> PDF llave
            </a>
            <button type="button" class="btn btn-soft dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false"><span class="visually-hidden">Opciones</span></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('draw.bracket.pdf', [$tournament, $category, 'layout' => 'mirror']) }}" target="_blank" rel="noopener">Lado a lado</a></li>
                <li><a class="dropdown-item" href="{{ route('draw.bracket.pdf', [$tournament, $category, 'layout' => 'linear']) }}" target="_blank" rel="noopener">Lineal</a></li>
            </ul>
        </div>
        @endunless
        {{-- Editing positions stays available even when locked, so the manager
             can fix a bad draw (e.g. same-group first-round clash). It only
             moves UNPLAYED slots, so it can't disturb recorded results.
             Not shown for overall-table seeding: there the positions (1º, 2º…)
             are derived from the table, so manual swaps don't apply. --}}
        @unless($category->usesOverallSeeding())
        <button type="button" class="btn btn-soft" data-swap-toggle><i class="fa-solid fa-arrows-up-down-left-right me-1"></i> Editar posiciones</button>
        @endunless
        @unless($tournament->isLocked())
        <form method="POST" action="{{ route('draw.bracket.build', [$tournament, $category]) }}"
            data-confirm="Se reemplazará la llave actual por una nueva. ¿Continuar?" data-confirm-title="Regenerar llave" data-confirm-ok="Regenerar">
            @csrf
            <button class="btn btn-soft"><i class="fa-solid fa-rotate me-1"></i> Regenerar llave</button>
        </form>
        @endunless
    </div>
</div>

@include('dashboard.partials.flash')
@if($errors->any())
<div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:var(--danger-soft);color:var(--danger-text);">
    @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
</div>
@endif

@if(! empty($separation))
<div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:var(--brand-soft, var(--accent-soft));color:var(--text);border:1px solid var(--border);">
    <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
        <div>
            <i class="fa-solid fa-wand-magic-sparkles me-1"></i>
            <strong>Llave ajustada automáticamente</strong> para evitar enfrentamientos del mismo grupo antes de 3.ª ronda:
            {{ $separation['fixed'] }} {{ $separation['fixed'] === 1 ? 'cruce evitado' : 'cruces evitados' }}.
            @if($separation['residual'] > 0)
                <span style="color:var(--danger-text);">{{ $separation['residual'] }} no {{ $separation['residual'] === 1 ? 'pudo' : 'pudieron' }} evitarse (no caben en el tamaño de la llave).</span>
            @endif
            <div style="color:var(--text-muted);margin-top:2px;">Puedes revertir o reacomodar con «Editar posiciones».</div>
        </div>
        <button type="button" class="btn btn-soft btn-sm" data-bs-toggle="collapse" data-bs-target="#sepCompare" aria-expanded="false">
            Ver comparación
        </button>
    </div>
    <div class="collapse mt-2" id="sepCompare">
        <table class="table table-sm mb-0" style="font-size:12px;">
            <thead>
                <tr>
                    <th style="width:2.5rem;">#</th>
                    <th>Llave original (propuesta)</th>
                    <th>Llave aplicada (corregida)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($separation['rows'] as $row)
                <tr>
                    <td style="color:var(--text-faint);">{{ $row['slot'] + 1 }}</td>
                    <td @if($row['orig']['collision']) style="background:var(--danger-soft);" title="Mismo grupo" @endif>
                        {{ $row['orig']['a'] }}@if($row['orig']['ga']) <span class="text-muted">({{ $row['orig']['ga'] }})</span>@endif
                        <span class="text-muted">vs</span>
                        {{ $row['orig']['b'] }}@if($row['orig']['gb']) <span class="text-muted">({{ $row['orig']['gb'] }})</span>@endif
                        @if($row['orig']['collision'])<i class="fa-solid fa-triangle-exclamation ms-1" style="color:var(--danger-text);"></i>@endif
                    </td>
                    <td>
                        {{ $row['corr']['a'] }}@if($row['corr']['ga']) <span class="text-muted">({{ $row['corr']['ga'] }})</span>@endif
                        <span class="text-muted">vs</span>
                        {{ $row['corr']['b'] }}@if($row['corr']['gb']) <span class="text-muted">({{ $row['corr']['gb'] }})</span>@endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@if($matches->isEmpty())
<div class="tc-card">
    <div class="tc-card__body" style="color:var(--text-muted);">
        Aún no hay llave generada.
    </div>
</div>
@else
<div style="overflow-x:auto;" data-bracket-board data-swap-url="{{ route('draw.bracket.swap', [$tournament, $category]) }}">
    <div style="display:flex;gap:24px;min-width:max-content;padding-bottom:12px;">
        @foreach($matches as $round => $roundMatches)
        <div style="display:flex;flex-direction:column;gap:14px;justify-content:space-around;min-width:220px;">
            <div style="font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--text-faint);font-weight:600;">
                @php
                $label = $roundMatches->first()->bracketRoundName();
                @endphp
                {{ $label }}
            </div>
            @foreach($roundMatches as $m)
            @php
            $status = $m->scheduleStatus();
            $ready = $m->isReadyForResult();
            // Allow moving positions on ANY round, as long as the match isn't
            // played yet (a played match's result must not be disturbed). This
            // lets the manager fix a bad draw — e.g. an extra qualifier drawn
            // against their own group's winner — even after the tournament locks.
            // A bye is stored as a confirmed walkover (status 'played') but isn't
            // really played — let the manager move it too; only genuine results
            // stay locked.
            $isBye = $status === 'played' && $m->result_type?->value === 'walkover' && $m->incident_note === 'Bye';
            $swappable = (! $category->usesOverallSeeding()) && ($status !== 'played' || $isBye);
            // For a bye, only its FILLED side is selectable — the empty "Por
            // definir" side must not be (matches the backend occupied-sides guard).
            $swapA = $swappable && (! $isBye || $m->pair_a_id || $m->seed_label_a);
            $swapB = $swappable && (! $isBye || $m->pair_b_id || $m->seed_label_b);
            @endphp
            <div class="sched-match is-{{ $status }} {{ $ready ? 'is-tappable' : '' }}"
                @if($ready)
                data-bracket-match="{{ $m->id }}"
                data-ctx="{{ $m->bracketRoundName() }}"
                data-a="{{ $m->sideLabel('a') }}"
                data-b="{{ $m->sideLabel('b') }}"
                data-status="{{ $status }}"
                data-sets='@json($m->sets ?? [])'
                data-confirm-url="{{ route('results.confirm', [$tournament, $category, $m]) }}"
                data-edit-url="{{ route('results.edit', [$tournament, $category, $m]) }}"
                data-clear-url="{{ route('results.clear', [$tournament, $category, $m]) }}"
                @endif>
                <div class="bmatch-side {{ $m->winner_pair_id === $m->pair_a_id && $m->pair_a_id ? '' : 'is-dim' }}"
                    @if($swapA) data-swap-slot data-swap-match="{{ $m->id }}" data-swap-side="a" @endif>{{ $m->sideLabel('a') }}@php $gtA = $m->groupTagFor('a', $groupTags ?? []); @endphp @if($gtA)<span class="bmatch-grp">Grupo {{ $gtA }}</span>@endif@php $ghA = $m->ghostFor('a', $ghostQualifiers ?? []); @endphp @if($ghA)<span class="bmatch-ghost" title="Posible clasificado (grupo terminado)">{{ $ghA }}</span>@endif</div>
                <div style="font-size:10px;color:var(--text-faint);">vs</div>
                <div class="bmatch-side {{ $m->winner_pair_id === $m->pair_b_id && $m->pair_b_id ? '' : 'is-dim' }}"
                    @if($swapB) data-swap-slot data-swap-match="{{ $m->id }}" data-swap-side="b" @endif>{{ $m->sideLabel('b') }}@php $gtB = $m->groupTagFor('b', $groupTags ?? []); @endphp @if($gtB)<span class="bmatch-grp">Grupo {{ $gtB }}</span>@endif@php $ghB = $m->ghostFor('b', $ghostQualifiers ?? []); @endphp @if($ghB)<span class="bmatch-ghost" title="Posible clasificado (grupo terminado)">{{ $ghB }}</span>@endif</div>
                @if($status === 'played' && $m->sets)
                <div class="sched-match__scores">
                    @foreach($m->sets as $s)
                    <span class="sched-score-badge">{{ $s[0] }}-{{ $s[1] }}</span>
                    @endforeach
                </div>
                @endif
            </div>
            @endforeach
        </div>
        @endforeach
    </div>
</div>
@endif
@endsection