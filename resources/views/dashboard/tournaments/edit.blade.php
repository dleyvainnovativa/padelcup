@extends('layouts.app')

@section('title', 'Editar torneo')

@section('content')
<div class="page-head">
    <div>
        <h1>Editar torneo</h1>
        <div class="page-sub">{{ $tournament->name }}</div>
    </div>
</div>

<div class="tc-card" style="max-width:680px;">
    <div class="tc-card__body">
        <form method="POST" action="{{ route('tournaments.update', $tournament) }}"
            id="tournament-edit-form"
            enctype="multipart/form-data"
            data-scheduled-count="{{ $scheduledCount }}"
            data-orig-start="{{ \Illuminate\Support\Str::of($tournament->play_start)->substr(0,5) }}"
            data-orig-end="{{ \Illuminate\Support\Str::of($tournament->play_end)->substr(0,5) }}"
            data-orig-duration="{{ $tournament->match_duration_minutes }}">
            @csrf @method('PUT')
            <div class="mb-3">
                <label class="form-label" style="font-size:13px;font-weight:500;">Nombre</label>
                <input type="text" name="name" value="{{ old('name', $tournament->name) }}" required
                    class="form-control @error('name') is-invalid @enderror" style="border-radius:var(--radius);">
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="mb-3">
                <label class="form-label" style="font-size:13px;font-weight:500;">Descripción</label>
                <textarea name="description" rows="2" class="form-control" style="border-radius:var(--radius);">{{ old('description', $tournament->description) }}</textarea>
            </div>
            <div class="mb-3">
                <label class="form-label" style="font-size:13px;font-weight:500;">Imagen del torneo</label>
                @if($tournament->coverImageUrl())
                <div class="mb-2">
                    <img src="{{ $tournament->coverImageUrl() }}" alt="Imagen actual"
                        style="max-height:120px;border-radius:var(--radius);border:1px solid var(--border);">
                </div>
                @endif
                <input type="file" name="cover_image" accept="image/jpeg,image/png,image/webp"
                    class="form-control @error('cover_image') is-invalid @enderror" style="border-radius:var(--radius);">
                <div style="font-size:11px;color:var(--text-faint);margin-top:4px;">Se muestra en la página pública. JPG, PNG o WEBP, máx 4 MB.</div>
                @error('cover_image')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div class="row g-3">
                <div class="col-6">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Inicio</label>
                    <input type="date" name="starts_on" value="{{ old('starts_on', $tournament->starts_on?->toDateString()) }}" class="form-control" style="border-radius:var(--radius);">
                </div>
                <div class="col-6">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Fin</label>
                    <input type="date" name="ends_on" value="{{ old('ends_on', $tournament->ends_on?->toDateString()) }}"
                        class="form-control @error('ends_on') is-invalid @enderror" style="border-radius:var(--radius);">
                    @error('ends_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="row g-3 mt-0">
                <div class="col-6 col-md-3">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Hora inicio (juego)</label>
                    <input type="time" name="play_start" value="{{ old('play_start', \Illuminate\Support\Str::of($tournament->play_start)->substr(0,5)) }}" class="form-control" style="border-radius:var(--radius);">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Hora fin (juego)</label>
                    <input type="time" name="play_end" value="{{ old('play_end', \Illuminate\Support\Str::of($tournament->play_end)->substr(0,5)) }}" class="form-control" style="border-radius:var(--radius);">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Duración partido (min)</label>
                    <input type="number" name="match_duration_minutes" min="30" max="240" step="5" value="{{ old('match_duration_minutes', $tournament->match_duration_minutes) }}" class="form-control" style="border-radius:var(--radius);">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" style="font-size:13px;font-weight:500;">Máx. partidos/día (jugador)</label>
                    <input type="number" name="max_matches_per_day" min="1" max="10" step="1" value="{{ old('max_matches_per_day', $tournament->max_matches_per_day) }}" placeholder="2" class="form-control" style="border-radius:var(--radius);">
                </div>
            </div>
            <div class="row g-3 mt-0">
                <div class="col-12 col-md-6">
                    @php $pcv = old('public_court_visibility', $tournament->publicCourtVisibility()->value); @endphp
                    <label class="form-label" style="font-size:13px;font-weight:500;">Cancha en vistas públicas y pantalla</label>
                    <select name="public_court_visibility" class="form-select" style="border-radius:var(--radius);">
                        @foreach(\App\Enums\PublicCourtVisibility::cases() as $opt)
                        <option value="{{ $opt->value }}" @selected($pcv === $opt->value)>{{ $opt->label() }}</option>
                        @endforeach
                    </select>
                    <div style="font-size:12px;color:var(--text-faint);margin-top:6px;">
                        Controla cuánto se muestra de la cancha en el calendario público, la llave, los
                        resultados y la pantalla. El panel de organización siempre ve la cancha completa.
                    </div>
                </div>
            </div>
            <div style="font-size:12px;color:var(--text-faint);margin-top:6px;">
                El calendario usa estos valores para crear los espacios (slots) y el horario disponible de todas las canchas.
            </div>

            @php
            $playDays = $tournament->playDays();
            $dayDur = $tournament->day_durations ?? [];
            @endphp
            @if($playDays->count() > 1)
            <details class="mt-3" style="border:1px solid var(--border);border-radius:var(--radius);padding:10px 12px;">
                <summary style="cursor:pointer;font-size:13px;font-weight:600;">
                    <i class="fa-solid fa-clock me-1"></i> Duración por día (opcional)
                </summary>
                <div style="font-size:12px;color:var(--text-faint);margin:8px 0 12px;">
                    Deja vacío para usar la duración general ({{ $tournament->match_duration_minutes }} min).
                    Útil para alargar el último día (semifinales y final).
                </div>
                <div style="display:flex;flex-direction:column;gap:8px;">
                    @foreach($playDays as $d)
                    @php $ymd = $d->format('Y-m-d'); $val = $dayDur[$ymd] ?? ''; @endphp
                    <div style="display:flex;align-items:center;gap:10px;">
                        <span style="flex:0 0 150px;font-size:13px;">{{ \Illuminate\Support\Str::ucfirst($d->locale('es')->isoFormat('ddd D MMM')) }}</span>
                        <input type="number" name="day_durations[{{ $ymd }}]" min="30" max="240" step="5"
                            value="{{ old('day_durations.'.$ymd, $val) }}"
                            placeholder="{{ $tournament->match_duration_minutes }}"
                            class="form-control form-control-sm" style="width:110px;border-radius:var(--radius);">
                        <span style="font-size:12px;color:var(--text-faint);">min</span>
                    </div>
                    @endforeach
                </div>
            </details>
            @endif

            @php $dayHours = $tournament->day_hours ?? []; @endphp
            @if($playDays->count() >= 1)
            <details class="mt-3" style="border:1px solid var(--border);border-radius:var(--radius);padding:10px 12px;">
                <summary style="cursor:pointer;font-size:13px;font-weight:600;">
                    <i class="fa-solid fa-business-time me-1"></i> Horario por día (opcional)
                </summary>
                <div style="font-size:12px;color:var(--text-faint);margin:8px 0 12px;">
                    Deja vacío para usar el horario general ({{ \Illuminate\Support\Str::of($tournament->play_start)->substr(0,5) }}–{{ \Illuminate\Support\Str::of($tournament->play_end)->substr(0,5) }}).
                    Útil cuando algunos días solo hay canchas por la tarde/noche.
                </div>
                <div style="display:flex;flex-direction:column;gap:8px;">
                    @foreach($playDays as $d)
                    @php
                    $ymd = $d->format('Y-m-d');
                    $hStart = $dayHours[$ymd]['start'] ?? '';
                    $hEnd = $dayHours[$ymd]['end'] ?? '';
                    $gStart = \Illuminate\Support\Str::of($tournament->play_start)->substr(0,5);
                    $gEnd = \Illuminate\Support\Str::of($tournament->play_end)->substr(0,5);
                    @endphp
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <span style="flex:0 0 150px;font-size:13px;">{{ \Illuminate\Support\Str::ucfirst($d->locale('es')->isoFormat('ddd D MMM')) }}</span>
                        <input type="time" name="day_hours[{{ $ymd }}][start]"
                            value="{{ old('day_hours.'.$ymd.'.start', $hStart) }}"
                            class="form-control form-control-sm" style="width:120px;border-radius:var(--radius);"
                            title="Inicio (por defecto {{ $gStart }})">
                        <span style="font-size:12px;color:var(--text-faint);">a</span>
                        <input type="time" name="day_hours[{{ $ymd }}][end]"
                            value="{{ old('day_hours.'.$ymd.'.end', $hEnd) }}"
                            class="form-control form-control-sm" style="width:120px;border-radius:var(--radius);"
                            title="Fin (por defecto {{ $gEnd }})">
                    </div>
                    @endforeach
                </div>
                <div style="font-size:11px;color:var(--text-faint);margin-top:8px;">
                    Ambos campos deben llenarse para aplicar el horario de un día; si dejas uno vacío, ese día usa el horario general.
                </div>
            </details>
            @endif


            @php
            $tbAll = \App\Support\TiebreakCriteria::CRITERIA;
            $tbActive = \App\Support\TiebreakCriteria::sanitize(old('tiebreak_order', $tournament->tiebreak_order));
            // Inactive = valid criteria not in the active list (e.g. H2H removed).
            $tbInactive = array_values(array_diff(\App\Support\TiebreakCriteria::keys(), $tbActive));
            @endphp
            <details class="mt-3" style="border:1px solid var(--border);border-radius:var(--radius);padding:10px 12px;"
                x-data="tiebreakOrder({
                    active: {{ \Illuminate\Support\Js::from($tbActive) }},
                    inactive: {{ \Illuminate\Support\Js::from($tbInactive) }},
                    labels: {{ \Illuminate\Support\Js::from(collect($tbAll)->mapWithKeys(fn($v,$k)=>[$k=>$v['label']])) }}
                })">
                <summary style="cursor:pointer;font-size:13px;font-weight:600;">
                    <i class="fa-solid fa-arrow-down-1-9 me-1"></i> Orden de desempate (opcional)
                </summary>
                <div style="font-size:12px;color:var(--text-faint);margin:8px 0 12px;">
                    Arrastra para reordenar los criterios de desempate en la fase de grupos. El primero manda; si hay empate, se pasa al siguiente. Puedes quitar criterios (por ejemplo, enfrentamiento directo) o volver a agregarlos.
                </div>

                {{-- Active, ordered list --}}
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--text-faint);margin-bottom:6px;">Activos (en orden)</div>
                <ul style="list-style:none;margin:0 0 12px;padding:0;display:flex;flex-direction:column;gap:6px;">
                    <template x-for="(key, idx) in active" :key="key">
                        <li draggable="true"
                            @dragstart="dragStart(idx)" @dragover.prevent @drop="drop(idx)"
                            style="display:flex;align-items:center;gap:10px;padding:8px 10px;border:1px solid var(--border);border-radius:var(--radius);background:var(--surface);cursor:grab;">
                            <i class="fa-solid fa-grip-vertical" style="color:var(--text-faint);"></i>
                            <span style="flex:0 0 22px;font-weight:700;color:var(--accent);" x-text="idx + 1"></span>
                            <span style="flex:1;font-size:13px;" x-text="labels[key]"></span>
                            <button type="button" @click="remove(idx)" class="btn btn-soft btn-sm" title="Quitar">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                            <input type="hidden" name="tiebreak_order[]" :value="key">
                        </li>
                    </template>
                </ul>

                {{-- Inactive / removable pool --}}
                <template x-if="inactive.length">
                    <div>
                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--text-faint);margin-bottom:6px;">Disponibles</div>
                        <div style="display:flex;flex-wrap:wrap;gap:6px;">
                            <template x-for="key in inactive" :key="key">
                                <button type="button" @click="add(key)"
                                    style="display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;border:1px dashed var(--border);background:var(--surface);font-size:12px;font-weight:600;cursor:pointer;">
                                    <i class="fa-solid fa-plus" style="color:var(--accent);"></i>
                                    <span class="order-text" x-text="labels[key]"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>

                <div style="font-size:11px;color:var(--text-faint);margin-top:10px;">
                    Predeterminado: Partidos ganados → Enfrentamiento directo → Sets ganados → Games ganados.
                </div>
            </details>

            @include("dashboard.tournaments.partials.ranking-systems-select")

            <div class="form-check mt-3">
                <input type="checkbox" name="is_listed" id="is_listed" value="1" class="form-check-input" @checked(old('is_listed', $tournament->is_listed))>
                <label for="is_listed" class="form-check-label" style="font-size:13px;">
                    Mostrar en el directorio público de torneos
                    <span style="display:block;font-size:12px;color:var(--text-faint);">Cualquier persona podrá encontrar e inscribirse a este torneo.</span>
                </label>
            </div>

            <label style="display:flex;align-items:center;gap:8px;font-size:13px;">
                <input type="checkbox" name="hide_global_ads" value="1"
                    @checked(old('hide_global_ads', $tournament->hide_global_ads ?? false))>
                Ocultar anuncios globales en este torneo
            </label>

            <div class="form-check mt-3">
                <input type="hidden" name="team_mode" value="0">
                <input type="checkbox" name="team_mode" id="team_mode" value="1" class="form-check-input" @checked(old('team_mode', $tournament->team_mode))>
                <label for="team_mode" class="form-check-label" style="font-size:13px;">
                    Modo por equipos (round-robin por equipos)
                    <span style="display:block;font-size:12px;color:var(--text-faint);">Habilita la gestión de Equipos y el formato “Round-robin por equipos” en las categorías.</span>
                </label>
            </div>

            <div class="form-check mt-3" @if(!old('team_mode', $tournament->team_mode)) style="opacity:.6" @endif>
                <input type="hidden" name="team_points_from_windows" value="0">
                <input type="checkbox" name="team_points_from_windows" id="team_points_from_windows" value="1" class="form-check-input" @checked(old('team_points_from_windows', $tournament->team_points_from_windows))>
                <label for="team_points_from_windows" class="form-check-label" style="font-size:13px;">
                    Puntos por horario (en vez del valor de la entrada)
                    <span style="display:block;font-size:12px;color:var(--text-faint);">Solo modo por equipos. Si se activa, el valor en puntos de cada partido se toma de las ventanas de horario (Puntos) según cuándo se juega, en vez del valor fijo de su entrada de puntos. La cantidad de partidos siempre viene del esquema de la categoría.</span>
                </label>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-4">
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-accent">Guardar</button>
                    <a href="{{ route('tournaments.show', $tournament) }}" class="btn btn-soft">Cancelar</a>
                </div>
            </div>
        </form>

        <hr style="border-color:var(--border);margin:20px 0;">
        <form method="POST" action="{{ route('tournaments.destroy', $tournament) }}"
            data-confirm="Se eliminará el torneo y todo su contenido (categorías, parejas, partidos). Esta acción no se puede deshacer." data-confirm-title="Eliminar torneo" data-confirm-variant="danger" data-confirm-ok="Eliminar">
            @csrf @method('DELETE')
            <button class="btn btn-soft" style="color:var(--danger-text);"><i class="fa-solid fa-trash me-1"></i> Eliminar torneo</button>
        </form>
    </div>
