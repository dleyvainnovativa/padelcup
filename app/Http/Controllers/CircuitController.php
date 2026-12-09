<?php

namespace App\Http\Controllers;

use App\Models\Circuit;
use App\Models\RankingSystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Circuit CRUD + season management. Admin-only (circuits are association-level,
 * like global rankings). A circuit groups several ranking systems as seasons;
 * each season keeps its own points, ledger and tournaments.
 */
class CircuitController extends Controller
{
    private function requireAdmin(): void
    {
        abort_unless(Auth::check() && Auth::user()->isAdmin(), 403, 'Solo administradores.');
    }

    public function index()
    {
        $this->requireAdmin();

        $circuits = Circuit::withCount('seasons')->orderBy('name')->get();

        return view('dashboard.circuits.index', compact('circuits'));
    }

    public function create()
    {
        $this->requireAdmin();
        return view('dashboard.circuits.create');
    }

    public function store(Request $request)
    {
        $this->requireAdmin();
        $data = $this->validated($request);

        $circuit = Circuit::create([
            'name'        => $data['name'],
            'slug'        => $this->uniqueSlug($data['slug'] ?: $data['name']),
            'owner_label' => $data['owner_label'] ?? null,
            'is_active'   => $request->boolean('is_active', true),
            'created_by'  => Auth::id(),
        ]);

        if ($request->hasFile('cover_image')) {
            $disk = config('filesystems.default');
            $circuit->update([
                'cover_image_path' => $request->file('cover_image')->store('circuit-covers', $disk),
            ]);
        }

        return redirect()->route('circuits.edit', $circuit)
            ->with('status', 'Circuito creado. Agrega sus temporadas.');
    }

    public function edit(Circuit $circuit)
    {
        $this->requireAdmin();

        $circuit->load('seasons');

        // Admin-managed ranking systems not yet in any circuit — candidates to
        // attach as a season. (Association rankings are admin-managed/global.)
        $attachable = RankingSystem::where('admin_managed', true)
            ->whereNull('circuit_id')
            ->orderBy('name')
            ->get(['id', 'name', 'owner_label']);

        return view('dashboard.circuits.edit', compact('circuit', 'attachable'));
    }

    public function update(Request $request, Circuit $circuit)
    {
        $this->requireAdmin();
        $data = $this->validated($request, $circuit->id);

        $circuit->update([
            'name'        => $data['name'],
            'slug'        => $this->uniqueSlug($data['slug'] ?: $data['name'], $circuit->id),
            'owner_label' => $data['owner_label'] ?? null,
            'is_active'   => $request->boolean('is_active', true),
        ]);

        if ($request->hasFile('cover_image')) {
            $disk = config('filesystems.default');
            if ($circuit->cover_image_path) {
                Storage::disk($disk)->delete($circuit->cover_image_path);
            }
            $circuit->update([
                'cover_image_path' => $request->file('cover_image')->store('circuit-covers', $disk),
            ]);
        }

        return redirect()->route('circuits.edit', $circuit)
            ->with('status', 'Circuito actualizado.');
    }

    public function destroy(Circuit $circuit)
    {
        $this->requireAdmin();

        // FK is nullOnDelete: seasons survive as standalone ranking systems.
        $circuit->delete();

        return redirect()->route('circuits.index')
            ->with('status', 'Circuito eliminado. Sus temporadas quedaron como rankings sueltos.');
    }

    // --- Season management ------------------------------------------------

    /** Attach an existing admin-managed ranking system as a season. */
    public function attachSeason(Request $request, Circuit $circuit)
    {
        $this->requireAdmin();

        $request->validate([
            'ranking_system_id' => ['required', 'integer'],
            'season_label'      => ['required', 'string', 'max:80'],
            'make_default'      => ['nullable', 'boolean'],
        ]);

        $season = RankingSystem::where('admin_managed', true)
            ->whereNull('circuit_id')
            ->findOrFail($request->integer('ranking_system_id'));

        $season->update([
            'circuit_id'   => $circuit->id,
            'season_label' => $request->string('season_label'),
        ]);

        if ($request->boolean('make_default') || $circuit->seasons()->count() === 1) {
            $this->makeDefault($circuit, $season);
        }

        return back()->with('status', 'Temporada agregada al circuito.');
    }

    /** Create a NEW season by cloning an existing season's configuration. */
    public function newSeason(Request $request, Circuit $circuit)
    {
        $this->requireAdmin();

        $request->validate([
            'source_id'    => ['required', 'integer'],
            'season_label' => ['required', 'string', 'max:80'],
            'make_default' => ['nullable', 'boolean'],
        ]);

        // Source must be a season of THIS circuit.
        $source = $circuit->seasons()->findOrFail($request->integer('source_id'));

        // replicate() copies attributes only — points schedule, scope, stacking,
        // admin_managed, cover — never the ledger or the tournament pivot.
        $copy = $source->replicate(['created_at', 'updated_at']);
        $copy->circuit_id        = $circuit->id;
        $copy->season_label      = $request->string('season_label');
        $copy->is_default_season = false;
        $copy->created_by        = Auth::id();
        $copy->save();

        if ($request->boolean('make_default')) {
            $this->makeDefault($circuit, $copy);
        }

        return redirect()->route('circuits.edit', $circuit)
            ->with('status', 'Nueva temporada creada (configuración copiada; sin torneos ni puntos). Vincula sus torneos desde el ranking.');
    }

    public function detachSeason(Circuit $circuit, RankingSystem $rankingSystem)
    {
        $this->requireAdmin();
        abort_unless($rankingSystem->circuit_id === $circuit->id, 404);

        $rankingSystem->update([
            'circuit_id'        => null,
            'season_label'      => null,
            'is_default_season' => false,
        ]);

        return back()->with('status', 'Temporada desvinculada del circuito.');
    }

    public function setDefaultSeason(Circuit $circuit, RankingSystem $rankingSystem)
    {
        $this->requireAdmin();
        abort_unless($rankingSystem->circuit_id === $circuit->id, 404);

        $this->makeDefault($circuit, $rankingSystem);

        return back()->with('status', 'Temporada por defecto actualizada.');
    }

    // --- helpers ----------------------------------------------------------

    /** Make $season the only default of $circuit. */
    private function makeDefault(Circuit $circuit, RankingSystem $season): void
    {
        RankingSystem::where('circuit_id', $circuit->id)->update(['is_default_season' => false]);
        $season->update(['is_default_season' => true]);
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name'        => ['required', 'string', 'max:120'],
            'slug'        => ['nullable', 'string', 'max:140'],
            'owner_label' => ['nullable', 'string', 'max:80'],
            'is_active'   => ['nullable', 'boolean'],
            'cover_image' => ['nullable', 'image', 'max:4096'],
        ]);
    }

    private function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'circuito';
        if (ctype_digit($base)) $base = 'c-' . $base;   // keep slugs non-numeric (route disambiguation)

        $slug = $base;
        $i = 2;
        while (
            Circuit::where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }
}
