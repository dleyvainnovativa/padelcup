@extends('layouts.public')

@section('title', 'Portal del líder · ' . $team->name)

@push('head')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js@10.2.0/public/assets/styles/choices.min.css">
<script src="https://cdn.jsdelivr.net/npm/choices.js@10.2.0/public/assets/scripts/choices.min.js"></script>
<style>
    /* Let the dropdown escape the card instead of being clipped. */
    .trr-leader .tc-card, .trr-leader .tc-card__body { overflow: visible; }
    .trr-leader .choices { margin-bottom: 0; }
    .trr-leader .choices.is-open, .trr-leader .choices.is-open .choices__list--dropdown { z-index: 80; }
    /* Theme via app tokens so light + dark both look right. */
    .trr-leader .choices__inner {
        background: var(--surface); border: 1px solid var(--border); color: var(--text);
        min-height: 38px; padding: 4px 8px; font-size: 14px; border-radius: var(--radius, 8px);
    }
    .trr-leader .choices__list--single .choices__item,
    .trr-leader .choices__list--dropdown .choices__item { color: var(--text); }
    .trr-leader .choices__list--dropdown {
        background: var(--surface); border: 1px solid var(--border);
    }
    .trr-leader .choices__list--dropdown .choices__item--selectable.is-highlighted,
    .trr-leader .choices__list--dropdown .choices__item.is-highlighted {
        background: var(--bg-subtle); color: var(--text);
    }
    /* Search box inside the dropdown — Choices ships it light with a grey bottom
       border; retheme it so it blends in dark mode. */
    .trr-leader .choices__list--dropdown .choices__input,
    .trr-leader .choices__input {
        background: var(--bg-subtle);
        color: var(--text);
        border: 0;
        border-bottom: 1px solid var(--border);
    }
    .trr-leader .choices__list--dropdown .choices__input::placeholder { color: var(--text-muted); opacity: 1; }
    .trr-leader .choices__placeholder { color: var(--text-muted); opacity: 1; }
    .trr-leader .choices[data-type*="select-one"]::after { border-color: var(--text-muted) transparent transparent transparent; }
    .trr-leader .choices[data-type*="select-one"].is-open::after { border-color: transparent transparent var(--text-muted); }
</style>
<script>
(function () {
    function initForms() {
        // Wait until the CDN script has executed (avoids the "one side loads" race).
        if (typeof window.Choices === 'undefined') { setTimeout(initForms, 50); return; }

        document.querySelectorAll('.trr-pair-form').forEach(function (form) {
            if (form.dataset.trrInit) return;                 // guard against double-init
            var selects = form.querySelectorAll('select.trr-select');
            if (selects.length !== 2) return;
            form.dataset.trrInit = '1';

            // Full player pool (both selects start identical).
            var pool = Array.prototype.slice.call(selects[0].options)
                .filter(function (o) { return o.value !== ''; })
                .map(function (o) { return { value: o.value, label: o.textContent }; });

            var insts = [];
            Array.prototype.forEach.call(selects, function (sel) {
                insts.push(new Choices(sel, {
                    searchEnabled: true, shouldSort: false, itemSelectText: '', allowHTML: false,
                    searchPlaceholderValue: 'Buscar jugador…', noResultsText: 'Sin coincidencias',
                }));
            });

            var busy = false;
            function setPool(inst, keep, exclude) {
                var list = [{ value: '', label: '—' }];
                pool.forEach(function (o) {
                    if (o.value === exclude) return;          // hide the partner's current pick
                    list.push({ value: o.value, label: o.label });
                });
                inst.setChoices(list, 'value', 'label', true);
                if (keep) { try { inst.setChoiceByValue(keep); } catch (e) {} }
            }
            function rebuild() {
                if (busy) return; busy = true;
                var v0 = selects[0].value, v1 = selects[1].value;
                setPool(insts[0], v0, v1);
                setPool(insts[1], v1, v0);
                busy = false;
            }
            selects[0].addEventListener('change', rebuild);
            selects[1].addEventListener('change', rebuild);
        });
    }
    document.addEventListener('DOMContentLoaded', initForms);
})();
</script>
@endpush