</div>

<script>
    (function() {
        const form = document.getElementById('tournament-edit-form');
        if (!form) return;
        const scheduledCount = parseInt(form.dataset.scheduledCount || '0', 10);
        if (scheduledCount === 0) return; // nothing scheduled → no warning needed

        let confirmed = false;

        form.addEventListener('submit', async function(e) {
            if (confirmed) return; // second pass after confirmation

            const start = form.querySelector('[name="play_start"]')?.value || '';
            const end = form.querySelector('[name="play_end"]')?.value || '';
            const dur = form.querySelector('[name="match_duration_minutes"]')?.value || '';

            const changed =
                start !== form.dataset.origStart ||
                end !== form.dataset.origEnd ||
                String(dur) !== String(form.dataset.origDuration);

            if (!changed) return; // scheduling fields untouched → submit normally

            e.preventDefault();

            const proceed = await window.tcConfirm({
                title: 'Cambiar horario del torneo',
                body: 'Cambiar la duración o la ventana de juego puede sacar algunos partidos del calendario. Los que queden fuera del nuevo horario se moverán a «Sin programar» (los demás se conservan). ¿Continuar?',
                confirmText: 'Continuar',
                variant: 'accent',
            });

            if (proceed) {
                confirmed = true;
                form.submit();
            }
        });
    })();
</script>
@endsection