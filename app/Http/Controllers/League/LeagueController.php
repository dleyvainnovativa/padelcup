<?php

namespace App\Http\Controllers\League;

use App\Http\Controllers\Controller;
use App\Models\League;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Manager dashboard CRUD for leagues (Phase 0). Staff only; a manager sees and
 * edits their own leagues, an admin sees all. The public league pages live on
 * the league subdomain (PublicLeagueController).
 */
class LeagueController extends Controller
{
    private function requireStaff(): void
    {
        $u = Auth::user();
        abort_unless($u && ($u->isManager() || $u->isAdmin()), 403);
    }

    public function index()
    {
        $this->requireStaff();
        $u = Auth::user();

        $leagues = League::query()
            ->when(! $u->isAdmin(), fn ($q) => $q->where('manager_id', $u->id))
            ->orderBy('name')
            ->get();

        return view('dashboard.leagues.index', compact('leagues'));
    }

    /** In-context league dashboard (Resumen) — the landing when you open a league. */
    public function show(League $league)
    {
        $this->requireStaff();
        abort_unless($league->managedBy(Auth::user()), 403);

        $league->loadCount([
            'teams',
            'jornadas',
            'jornadas as open_jornadas_count' => fn ($q) => $q->where('status', 'abierta'),
            'jornadas as scheduled_jornadas_count' => fn ($q) => $q->where('status', 'calendarizada'),
        ]);

        return view('dashboard.leagues.show', compact('league'));
    }

    public function create()
    {
        $this->requireStaff();
        return view('dashboard.leagues.create');
    }

    public function store(Request $request)
    {
        $this->requireStaff();
        $data = $this->validated($request);

        $league = League::create([
            'manager_id'  => Auth::id(),
            'name'        => $data['name'],
            'slug'        => $this->uniqueSlug($data['slug'] ?: $data['name']),
            'region'      => $data['region'] ?? null,
            'description' => $data['description'] ?? null,
            'is_active'   => $request->boolean('is_active', true),
        ]);

        if ($request->hasFile('cover_image')) {
            $league->update([
                'cover_image_path' => $request->file('cover_image')->store('league-covers', config('filesystems.default')),
            ]);
        }

        return redirect()->route('leagues.show', $league)
            ->with('status', 'Liga creada. Agrega equipos y crea tu primera jornada.');
    }

    public function edit(League $league)
    {
        $this->requireStaff();
        abort_unless($league->managedBy(Auth::user()), 403);

        return view('dashboard.leagues.edit', compact('league'));
    }

    public function update(Request $request, League $league)
    {
        $this->requireStaff();
        abort_unless($league->managedBy(Auth::user()), 403);
        $data = $this->validated($request, $league->id);

        $league->update([
            'name'        => $data['name'],
            'slug'        => $this->uniqueSlug($data['slug'] ?: $data['name'], $league->id),
            'region'      => $data['region'] ?? null,
            'description' => $data['description'] ?? null,
            'is_active'   => $request->boolean('is_active', true),
        ]);

        if ($request->hasFile('cover_image')) {
            if ($league->cover_image_path) {
                Storage::disk(config('filesystems.default'))->delete($league->cover_image_path);
            }
            $league->update([
                'cover_image_path' => $request->file('cover_image')->store('league-covers', config('filesystems.default')),
            ]);
        }

        return redirect()->route('leagues.edit', $league)->with('status', 'Liga actualizada.');
    }

    public function destroy(League $league)
    {
        $this->requireStaff();
        abort_unless($league->managedBy(Auth::user()), 403);

        $league->delete();

        return redirect()->route('leagues.index')->with('status', 'Liga eliminada.');
    }

    // --- helpers ----------------------------------------------------------

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name'        => ['required', 'string', 'max:140'],
            'slug'        => ['nullable', 'string', 'max:160'],
            'region'      => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active'   => ['nullable', 'boolean'],
            'cover_image' => ['nullable', 'image', 'max:4096'],
        ]);
    }

    private function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'liga';
        if (ctype_digit($base)) $base = 'liga-' . $base;

        $slug = $base;
        $i = 2;
        while (
            League::where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }
}
