<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Tournament;
use App\Services\TeamRoundRobin\TournamentTeamImportService;
use Illuminate\Http\Request;

/**
 * Special import for the team player format: players + teams + categories +
 * leader flag + per-player eligibility, and (in the preview) each category's
 * J + points schedule. Flow: upload/paste → preview → commit.
 */
class TournamentTeamImportController extends Controller
{
    public function __construct(private TournamentTeamImportService $import) {}

    public function form(Tournament $tournament)
    {
        $this->authorize('update', $tournament);
        return view('dashboard.tournaments.teams.import', compact('tournament'));
    }

    public function preview(Request $request, Tournament $tournament)
    {
        $this->authorize('update', $tournament);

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
            return back()->withErrors(['file' => $parsed['errors'][0] ?? 'No se encontraron filas válidas.'])->withInput();
        }

        $preview = $this->import->preview($tournament, $parsed['rows']);
        session(['trr_import_rows_' . $tournament->id => $parsed['rows']]);

        return view('dashboard.tournaments.teams.import-preview', [
            'tournament' => $tournament,
            'preview'    => $preview,
            'errors'     => $parsed['errors'],
            'total'      => $parsed['total'],
        ]);
    }

    public function commit(Request $request, Tournament $tournament)
    {
        $this->authorize('update', $tournament);

        $rows = session('trr_import_rows_' . $tournament->id);
        if (empty($rows)) {
            return redirect()->route('tournament.teams.import.form', $tournament)
                ->withErrors(['file' => 'La sesión de importación expiró. Vuelve a subir el archivo.']);
        }

        $cfgMap = (array) $request->input('cfg', []);
        $res = $this->import->commit($tournament, $rows, $cfgMap);
        session()->forget('trr_import_rows_' . $tournament->id);

        $parts = [];
        if ($res['teams_created'] > 0)         $parts[] = "{$res['teams_created']} equipos creados";
        if ($res['categories_created'] > 0)    $parts[] = "{$res['categories_created']} categorías creadas";
        if ($res['categories_configured'] > 0) $parts[] = "{$res['categories_configured']} categorías configuradas";
        if ($res['players_added'] > 0)         $parts[] = "{$res['players_added']} jugadores en roster";
        if ($res['eligibility_set'] > 0)       $parts[] = "{$res['eligibility_set']} con elegibilidad";
        if ($res['leaders_set'] > 0)           $parts[] = "{$res['leaders_set']} líderes asignados";
        if ($res['players_already'] > 0)       $parts[] = "{$res['players_already']} ya estaban";
        $msg = 'Importación completa: ' . (empty($parts) ? 'sin cambios' : implode(', ', $parts)) . '.';
        if ($res['categories_invalid'] > 0) {
            $msg .= " {$res['categories_invalid']} categoría(s) con esquema inválido quedaron sin configurar; ajústalas en la categoría.";
        } elseif ($res['categories_created'] > 0 && $res['categories_configured'] === 0) {
            $msg .= ' Configura J y el esquema de puntos en las categorías nuevas antes de generar el rol.';
        }

        return redirect()->route('tournament.teams.index', $tournament)->with('status', $msg);
    }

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
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
            $lines = array_map(function ($row) {
                return implode(',', array_map(function ($cell) {
                    $cell = (string) ($cell ?? '');
                    if (str_contains($cell, ',') || str_contains($cell, '"')) {
                        $cell = '"' . str_replace('"', '""', $cell) . '"';
                    }
                    return $cell;
                }, $row));
            }, $sheet->getActiveSheet()->toArray());
            return implode("\n", $lines);
        }
        return null;
    }
}
