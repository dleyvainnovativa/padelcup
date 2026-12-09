<?php

namespace App\Http\Controllers;

use App\Models\RankingSystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Editor for a season's public info: rules, partners, and a manual calendar.
 * Rules and calendar save as whole arrays (Alpine repeaters). Partners carry an
 * optional uploaded logo, so they're added/removed one at a time server-side.
 * Same permission model as the ranking CRUD (admin for global; owner/admin else).
 */
class RankingInfoController extends Controller
{
    private function authorizeManage(RankingSystem $system): void
    {
        $user = Auth::user();
        if ($system->admin_managed) {
            abort_unless($user && $user->isAdmin(), 403);
            return;
        }
        abort_unless($user && ($system->created_by === $user->id || $user->isAdmin()), 403);
    }

    public function edit(RankingSystem $rankingSystem)
    {
        $this->authorizeManage($rankingSystem);
        return view('ranking-systems.info', ['system' => $rankingSystem]);
    }

    /** Save the rules + calendar arrays (partners handled separately). */
    public function update(Request $request, RankingSystem $rankingSystem)
    {
        $this->authorizeManage($rankingSystem);

        $data = $request->validate([
            'rules'              => ['nullable', 'array'],
            'rules.*.title'      => ['nullable', 'string', 'max:160'],
            'rules.*.body'       => ['nullable', 'string', 'max:5000'],
            'calendar'           => ['nullable', 'array'],
            'calendar.*.name'    => ['nullable', 'string', 'max:160'],
            'calendar.*.date'    => ['nullable', 'string', 'max:120'],
            'calendar.*.venue'   => ['nullable', 'string', 'max:160'],
            'calendar.*.status'  => ['nullable', 'string', 'max:40'],
            'calendar.*.url'     => ['nullable', 'string', 'max:300'],
        ]);

        // Drop fully-empty rows; keep order.
        $rules = collect($data['rules'] ?? [])
            ->map(fn ($r) => ['title' => trim($r['title'] ?? ''), 'body' => trim($r['body'] ?? '')])
            ->filter(fn ($r) => $r['title'] !== '' || $r['body'] !== '')
            ->values()->all();

        $calendar = collect($data['calendar'] ?? [])
            ->map(fn ($c) => [
                'name'   => trim($c['name'] ?? ''),
                'date'   => trim($c['date'] ?? ''),
                'venue'  => trim($c['venue'] ?? ''),
                'status' => in_array(($c['status'] ?? ''), ['proximo', 'en_curso', 'finalizado'], true) ? $c['status'] : '',
                'url'    => trim($c['url'] ?? ''),
            ])
            ->filter(fn ($c) => $c['name'] !== '')
            ->values()->all();

        $rankingSystem->update([
            'rules'    => $rules ?: null,
            'calendar' => $calendar ?: null,
        ]);

        return redirect()->route('ranking-systems.info.edit', $rankingSystem)
            ->with('status', 'Información de la temporada actualizada.');
    }

    public function addPartner(Request $request, RankingSystem $rankingSystem)
    {
        $this->authorizeManage($rankingSystem);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'tier' => ['nullable', 'string', 'max:60'],
            'url'  => ['nullable', 'string', 'max:300'],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        $logoPath = null;
        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->store('partner-logos', config('filesystems.default'));
        }

        $partners = $rankingSystem->partnersList();
        $partners[] = [
            'name'      => $data['name'],
            'tier'      => trim($data['tier'] ?? '') ?: null,
            'url'       => trim($data['url'] ?? '') ?: null,
            'logo_path' => $logoPath,
        ];

        $rankingSystem->update(['partners' => $partners]);

        return back()->with('status', 'Partner agregado.');
    }

    public function deletePartner(RankingSystem $rankingSystem, int $index)
    {
        $this->authorizeManage($rankingSystem);

        $partners = $rankingSystem->partnersList();
        if (array_key_exists($index, $partners)) {
            // Clean up the uploaded logo if any.
            if (! empty($partners[$index]['logo_path'])) {
                Storage::disk(config('filesystems.default'))->delete($partners[$index]['logo_path']);
            }
            unset($partners[$index]);
            $partners = array_values($partners);
            $rankingSystem->update(['partners' => $partners ?: null]);
        }

        return back()->with('status', 'Partner eliminado.');
    }
}
