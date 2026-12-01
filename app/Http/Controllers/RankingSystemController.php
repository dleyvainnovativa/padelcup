<?php

namespace App\Http\Controllers;

use App\Enums\RankingAchievement;
use App\Models\RankingSystem;
use App\Models\Tournament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ranking system CRUD + points editor.
 *
 * Two flavours:
 *   - Normal (owner-scoped): created and managed by one manager via created_by,
 *     fed only by that manager's own tournaments. Mirrors the rest of the app.
 *   - Admin-managed ("global"/association): created with admin_managed = true by
 *     an ADMIN. Invisible to managers, editable only by admins, and fed by
 *     tournaments from ANY manager (attached here, from the ranking side). The
 *     leaderboard aggregates it owner-agnostically (same name across managers =
 *     one row).
 */
class RankingSystemController extends Controller
{
    /** List the ranking systems the signed-in user may see. */
    public function index()
    {
        $user = Auth::user();

        $systems = RankingSystem::query()
            ->when(
                $user->isAdmin(),
                // Admins see every global system plus any they created.
                fn ($q) => $q->where('admin_managed', true)->orWhere('created_by', $user->id),
                // Managers see only their own, never a global one.
                fn ($q) => $q->where('created_by', $user->id)->where('admin_managed', false),
            )
            ->withCount('tournaments')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('ranking-systems.index', [
            'systems' => $systems,
        ]);
    }

