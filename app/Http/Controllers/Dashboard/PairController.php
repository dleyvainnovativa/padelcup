<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pair\StorePairRequest;
use App\Models\Category;
use App\Models\Pair;
use App\Models\Tournament;
use App\Services\Registration\RegistrationService;
use Illuminate\Http\Request;

class PairController extends Controller
{
    public function __construct(private RegistrationService $registrations) {}

    public function store(StorePairRequest $request, Tournament $tournament, Category $category)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);

        $this->registrations->createManagerPair(
            category: $category,
            player1: $request->player1Def(),
            player2: $request->player2Def(),
            manager: $request->user(),
            markPaid: (bool) $request->boolean('mark_paid'),
        );

        return back()->with('status', 'Pareja agregada.');
    }

    /** Toggle a pair's payment status (manager pay-later tracking). */
    public function setPayment(Request $request, Tournament $tournament, Category $category, Pair $pair)
    {
        $this->authorize('update', $category);
        abort_unless($pair->category_id === $category->id, 404);

        $status = PaymentStatus::from($request->input('payment_status'));
        $this->registrations->setPaymentStatus($pair->registration, $status);

        return back()->with('status', 'Pago actualizado.');
    }

    /**
     * Mesa de control: mark ONE player of a pair paid/unpaid (cash at the door).
     * Returns JSON (per-player states + roll-up status) for the calendar sheet;
     * falls back to a redirect for a plain form post.
     */
    public function setPlayerPayment(Request $request, Tournament $tournament, Category $category, Pair $pair)
    {
        $this->authorize('update', $category);
        abort_unless($pair->category_id === $category->id, 404);

        $data = $request->validate([
            'player_id' => ['required', 'integer'],
            'paid' => ['required', 'boolean'],
        ]);

        $this->registrations->setPlayerPaid($pair, (int) $data['player_id'], (bool) $data['paid']);

        if ($request->wantsJson()) {
            $pair->load('registration.payments');
            return response()->json([
                'ok' => true,
                'states' => $pair->paidPlayerStates(),
                'payment_status' => $pair->registration?->payment_status?->value,
            ]);
        }

        return back()->with('status', 'Pago actualizado.');
    }

    /**
     * Toggle a pair's "leader" flag (stored in `seed`). The group engine seats
     * pairs with seed > 0 one-per-group in distinct groups on regenerate
     * (GroupGenerationService::assign), so marking leaders keeps them apart
     * without manual reordering. On → seed = 1; off → seed = null.
     */
    public function toggleLeader(Request $request, Tournament $tournament, Category $category, Pair $pair)
    {
        $this->authorize('update', $category);
        abort_unless($pair->category_id === $category->id, 404);

        $makeLeader = (int) ($pair->seed ?? 0) <= 0;
        $pair->update(['seed' => $makeLeader ? 1 : null]);

        return back()->with('status', $makeLeader
            ? "«{$pair->name()}» marcada como líder."
            : "Se quitó el líder de «{$pair->name()}».");
    }

    public function destroy(Tournament $tournament, Category $category, Pair $pair)
    {
        $this->authorize('update', $category);
        abort_unless($pair->category_id === $category->id, 404);

        // Before lock only (no confirmed results yet). Phase 6 enforces this fully.
        abort_if($tournament->isLocked(), 403, 'El torneo ya inició; usa retiro de pareja.');

        $this->registrations->removePair($pair);

        return back()->with('status', 'Pareja eliminada.');
    }

    /**
     * Move a pair (singles = the player) to another category of the same
     * tournament, during setup only. Carries the registration + payments and
     * lands it unassigned in the destination; the manager regenerates groups.
     */
    public function move(Request $request, Tournament $tournament, Category $category, Pair $pair)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id && $pair->category_id === $category->id, 404);

        $data = $request->validate([
            'destination_category_id' => ['required', 'integer'],
        ]);

        $destination = Category::where('tournament_id', $tournament->id)
            ->where('id', '!=', $category->id)
            ->findOrFail($data['destination_category_id']);

        // Same play format (singles ↔ singles, parejas ↔ parejas).
        if ($destination->isSingles() !== $category->isSingles()) {
            return back()->withErrors(['move' => 'Solo puedes mover a una categoría del mismo formato ('
                . ($category->isSingles() ? 'singles' : 'parejas') . ').']);
        }

        // Setup only: neither side may have results yet.
        if ($this->hasResults($category) || $this->hasResults($destination)) {
            return back()->withErrors(['move' => 'Solo se puede mover en configuración: ni la categoría origen ni la destino deben tener resultados.']);
        }

        if ($destination->isFull()) {
            return back()->withErrors(['move' => 'La categoría destino está llena.']);
        }

        $this->registrations->movePair($pair, $destination);

        return redirect()->route('categories.show', [$tournament, $destination])
            ->with('status', 'Pareja movida a «' . $destination->name . '» (sin asignar). '
                . 'Regenera los grupos de ambas categorías para reconstruir los partidos.');
    }

    /** Has this category any genuinely played match (excludes bye walkovers)? */
    private function hasResults(Category $category): bool
    {
        return $category->matches()
            ->where('state', \App\Enums\MatchState::Confirmed->value)
            ->where(fn($q) => $q->where('result_type', '!=', 'walkover')->orWhereNull('result_type'))
            ->exists();
    }
    public function updateNames(
        Request $request,
        Tournament $tournament,
        Category $category,
        Pair $pair,
        \App\Services\Registration\PlayerRenameService $renamer,
    ) {
        $this->authorize('update', $tournament);
        abort_unless($pair->category_id === $category->id, 404);

        $data = $request->validate([
            'player1_name' => ['required', 'string', 'max:255'],
            'player2_name' => ['nullable', 'string', 'max:255'],
        ]);

        $rulesMoved = 0;

        if ($pair->player1 && $data['player1_name'] !== $pair->player1->name) {
            $res = $renamer->rename($pair->player1, $data['player1_name'], $tournament);
            $rulesMoved += $res['rules_moved'];
        }
        if (
            $pair->player2 && filled($data['player2_name'] ?? null)
            && $data['player2_name'] !== $pair->player2->name
        ) {
            $res = $renamer->rename($pair->player2, $data['player2_name'], $tournament);
            $rulesMoved += $res['rules_moved'];
        }

        $msg = 'Nombres actualizados.';
        if ($rulesMoved > 0) {
            $msg .= " Se reasignaron {$rulesMoved} reglas de disponibilidad.";
        }

        return back()->with('status', $msg);
    }
    public function substitute(
        Request $request,
        Tournament $tournament,
        Category $category,
        Pair $pair,
        \App\Services\Registration\PlayerSubstitutionService $subs,
    ) {
        $this->authorize('update', $tournament);
        abort_unless($pair->category_id === $category->id, 404);

        $data = $request->validate([
            'slot' => ['required', 'integer', 'in:1,2'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $sub = $subs->substitute(
            $pair,
            (int) $data['slot'],
            [
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
            ],
            $request->user(),
            $data['reason'] ?? null,
        );

        return back()->with(
            'status',
            "Jugador sustituido: {$sub->oldPlayer->name} → {$sub->newPlayer->name}."
        );
    }
}
