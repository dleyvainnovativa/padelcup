{{--
    Shared ranking-system form fields (name, owner, stacking, active, points).
    Included by create + edit. Expects:
      $achievements  — RankingAchievement[] (order = display order)
      $schedule      — [achievement_key => points]
      $system        — RankingSystem|null (edit vs create)
--}}
@php $system = $system ?? null; @endphp

<div class="tc-card mb-3">
    <div class="tc-card__head"><h3><i class="fa-solid fa-sliders me-1"></i> Datos del sistema</h3></div>
    <div class="tc-card__body">
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label class="form-label" style="font-size:13px;font-weight:600;">Nombre</label>
                <input type="text" name="name" required maxlength="120"
                    value="{{ old('name', $system->name ?? '') }}"
                    class="form-control" style="border-radius:var(--radius);"
                    placeholder="Ej. Ranking AVP 2026">
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" style="font-size:13px;font-weight:600;">Asociación / dueño <span style="color:var(--text-faint);font-weight:400;">(opcional)</span></label>
                <input type="text" name="owner_label" maxlength="80"
                    value="{{ old('owner_label', $system->owner_label ?? '') }}"
                    class="form-control" style="border-radius:var(--radius);"
                    placeholder="Ej. AVP">
            </div>

            <div class="col-12">
                <label class="form-label" style="font-size:13px;font-weight:600;">Imagen de portada <span style="color:var(--text-faint);font-weight:400;">(opcional)</span></label>
                @if(!empty($system) && $system->coverImageUrl())
                    <div style="margin-bottom:8px;">
                        <img src="{{ $system->coverImageUrl() }}" alt="" style="max-height:120px;border-radius:var(--radius);border:1px solid var(--border);">
                    </div>
                @endif
                <input type="file" name="cover_image" accept="image/*"
                    class="form-control" style="border-radius:var(--radius);">
                <div style="font-size:11px;color:var(--text-faint);margin-top:4px;">
                    Se muestra en la página pública del ranking (circuito). JPG o PNG, máx. 4 MB.
                </div>
                @error('cover_image')<div style="font-size:12px;color:var(--danger-text,#c8362b);margin-top:4px;">{{ $message }}</div>@enderror
            </div>

            <div class="col-12 col-md-6">
                <label class="form-label" style="font-size:13px;font-weight:600;">Acumulación de puntos</label>
                <select name="stacking" class="form-control" style="border-radius:var(--radius);">
                    @php $stk = old('stacking', $system->stacking ?? 'cumulative'); @endphp
                    <option value="cumulative" @selected($stk==='cumulative')>Acumulativa (suma cada fase alcanzada)</option>
                    <option value="best_only" @selected($stk==='best_only')>Solo el mejor logro</option>
                </select>
                <div style="font-size:11px;color:var(--text-faint);margin-top:4px;">
                    Acumulativa: un campeón suma grupo + cada ronda + finalista + campeón. Solo el mejor: únicamente su logro más alto.
                </div>
            </div>
            <div class="col-12 col-md-6 d-flex align-items-end">
                <label class="d-flex align-items-center gap-2" style="font-size:13px;font-weight:500;cursor:pointer;">
                    <input type="checkbox" name="is_active" value="1"
                        @checked(old('is_active', $system->is_active ?? true))>
                    Activo
                </label>
            </div>

            @if(auth()->user()?->isAdmin())
            {{-- Admin only: a global/association ranking fed by tournaments from
                 any manager, invisible to managers, merged by name across them. --}}
            <div class="col-12">
                <label class="d-flex align-items-start gap-2"
                    style="font-size:13px;font-weight:500;cursor:pointer;padding:12px;border:1px solid var(--border);border-radius:var(--radius);">
                    <input type="checkbox" name="admin_managed" value="1" style="margin-top:3px;"
                        @checked(old('admin_managed', $system->admin_managed ?? false))>
                    <span>
                        <strong><i class="fa-solid fa-globe me-1"></i> Ranking global (gestionado por admin)</strong><br>
                        <span style="font-weight:400;color:var(--text-muted);">
                            Puede incluir torneos de <strong>cualquier manager</strong>. Solo los administradores lo ven y lo editan;
                            los managers no pueden verlo ni modificarlo. Los jugadores se fusionan por nombre entre managers.
                        </span>
                    </span>
                </label>
            </div>
            @endif
        </div>
    </div>
</div>

<div class="tc-card mb-3">
    <div class="tc-card__head"><h3><i class="fa-solid fa-list-ol me-1"></i> Puntos por logro</h3></div>
    <div class="tc-card__body">
        <p style="font-size:13px;color:var(--text-muted);margin-bottom:14px;">
            Puntos que gana <strong>cada jugador</strong> de la pareja al alcanzar cada logro. Deja en 0 los que no apliquen.
            Los logros de eliminación solo se otorgan si la categoría realmente tuvo esa ronda.
        </p>

        <div class="rk-points-grid">
            @foreach($achievements as $a)
            <div class="rk-points-row">
                <label class="rk-points-row__label" for="pts_{{ $a->value }}">{{ $a->label() }}</label>
                <input type="number" min="0" max="100000" id="pts_{{ $a->value }}"
                    name="points[{{ $a->value }}]"
                    value="{{ old('points.'.$a->value, $schedule[$a->value] ?? 0) }}"
                    class="form-control rk-points-row__input">
            </div>
            @endforeach
        </div>
    </div>
</div>