    /** New-system form, pre-filled with default placeholder points. */
    public function create()
    {
        return view('ranking-systems.create', [
            'achievements' => RankingAchievement::cases(),
            'schedule'     => RankingAchievement::defaultSchedule(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $system = RankingSystem::create([
            'name'          => $data['name'],
            'owner_label'   => $data['owner_label'] ?? null,
            'scope'         => 'player',                 // fixed per current design
            // Only an admin can create a global (admin-managed) system.
            'admin_managed' => $request->user()->isAdmin() && $request->boolean('admin_managed'),
            'stacking'      => $data['stacking'],
            'points'        => $data['points'],
            'is_active'     => $request->boolean('is_active', true),
            'created_by'    => Auth::id(),
        ]);

        // Cover image upload (optional). Store on the default disk.
        if ($request->hasFile('cover_image')) {
            $disk = config('filesystems.default');
            $system->update([
                'cover_image_path' => $request->file('cover_image')->store('ranking-covers', $disk),
            ]);
        }

        return redirect()
            ->route('ranking-systems.index')
            ->with('status', 'Sistema de ranking creado.');
    }

    /** Show one system: points schedule + linked tournaments (+ attach UI if global). */
    public function show(RankingSystem $rankingSystem)
    {
        $this->authorizeManage($rankingSystem);

        $rankingSystem->loadCount('tournaments');

        // Per-tournament config (items #4 + #5): each linked tournament with its
        // categories, which are excluded, and whether it uses an alternate points
        // schedule. Pivot JSON columns aren't cast, so decode defensively.
        $tournaments = $rankingSystem->tournaments()
            ->with(['categories:id,tournament_id,name,slug'])
            ->orderBy('name')
            ->get()
            ->map(function ($t) {
                $excluded = $this->decodePivotArray($t->pivot->excluded_category_ids) ?? [];
                $override = $this->decodePivotArray($t->pivot->points_override);
                return [
                    'id'          => $t->id,
                    'name'        => $t->name,
                    'slug'        => $t->slug,
                    'finalized'   => $t->pivot->finalized_at !== null,
                    'categories'  => $t->categories->map(fn($c) => [
                        'id'       => $c->id,
                        'name'     => $c->name,
                        'included' => ! in_array((int) $c->id, array_map('intval', $excluded), true),
                    ])->values(),
                    'custom_points' => $override !== null,
                    'points'        => $override, // null when using the default schedule
                ];
            });

        // Global systems: admins attach tournaments from ANY manager here.
        $attachable = collect();
        if ($rankingSystem->admin_managed) {
            $linkedIds = $rankingSystem->tournaments()->pluck('tournaments.id')->all();
            $attachable = Tournament::query()
                ->whereNotIn('id', $linkedIds)
                ->with('manager:id,name')
                ->orderByDesc('id')
                ->get(['id', 'name', 'manager_id'])
                ->map(fn ($t) => [
                    'id'      => $t->id,
                    'name'    => $t->name,
                    'manager' => $t->manager?->name,
                ])
                ->values();
        }

        return view('ranking-systems.show', [
            'system'            => $rankingSystem,
            'achievements'      => RankingAchievement::cases(),
            'schedule'          => $rankingSystem->schedule(),
            'linkedTournaments' => $tournaments,
            'isGlobal'          => $rankingSystem->admin_managed,
            'attachable'        => $attachable,
        ]);
    }

    /**
     * Attach a tournament (from any manager) to a GLOBAL ranking. Admin only.
     * Lands unfinalized; the admin finalizes it to compute points.
     */
    public function attachTournament(Request $request, RankingSystem $rankingSystem)
    {
        $this->authorizeManage($rankingSystem);
        abort_unless($rankingSystem->admin_managed, 403, 'Solo los rankings globales permiten agregar torneos de otros managers.');

        $data = $request->validate([
            'tournament_id' => ['required', 'integer', 'exists:tournaments,id'],
        ]);

        // syncWithoutDetaching: add the link if missing, never touch existing ones.
        $rankingSystem->tournaments()->syncWithoutDetaching([
            (int) $data['tournament_id'] => ['finalized_at' => null],
        ]);

        return back()->with('status', 'Torneo agregado al ranking. Finalízalo para calcular sus puntos.');
    }

    /**
     * Detach a tournament from a GLOBAL ranking and clear its ledger slice. Admin only.
     */
    public function detachTournament(RankingSystem $rankingSystem, Tournament $tournament)
    {
        $this->authorizeManage($rankingSystem);
        abort_unless($rankingSystem->admin_managed, 403);

        \App\Models\RankingPoint::where('ranking_system_id', $rankingSystem->id)
            ->where('tournament_id', $tournament->id)
            ->delete();

        $rankingSystem->tournaments()->detach($tournament->id);

        return back()->with('status', "«{$tournament->name}» quitado del ranking.");
    }

    /**
     * Save a tournament's ranking config within this system (items #4 + #5):
     *   - which categories are included (excluded = the rest)
     *   - an optional alternate points schedule ("subranking") for this
     *     tournament, stored on the pivot; null = use the system default.
     * Nothing is recomputed here — re-finalize the tournament to apply.
     */
    public function updateTournamentConfig(Request $request, RankingSystem $rankingSystem, Tournament $tournament)
    {
        $this->authorizeManage($rankingSystem);
        abort_unless(
            $rankingSystem->tournaments()->whereKey($tournament->id)->exists(),
            404,
            'Ese torneo no está vinculado a este ranking.'
        );

        $included = array_map('intval', (array) $request->input('categories', []));
        $allIds = $tournament->categories()->pluck('id')->map(fn($id) => (int) $id)->all();
        $excluded = array_values(array_diff($allIds, $included));

        $pointsOverride = null;
        if ($request->boolean('custom_points')) {
            $pointsOverride = [];
            foreach (RankingAchievement::cases() as $a) {
                $pointsOverride[$a->value] = (int) $request->input("points.{$a->value}", 0);
            }
        }

        $rankingSystem->tournaments()->updateExistingPivot($tournament->id, [
            'excluded_category_ids' => empty($excluded) ? null : json_encode($excluded),
            'points_override'       => $pointsOverride === null ? null : json_encode($pointsOverride),
        ]);

        return back()->with('status', "Configuración de «{$tournament->name}» guardada. Vuelve a finalizar el torneo para aplicar los cambios al ranking.");
    }

    /** Decode a pivot JSON column to an array (pivot attrs aren't cast). */
    private function decodePivotArray($raw): ?array
    {
        if (is_array($raw)) return $raw;
        if (blank($raw)) return null;
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    public function edit(RankingSystem $rankingSystem)
    {
        $this->authorizeManage($rankingSystem);

        return view('ranking-systems.edit', [
            'system'       => $rankingSystem,
            'achievements' => RankingAchievement::cases(),
            'schedule'     => $rankingSystem->schedule(),
        ]);
    }

    public function update(Request $request, RankingSystem $rankingSystem)
    {
        $this->authorizeManage($rankingSystem);

        $data = $this->validated($request);

        $rankingSystem->update([
            'name'          => $data['name'],
            'owner_label'   => $data['owner_label'] ?? null,
            // Only an admin may flip the global flag; managers can't reach this
            // view for a global system anyway.
            'admin_managed' => $request->user()->isAdmin()
                ? $request->boolean('admin_managed')
                : $rankingSystem->admin_managed,
            'stacking'      => $data['stacking'],
            'points'        => $data['points'],
            'is_active'     => $request->boolean('is_active', true),
        ]);

        // Cover image upload (optional). Replace any previous image.
        if ($request->hasFile('cover_image')) {
            $disk = config('filesystems.default');
            if ($rankingSystem->cover_image_path) {
                \Illuminate\Support\Facades\Storage::disk($disk)->delete($rankingSystem->cover_image_path);
            }
            $rankingSystem->update([
                'cover_image_path' => $request->file('cover_image')->store('ranking-covers', $disk),
            ]);
        }

        return redirect()
            ->route('ranking-systems.index')
            ->with('status', 'Sistema de ranking actualizado.');
    }

    /**
     * Clone a system (name + points schedule). A global system's copy stays
     * global only when an admin makes it.
     */
    public function duplicate(RankingSystem $rankingSystem)
    {
        $this->authorizeManage($rankingSystem);

        $copy = $rankingSystem->replicate(['created_at', 'updated_at']);
        $copy->name = $rankingSystem->name . ' (copia)';
        $copy->admin_managed = Auth::user()->isAdmin() ? $rankingSystem->admin_managed : false;
        $copy->created_by = Auth::id();
        $copy->save();

        return redirect()
            ->route('ranking-systems.edit', $copy)
            ->with('status', 'Copia creada. Ajusta el nombre y los puntos.');
    }

    public function destroy(RankingSystem $rankingSystem)
    {
        $this->authorizeManage($rankingSystem);

        // Deleting a system cascades its pivot links and ledger rows.
        $rankingSystem->delete();

        return redirect()
            ->route('ranking-systems.index')
            ->with('status', 'Sistema de ranking eliminado.');
    }

    // --- helpers ----------------------------------------------------------

    /**
     * Validate the form. Points arrive as points[<achievement_key>] = int and
     * are normalized to a clean map keyed only by valid achievements.
     */
    private function validated(Request $request): array
    {
        $keys = array_map(fn($a) => $a->value, RankingAchievement::cases());

        $rules = [
            'name'          => ['required', 'string', 'max:120'],
            'owner_label'   => ['nullable', 'string', 'max:80'],
            'stacking'      => ['required', 'in:cumulative,best_only'],
            'is_active'     => ['nullable', 'boolean'],
            'admin_managed' => ['nullable', 'boolean'],
            'points'        => ['array'],
            'cover_image'   => ['nullable', 'image', 'max:4096'], // 4 MB, like tournaments
        ];
        foreach ($keys as $k) {
            $rules["points.$k"] = ['nullable', 'integer', 'min:0', 'max:100000'];
        }

        $request->validate($rules);

        $points = [];
        foreach ($keys as $k) {
            $points[$k] = (int) $request->input("points.$k", 0);
        }

        return [
            'name'        => $request->input('name'),
            'owner_label' => $request->input('owner_label'),
            'stacking'    => $request->input('stacking'),
            'points'      => $points,
        ];
    }

    /**
     * Authorize management of a system.
     *   - Global (admin_managed): admins only.
     *   - Normal: its owner, or an admin (admin override, app-wide convention).
     */
    private function authorizeManage(RankingSystem $system): void
    {
        $user = Auth::user();
        if ($system->admin_managed) {
            abort_unless($user && $user->isAdmin(), 403);
            return;
        }
        abort_unless($user && ($system->created_by === $user->id || $user->isAdmin()), 403);
    }
}
