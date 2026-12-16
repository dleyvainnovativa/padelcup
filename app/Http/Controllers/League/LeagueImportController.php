<?php

namespace App\Http\Controllers\League;

use App\Http\Controllers\Controller;
use App\Models\League;
use App\Services\League\LeagueImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Bulk team/roster import for a league. Same 3-step flow as the tournament
 * importer: upload/paste (form) → preview → commit (parsed rows stashed in
 * session so commit needs no re-upload).
 */
class LeagueImportController extends Controller
{
    public function __construct(private LeagueImportService $import) {}

    private function authorizeLeague(League $league): void
    {
        $u = Auth::user();
        abort_unless($u && ($u->isManager() || $u->isAdmin()), 403);
        abort_unless($league->managedBy($u), 403);
    }

    public function form(League $league)
    {
        $this->authorizeLeague($league);

        return view('dashboard.leagues.import', compact('league'));
    }

    public function preview(Request $request, League $league)
    {
        $this->authorizeLeague($league);

        $request->validate([
            'file'   => ['nullable', 'file', 'mimes:csv,txt,xlsx,xls', 'max:8192'],
            'pasted' => ['nullable', 'string'],
        ]);

        $csvText = $this->extractCsvText($request);
        if ($csvText === null || trim($csvText) === '') {
            return back()->withErrors(['file' => 'Sube un archivo CSV/XLSX o pega los datos.'])->withInput();
        }

        $parsed = $this->import->parse($csvText);

        if (empty($parsed['rows'])) {
            $msg = $parsed['errors'][0] ?? 'No se encontraron filas válidas.';
            return back()->withErrors(['file' => $msg])->withInput();
        }

        $preview = $this->import->preview($league, $parsed['rows']);

        session(['league_import_rows_' . $league->id => $parsed['rows']]);

        return view('dashboard.leagues.import-preview', [
            'league'  => $league,
            'preview' => $preview,
            'errors'  => $parsed['errors'],
            'total'   => $parsed['total'],
        ]);
    }

    public function commit(Request $request, League $league)
    {
        $this->authorizeLeague($league);

        $rows = session('league_import_rows_' . $league->id);
        if (empty($rows)) {
            return redirect()->route('leagues.import.form', $league)
                ->withErrors(['file' => 'La sesión de importación expiró. Vuelve a subir el archivo.']);
        }

        $r = $this->import->commit($league, $rows);
        session()->forget('league_import_rows_' . $league->id);

        $parts = [];
        if ($r['teams_created'] > 0)   $parts[] = "{$r['teams_created']} equipos creados";
        if ($r['players_added'] > 0)   $parts[] = "{$r['players_added']} jugadores agregados";
        if ($r['players_already'] > 0) $parts[] = "{$r['players_already']} ya estaban en el roster";
        $msg = 'Importación completa: ' . (empty($parts) ? 'sin cambios' : implode(', ', $parts)) . '.';

        return redirect()->route('leagues.teams.index', $league)->with('status', $msg);
    }

    /** Pull CSV text from a pasted textarea or an uploaded CSV/XLSX file. */
    private function extractCsvText(Request $request): ?string
    {
        if ($request->filled('pasted')) {
            return $request->input('pasted');
        }

        if (! $request->hasFile('file')) {
            return null;
        }

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());

        if (in_array($ext, ['csv', 'txt'])) {
            return file_get_contents($file->getRealPath());
        }

        if (in_array($ext, ['xlsx', 'xls']) && class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
            $rows = $spreadsheet->getActiveSheet()->toArray();
            $lines = array_map(function ($row) {
                return implode(',', array_map(function ($cell) {
                    $cell = (string) ($cell ?? '');
                    if (str_contains($cell, ',') || str_contains($cell, '"')) {
                        $cell = '"' . str_replace('"', '""', $cell) . '"';
                    }
                    return $cell;
                }, $row));
            }, $rows);
            return implode("\n", $lines);
        }

        return null;
    }
}