@section('content')
<div class="pp trr-leader">
    <div class="pp-head">
        <div class="pp-head__inner">
            <div class="pp-circuit__eyebrow">
                Portal del líder · {{ $team->tournament->name }}@if($team->region) · {{ $team->region }}@endif
            </div>
            <h1>{{ $team->name }}</h1>
            <p>Arma las parejas de tu equipo en cada categoría. Los jugadores vienen del registro de la organización.</p>
        </div>
    </div>

    <div class="pp-body">
        @if(session('status'))
        <div style="margin-bottom:1rem;padding:.6rem .9rem;border-radius:var(--radius);background:var(--bg-subtle);color:var(--text);">{{ session('status') }}</div>
        @endif
        @if($errors->any())
        <div style="margin-bottom:1rem;padding:.6rem .9rem;border-radius:var(--radius);background:color-mix(in srgb, var(--danger,#e5484d) 12%, var(--surface));color:var(--text);">{{ $errors->first() }}</div>
        @endif

        @if($categories->isEmpty())
        <div class="pp-empty">
            <h2 class="h5">Aún no hay categorías por equipos</h2>
            <p style="color:var(--text-muted);">La organización todavía no configura categorías de round-robin por equipos.</p>
        </div>
        @endif

        @foreach($categories as $category)
            @php
                $catRoster = ($roster[$category->id] ?? collect())->map->player->filter()->sortBy('name')->values();
                $catPairs = $pairs[$category->id] ?? collect();
                $P = (int) ($category->trr_pairs_per_team ?? 0);
                $usedIds = $catPairs->flatMap(fn($p) => [$p->player1_id, $p->player2_id])->all();
                $available = $catRoster->whereNotIn('id', $usedIds)->values();
                $canAdd = $catPairs->count() < $P;
            @endphp
            <div class="tc-card" style="margin-bottom:1rem;"><div class="tc-card__body">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <strong>{{ $category->name }}</strong>
                    <span style="font-size:13px;color:var(--text-muted);">{{ $catPairs->count() }} / {{ $P }} parejas</span>
                </div>

                @if($catRoster->isEmpty())
                <div style="color:var(--text-muted);font-size:14px;">Sin jugadores en el roster de esta categoría todavía.</div>
                @else
                    @forelse($catPairs as $pair)
                    <div class="d-flex justify-content-between align-items-center" style="padding:.4rem 0;border-bottom:1px solid var(--border);">
                        <span>{{ $pair->player1?->name }} / {{ $pair->player2?->name }}</span>
                        <form method="POST" action="{{ route('tournament.team.pairs.remove', $pair) }}"
                              onsubmit="return confirm('¿Quitar esta pareja?');">
                            @csrf @method('DELETE')
                            <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-xmark"></i></button>
                        </form>
                    </div>
                    @empty
                    <div style="color:var(--text-muted);font-size:14px;margin-bottom:.5rem;">Aún no has armado parejas.</div>
                    @endforelse

                    @if($canAdd && $available->count() >= 2)
                    <form method="POST" action="{{ route('tournament.team.pairs.add') }}" class="row g-2 align-items-end mt-2 trr-pair-form">
                        @csrf
                        <input type="hidden" name="category_id" value="{{ $category->id }}">
                        <div class="col-5">
                            <label class="form-label" style="font-size:12px;">Jugador 1</label>
                            <select name="player1_id" class="form-select form-select-sm trr-select" required>
                                <option value="">—</option>
                                @foreach($available as $pl)<option value="{{ $pl->id }}">{{ $pl->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-5">
                            <label class="form-label" style="font-size:12px;">Jugador 2</label>
                            <select name="player2_id" class="form-select form-select-sm trr-select" required>
                                <option value="">—</option>
                                @foreach($available as $pl)<option value="{{ $pl->id }}">{{ $pl->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-2">
                            <button class="btn btn-accent btn-sm w-100"><i class="fa-solid fa-plus"></i></button>
                        </div>
                    </form>
                    @elseif(! $canAdd)
                    <div style="color:var(--text-muted);font-size:13px;margin-top:.5rem;">Ya alcanzaste el máximo de parejas ({{ $P }}).</div>
                    @elseif($available->count() < 2)
                    <div style="color:var(--text-muted);font-size:13px;margin-top:.5rem;">No quedan jugadores libres para formar otra pareja.</div>
                    @endif
                @endif
            </div></div>
        @endforeach

        <form method="POST" action="{{ route('tournament.team.exit') }}" class="mt-3">
            @csrf
            <button class="btn btn-soft btn-sm">Salir del portal</button>
        </form>
    </div>
</div>
@endsection
