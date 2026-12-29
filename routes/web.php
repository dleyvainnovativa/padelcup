<?php

use App\Http\Controllers\Admin\ManagerController;
use App\Http\Controllers\Admin\AdController;
use App\Http\Controllers\Auth\OAuthController;
use App\Http\Controllers\Dashboard\CategoryController;
use App\Http\Controllers\Dashboard\CategoryStructureController;
use App\Http\Controllers\Dashboard\PairController;
use App\Http\Controllers\Dashboard\PlayerImportController;
use App\Http\Controllers\Dashboard\RankingLeaderboardController;
use App\Http\Controllers\Dashboard\RankingPlayerController;
use App\Http\Controllers\Dashboard\TournamentController;
use App\Http\Controllers\Dashboard\TournamentRankingController;
use App\Http\Controllers\Dashboard\TournamentStructureController;
use App\Http\Controllers\PublicRankingController;
use App\Http\Controllers\PublicRankingPlayerController;
use App\Http\Controllers\RankingSystemController;
use App\Http\Controllers\PublicCircuitController;
use App\Http\Controllers\Player\PlayerClaimController;
use App\Http\Controllers\Admin\PlayerClaimController as AdminPlayerClaimController;
use App\Http\Controllers\Player\PlayerDashboardController;
use App\Http\Controllers\Player\PlayerStatsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('email', function () {
    return view('emails.welcome', [
        'name' => 'Juan Pérez',
        'viaSocial' => false,
        'dashboardUrl' => route('dashboard'),
        'directoryUrl' => route('public.directory'),
    ]);
})->name('landing');

// --- Social login (Socialite) ---
Route::get('/auth/{provider}/redirect', [OAuthController::class, 'redirect'])->name('oauth.redirect');
Route::get('/auth/{provider}/callback', [OAuthController::class, 'callback'])->name('oauth.callback');

// --- Authenticated app ---
Route::middleware(['auth'])->group(function () {

    Route::get('/dashboard', [\App\Http\Controllers\Dashboard\DashboardController::class, 'index'])->name('dashboard');

    // Topbar search (manager's own tournaments / categories / players), JSON.
    Route::get('/dashboard/buscar', [\App\Http\Controllers\Dashboard\DashboardSearchController::class, 'index'])->name('dashboard.search');

    // Player-facing: propose a match score from the public page (auth, any user;
    // eligibility is enforced in the controller via canBeProposedBy()).
    Route::post('/partidos/{match}/proponer', [\App\Http\Controllers\Public\MatchProposalController::class, 'store'])->name('public.match.propose');

    // Prediction game: any logged-in user guesses a match's exact score.
    Route::post('/partidos/{match}/prediccion', [\App\Http\Controllers\Public\PredictionController::class, 'store'])->name('public.match.predict');

    // Tournaments (manager CRUD)
    Route::resource('tournaments', TournamentController::class);

    // Full tournament transfer (JSON export/import between servers).
    Route::get('tournaments-transfer/importar', [\App\Http\Controllers\Dashboard\TournamentTransferController::class, 'importForm'])->name('tournaments.transfer.form');
    Route::post('tournaments-transfer/importar', [\App\Http\Controllers\Dashboard\TournamentTransferController::class, 'import'])->name('tournaments.transfer.import');

    // Categories (nested under tournament)
    Route::prefix('tournaments/{tournament}')->group(function () {
        // Team-event teams (Phase 2). Manager-gated via TournamentPolicy@update.
        Route::get('equipos', [\App\Http\Controllers\Dashboard\TournamentTeamController::class, 'index'])->name('tournament.teams.index');
        Route::post('equipos', [\App\Http\Controllers\Dashboard\TournamentTeamController::class, 'store'])->name('tournament.teams.store');
        Route::get('equipos/{team}/editar', [\App\Http\Controllers\Dashboard\TournamentTeamController::class, 'edit'])->name('tournament.teams.edit');
        Route::put('equipos/{team}', [\App\Http\Controllers\Dashboard\TournamentTeamController::class, 'update'])->name('tournament.teams.update');
        Route::post('equipos/{team}/enlace', [\App\Http\Controllers\Dashboard\TournamentTeamController::class, 'regenerateLink'])->name('tournament.teams.link');
        Route::delete('equipos/{team}', [\App\Http\Controllers\Dashboard\TournamentTeamController::class, 'destroy'])->name('tournament.teams.destroy');

        // Point windows + team leaderboard (Phase 5).
        Route::get('puntos', [\App\Http\Controllers\Dashboard\TournamentPointWindowController::class, 'index'])->name('tournament.points.index');
        Route::post('puntos', [\App\Http\Controllers\Dashboard\TournamentPointWindowController::class, 'store'])->name('tournament.points.store');
        Route::delete('puntos/{window}', [\App\Http\Controllers\Dashboard\TournamentPointWindowController::class, 'destroy'])->name('tournament.points.destroy');
        Route::get('posiciones-equipos', [\App\Http\Controllers\Dashboard\TeamLeaderboardController::class, 'show'])->name('tournament.leaderboard');
        Route::get('posiciones-equipos/pdf', [\App\Http\Controllers\Dashboard\TeamLeaderboardController::class, 'pdf'])->name('tournament.leaderboard.pdf');

        // Special import (Phase 3): players + teams + categories + leader flag.
        Route::get('equipos-importar', [\App\Http\Controllers\Dashboard\TournamentTeamImportController::class, 'form'])->name('tournament.teams.import.form');
        Route::post('equipos-importar', [\App\Http\Controllers\Dashboard\TournamentTeamImportController::class, 'preview'])->name('tournament.teams.import.preview');
        Route::post('equipos-importar/confirmar', [\App\Http\Controllers\Dashboard\TournamentTeamImportController::class, 'commit'])->name('tournament.teams.import.commit');

        Route::get('categories/create', [CategoryController::class, 'create'])->name('categories.create');
        Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::get('categories/{category}', [CategoryController::class, 'show'])->name('categories.show');
        Route::get('categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
        Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        Route::post('categories/{category}/regenerate', [CategoryStructureController::class, 'regenerate'])->name('categories.regenerate');
        Route::post('categories/{category}/rebuild-bracket', [CategoryStructureController::class, 'rebuildBracket'])->name('categories.rebuildBracket');

        Route::post('regenerate-safe', [TournamentStructureController::class, 'regenerateSafe'])->name('tournaments.regenerateSafe');
        Route::post('desbloquear', [\App\Http\Controllers\Dashboard\TournamentController::class, 'unlock'])->name('tournaments.unlock');
        // Full tournament export (downloads a portable JSON).
        Route::get('exportar', [\App\Http\Controllers\Dashboard\TournamentTransferController::class, 'export'])->name('tournaments.transfer.export');
        Route::get('jugadores', [\App\Http\Controllers\Dashboard\TournamentPlayerController::class, 'index'])->name('tournament.players');
        Route::get('jugadores/export.xlsx', [\App\Http\Controllers\Dashboard\TournamentController::class, 'exportPlayersXlsx'])->name('tournaments.players.xlsx');
        // Pairs (nested under category)
        Route::prefix('categories/{category}')->group(function () {
            Route::post('pairs', [PairController::class, 'store'])->name('pairs.store');
            Route::patch('pairs/{pair}/payment', [PairController::class, 'setPayment'])->name('pairs.payment');
            Route::post('pairs/{pair}/pago-jugador', [PairController::class, 'setPlayerPayment'])->name('pairs.playerPayment');
            Route::post('pairs/{pair}/lider', [PairController::class, 'toggleLeader'])->name('pairs.leader');
            Route::delete('pairs/{pair}', [PairController::class, 'destroy'])->name('pairs.destroy');
            Route::post('pairs/{pair}/mover', [PairController::class, 'move'])->name('pairs.move');
            Route::patch('pairs/{pair}/nombres', [\App\Http\Controllers\Dashboard\PairController::class, 'updateNames'])->name('pairs.names');
            Route::patch(
                'pairs/{pair}/sustituir',
                [\App\Http\Controllers\Dashboard\PairController::class, 'substitute']
            )
                ->name('pairs.substitute');
            // CSV import
            Route::get('import', [PlayerImportController::class, 'form'])->name('pairs.import.form');
            Route::post('import/preview', [PlayerImportController::class, 'preview'])->name('pairs.import.preview');
            Route::post('import/commit', [PlayerImportController::class, 'commit'])->name('pairs.import.commit');

            // Draw: groups + bracket (Phase 5 engines)
            Route::get('grupos/preview', [\App\Http\Controllers\Dashboard\DrawController::class, 'previewGroups'])->name('draw.groups.preview');
            Route::post('grupos/generar', [\App\Http\Controllers\Dashboard\DrawController::class, 'generateGroups'])->name('draw.groups.generate');
            Route::get('grupos', [\App\Http\Controllers\Dashboard\DrawController::class, 'groups'])->name('draw.groups');
            Route::post('grupos/mover', [\App\Http\Controllers\Dashboard\DrawController::class, 'movePair'])->name('draw.groups.move');
            Route::post('grupos/reordenar', [\App\Http\Controllers\Dashboard\DrawController::class, 'reorderGroup'])->name('draw.groups.reorder');
            Route::post('grupos/letras', [\App\Http\Controllers\Dashboard\DrawController::class, 'reorderGroups'])->name('draw.groups.letters');
            Route::post('grupos/sembrar', [\App\Http\Controllers\Dashboard\DrawController::class, 'seedGroups'])->name('draw.groups.seed');
            Route::post('llave/generar', [\App\Http\Controllers\Dashboard\DrawController::class, 'buildBracket'])->name('draw.bracket.build');
            Route::post('llave/intercambiar', [\App\Http\Controllers\Dashboard\DrawController::class, 'swapBracket'])->name('draw.bracket.swap');
            Route::get('llave', [\App\Http\Controllers\Dashboard\DrawController::class, 'bracket'])->name('draw.bracket');
            Route::get('llave/pdf', [\App\Http\Controllers\Dashboard\DrawController::class, 'bracketPdf'])->name('draw.bracket.pdf');
            Route::get('llave/preview', [\App\Http\Controllers\Dashboard\DrawController::class, 'bracketPreview'])->name('draw.bracket.preview');
            Route::post('ganadores-por-grupo', [\App\Http\Controllers\Dashboard\DrawController::class, 'savePerGroupWinners'])->name('draw.winnersPerGroup');

            // Team round-robin draw (Phase 4): planner → GameMatch rows.
            Route::get('rol-equipos', [\App\Http\Controllers\Dashboard\TeamRoundRobinDrawController::class, 'show'])->name('draw.teamrr');
            Route::post('rol-equipos/generar', [\App\Http\Controllers\Dashboard\TeamRoundRobinDrawController::class, 'generate'])->name('draw.teamrr.generate');
            // Results (Phase 6)
            Route::get('resultados', [\App\Http\Controllers\Dashboard\ResultController::class, 'index'])->name('results.index');
            Route::post('partidos/{match}/confirmar', [\App\Http\Controllers\Dashboard\ResultController::class, 'confirm'])->name('results.confirm');
            Route::post('partidos/{match}/editar', [\App\Http\Controllers\Dashboard\ResultController::class, 'edit'])->name('results.edit');
            Route::post('partidos/{match}/borrar-resultado', [\App\Http\Controllers\Dashboard\ResultController::class, 'clear'])->name('results.clear');
            Route::post('partidos/{match}/especial', [\App\Http\Controllers\Dashboard\ResultController::class, 'special'])->name('results.special');
            Route::post('partidos/{match}/propuesta/aceptar', [\App\Http\Controllers\Dashboard\ResultController::class, 'acceptProposal'])->name('results.proposal.accept');
            Route::post('partidos/{match}/propuesta/rechazar', [\App\Http\Controllers\Dashboard\ResultController::class, 'rejectProposal'])->name('results.proposal.reject');
        });

        // Venues / courts / availability (Phase 7) — tournament-level
        Route::get('sedes', [\App\Http\Controllers\Dashboard\VenueController::class, 'index'])->name('venues.index');
        Route::post('sedes', [\App\Http\Controllers\Dashboard\VenueController::class, 'storeVenue'])->name('venues.store');
        Route::post('sedes/{venue}/canchas', [\App\Http\Controllers\Dashboard\VenueController::class, 'storeCourt'])->name('courts.store');
        Route::post('sedes/{venue}/canchas/generar', [\App\Http\Controllers\Dashboard\VenueController::class, 'generateCourts'])->name('courts.generate');
        Route::delete('sedes/{venue}', [\App\Http\Controllers\Dashboard\VenueController::class, 'destroyVenue'])->name('venues.destroy');
        Route::delete('canchas/{court}', [\App\Http\Controllers\Dashboard\VenueController::class, 'destroyCourt'])->name('courts.destroy');
        Route::patch('canchas/{court}', [\App\Http\Controllers\Dashboard\VenueController::class, 'updateCourt'])->name('courts.update');
        Route::post('canchas/{court}/duplicar', [\App\Http\Controllers\Dashboard\VenueController::class, 'duplicateCourt'])->name('courts.duplicate');
        Route::post('canchas/{court}/horarios/aplicar-a-todas', [\App\Http\Controllers\Dashboard\VenueController::class, 'applyAvailabilityToVenue'])->name('availability.applyToVenue');
        Route::post('canchas/{court}/horarios/eliminar-varios', [\App\Http\Controllers\Dashboard\VenueController::class, 'bulkDestroyAvailability'])->name('availability.bulkDestroy');


        Route::post('horarios/{availability}/editar', [\App\Http\Controllers\Dashboard\VenueController::class, 'updateAvailability'])->name('availability.update');
        Route::post('horarios/resync', [\App\Http\Controllers\Dashboard\VenueController::class, 'resyncAvailability'])->name('availability.resync');
        Route::post('canchas/{court}/horarios', [\App\Http\Controllers\Dashboard\VenueController::class, 'storeAvailability'])->name('availability.store');
        Route::delete('horarios/{availability}', [\App\Http\Controllers\Dashboard\VenueController::class, 'destroyAvailability'])->name('availability.destroy');

        // Schedule / calendar (Phase 7)
        Route::get('calendario', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'index'])->name('schedule.index');
        // Lightweight board-only partial (HTML) for live in-place refreshes.
        Route::get('calendario/tablero', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'board'])->name('schedule.board');
        Route::post('calendario/auto', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'auto'])->name('schedule.auto');
        Route::post('calendario/auto-categoria', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'autoCategory'])->name('schedule.autoCategory');
        Route::post('calendario/colocar', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'place'])->name('schedule.place');
        Route::post('calendario/hora', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'setTime'])->name('schedule.setTime');
        Route::post('calendario/quitar', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'unplace'])->name('schedule.unplace');
        Route::post('calendario/quitar-varios', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'unplaceMany'])->name('schedule.unplaceMany');
        Route::post('calendario/limpiar', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'clearAll'])->name('schedule.clear');
        Route::post('calendario/conflictos', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'conflicts'])->name('schedule.conflicts');
        Route::get('calendario/conflictos-data', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'conflictsData'])->name('schedule.conflicts.data');
        Route::get('calendario/pdf', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'exportPdf'])->name('schedule.pdf');
        Route::get('calendario/pdf-vista', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'exportGridPdf'])->name('schedule.gridPdf');
        Route::get('calendario/pdf-eliminacion', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'exportEliminationPdf'])->name('schedule.exportEliminationPdf');
        Route::get('calendario/pdf-cruces', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'exportCrucesPdf'])
            ->name('schedule.exportCrucesPdf');
        Route::get('calendario/validar-horarios', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'scheduleValidation'])
            ->name('schedule.validation');
        Route::post('calendario/fases', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'savePhaseWindows'])->name('schedule.phases');
        Route::post('calendario/switch-court', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'switchCourt'])->name('schedule.switchCourt');
        Route::post('calendario/intercambiar', [\App\Http\Controllers\Dashboard\ScheduleController::class, 'swapMatches'])->name('schedule.swap');

        // Mesa de control (event-day: call/start/finish + per-player payments).
        Route::get('mesa-control', [\App\Http\Controllers\Dashboard\ControlController::class, 'index'])->name('control.index');
        Route::post('mesa-control/{match}/estado', [\App\Http\Controllers\Dashboard\ControlController::class, 'setStatus'])->name('control.setStatus');

        // Ganadores (end-of-tournament champions/finalists + Excel export).
        Route::get('ganadores', [\App\Http\Controllers\Dashboard\WinnersController::class, 'index'])->name('winners.index');
        Route::get('ganadores/export', [\App\Http\Controllers\Dashboard\WinnersController::class, 'export'])->name('winners.export');

        // Pantalla (TV/kiosk arrivals-board URL builder).
        Route::get('pantalla', [\App\Http\Controllers\Dashboard\DisplayConfigController::class, 'edit'])->name('display.config');

        // Resumen (tournament summary / leaderboard)
        Route::get('resumen', [\App\Http\Controllers\Dashboard\SummaryController::class, 'show'])->name('tournaments.summary');

        // Sponsors / partners carousel (manager-managed)
        Route::get('patrocinadores', [\App\Http\Controllers\Dashboard\SponsorController::class, 'index'])->name('sponsors.index');
        Route::post('patrocinadores', [\App\Http\Controllers\Dashboard\SponsorController::class, 'store'])->name('sponsors.store');
        Route::post('patrocinadores/{sponsor}', [\App\Http\Controllers\Dashboard\SponsorController::class, 'update'])->name('sponsors.update');
        Route::delete('patrocinadores/{sponsor}', [\App\Http\Controllers\Dashboard\SponsorController::class, 'destroy'])->name('sponsors.destroy');

        // Bulk import (CSV/XLSX/paste) — create categories + players/pairs
        Route::get('importar', [\App\Http\Controllers\Dashboard\TournamentImportController::class, 'form'])->name('tournaments.import.form');
        Route::post('importar/previsualizar', [\App\Http\Controllers\Dashboard\TournamentImportController::class, 'preview'])->name('tournaments.import.preview');
        Route::post('importar/confirmar', [\App\Http\Controllers\Dashboard\TournamentImportController::class, 'commit'])->name('tournaments.import.commit');

        // Player availability (manager-entered, per player per tournament)
        Route::get('disponibilidad', [\App\Http\Controllers\Dashboard\PlayerAvailabilityController::class, 'index'])->name('availability.player.index');
        Route::post('disponibilidad', [\App\Http\Controllers\Dashboard\PlayerAvailabilityController::class, 'store'])->name('availability.player.store');
        Route::post(
            'rankings/{rankingSystem}/finalize',
            [TournamentRankingController::class, 'finalize']
        )
            ->name('tournaments.rankings.finalize');

        Route::post(
            'rankings/{rankingSystem}/revert',
            [TournamentRankingController::class, 'revert']
        )
            ->name('tournaments.rankings.revert');
        Route::post('respaldar', [\App\Http\Controllers\Dashboard\TournamentController::class, 'backupNow'])
            ->name('tournaments.backup');
    });
    Route::resource('ranking-systems', RankingSystemController::class);

    // Per-tournament ranking config (category toggles + alternate point table).
    Route::post(
        'ranking-systems/{rankingSystem}/tournaments/{tournament}/config',
        [RankingSystemController::class, 'updateTournamentConfig']
    )->name('ranking-systems.tournament-config');

    // Global (admin-managed) rankings: attach/detach a tournament from any
    // manager, straight from the ranking side. Admin-only (checked in controller).
    Route::post(
        'ranking-systems/{rankingSystem}/attach-tournament',
        [RankingSystemController::class, 'attachTournament']
    )->name('ranking-systems.attach-tournament');
    Route::delete(
        'ranking-systems/{rankingSystem}/tournaments/{tournament}',
        [RankingSystemController::class, 'detachTournament']
    )->name('ranking-systems.detach-tournament');
    // Extra: duplicate an existing system (clone name + points schedule).
    Route::post(
        'ranking-systems/{rankingSystem}/duplicate',
        [RankingSystemController::class, 'duplicate']
    )
        ->name('ranking-systems.duplicate');

    Route::get(
        'ranking-systems/{rankingSystem}/leaderboard',
        [RankingLeaderboardController::class, 'show']
    )
        ->name('ranking-systems.leaderboard');

    Route::get(
        'ranking-systems/{rankingSystem}/export',
        [RankingLeaderboardController::class, 'export']
    )
        ->name('ranking-systems.export');

    Route::get(
        'ranking-systems/{rankingSystem}/player/{key}',
        [RankingPlayerController::class, 'show']
    )
        ->name('ranking-systems.player');

    // Sponsor-facing statistics PDF (tournament data; no Umami).
    Route::get('circuits/{circuit}/estadisticas', [\App\Http\Controllers\TournamentStatsController::class, 'circuit'])
        ->name('circuits.stats');
    Route::get('ranking-systems/{rankingSystem}/estadisticas', [\App\Http\Controllers\TournamentStatsController::class, 'ranking'])
        ->name('ranking-systems.stats');

    // Per-season public info: rules, partners, manual calendar.
    Route::get('ranking-systems/{rankingSystem}/info', [\App\Http\Controllers\RankingInfoController::class, 'edit'])
        ->name('ranking-systems.info.edit');
    Route::put('ranking-systems/{rankingSystem}/info', [\App\Http\Controllers\RankingInfoController::class, 'update'])
        ->name('ranking-systems.info.update');
    Route::post('ranking-systems/{rankingSystem}/info/partners', [\App\Http\Controllers\RankingInfoController::class, 'addPartner'])
        ->name('ranking-systems.info.partners.add');
    Route::delete('ranking-systems/{rankingSystem}/info/partners/{index}', [\App\Http\Controllers\RankingInfoController::class, 'deletePartner'])
        ->whereNumber('index')
        ->name('ranking-systems.info.partners.delete');

    // Team leagues (Phase 0 foundation). Staff-gated in the controller; a
    // manager manages their own leagues, an admin all. Public pages are on the
    // league subdomain (see the domain group at the foot of this file).
    // `show` is the in-context league dashboard (Resumen) — Phase A nav shell.
    Route::resource('leagues', \App\Http\Controllers\League\LeagueController::class);

    // League teams (Phase 1), nested under a league. Staff-gated in the controller.
    Route::get('leagues/{league}/equipos', [\App\Http\Controllers\League\TeamController::class, 'index'])->name('leagues.teams.index');
    Route::post('leagues/{league}/teams', [\App\Http\Controllers\League\TeamController::class, 'store'])->name('leagues.teams.store');
    Route::get('leagues/{league}/teams/{team}/edit', [\App\Http\Controllers\League\TeamController::class, 'edit'])->name('leagues.teams.edit');
    Route::put('leagues/{league}/teams/{team}', [\App\Http\Controllers\League\TeamController::class, 'update'])->name('leagues.teams.update');
    Route::delete('leagues/{league}/teams/{team}', [\App\Http\Controllers\League\TeamController::class, 'destroy'])->name('leagues.teams.destroy');
    Route::post('leagues/{league}/teams/{team}/link', [\App\Http\Controllers\League\TeamController::class, 'regenerateLink'])->name('leagues.teams.link');
    Route::post('leagues/{league}/teams/{team}/roster', [\App\Http\Controllers\League\TeamController::class, 'addPlayer'])->name('leagues.teams.roster.add');
    Route::delete('leagues/{league}/teams/{team}/roster/{player}', [\App\Http\Controllers\League\TeamController::class, 'removePlayer'])->name('leagues.teams.roster.remove');

    // League jornadas (Phase 2), nested under a league. Staff-gated in controller.
    Route::get('leagues/{league}/jornadas', [\App\Http\Controllers\League\JornadaController::class, 'index'])->name('leagues.jornadas.index');
    Route::post('leagues/{league}/jornadas', [\App\Http\Controllers\League\JornadaController::class, 'store'])->name('leagues.jornadas.store');
    Route::get('leagues/{league}/jornadas/{jornada}', [\App\Http\Controllers\League\JornadaController::class, 'show'])->name('leagues.jornadas.show');
    Route::put('leagues/{league}/jornadas/{jornada}', [\App\Http\Controllers\League\JornadaController::class, 'update'])->name('leagues.jornadas.update');
    Route::post('leagues/{league}/jornadas/{jornada}/status', [\App\Http\Controllers\League\JornadaController::class, 'updateStatus'])->name('leagues.jornadas.status');
    Route::delete('leagues/{league}/jornadas/{jornada}', [\App\Http\Controllers\League\JornadaController::class, 'destroy'])->name('leagues.jornadas.destroy');

    // Fixtures, pair matchups & calendar (Phase 3), nested under a jornada.
    Route::post('leagues/{league}/jornadas/{jornada}/fixtures/generar', [\App\Http\Controllers\League\FixtureController::class, 'generate'])->name('leagues.jornadas.fixtures.generate');
    Route::post('leagues/{league}/jornadas/{jornada}/fixtures', [\App\Http\Controllers\League\FixtureController::class, 'storeFixture'])->name('leagues.jornadas.fixtures.store');
    Route::get('leagues/{league}/jornadas/{jornada}/fixtures/{fixture}', [\App\Http\Controllers\League\FixtureController::class, 'showFixture'])->name('leagues.jornadas.fixtures.show');
    Route::delete('leagues/{league}/jornadas/{jornada}/fixtures/{fixture}', [\App\Http\Controllers\League\FixtureController::class, 'destroyFixture'])->name('leagues.jornadas.fixtures.destroy');
    Route::post('leagues/{league}/jornadas/{jornada}/fixtures/{fixture}/duelos', [\App\Http\Controllers\League\FixtureController::class, 'addMatchup'])->name('leagues.jornadas.fixtures.matchups.add');
    Route::delete('leagues/{league}/jornadas/{jornada}/fixtures/{fixture}/duelos/{matchup}', [\App\Http\Controllers\League\FixtureController::class, 'removeMatchup'])->name('leagues.jornadas.fixtures.matchups.remove');
    Route::post('leagues/{league}/jornadas/{jornada}/calendario', [\App\Http\Controllers\League\FixtureController::class, 'schedule'])->name('leagues.jornadas.schedule');
    Route::post('leagues/{league}/jornadas/{jornada}/fixtures/{fixture}/resultados', [\App\Http\Controllers\League\FixtureController::class, 'saveResults'])->name('leagues.jornadas.fixtures.results');

    // League standings (Phase 4).
    Route::get('leagues/{league}/posiciones', [\App\Http\Controllers\League\StandingsController::class, 'show'])->name('leagues.standings');

    // League stats PDF (Phase 5).
    Route::get('leagues/{league}/estadisticas', [\App\Http\Controllers\League\LeagueStatsController::class, 'pdf'])->name('leagues.stats');

    // Bulk team/roster import (Phase B): CSV/XLSX → preview → commit.
    Route::get('leagues/{league}/importar', [\App\Http\Controllers\League\LeagueImportController::class, 'form'])->name('leagues.import.form');
    Route::post('leagues/{league}/importar', [\App\Http\Controllers\League\LeagueImportController::class, 'preview'])->name('leagues.import.preview');
    Route::post('leagues/{league}/importar/confirmar', [\App\Http\Controllers\League\LeagueImportController::class, 'commit'])->name('leagues.import.commit');

    // Circuits (admin-only; enforced in the controller). A circuit groups
    // several ranking systems as the seasons of one series.
    Route::resource('circuits', \App\Http\Controllers\CircuitController::class)->except(['show']);
    Route::post('circuits/{circuit}/seasons/attach', [\App\Http\Controllers\CircuitController::class, 'attachSeason'])
        ->name('circuits.seasons.attach');
    Route::post('circuits/{circuit}/seasons/new', [\App\Http\Controllers\CircuitController::class, 'newSeason'])
        ->name('circuits.seasons.new');
    Route::delete('circuits/{circuit}/seasons/{rankingSystem}', [\App\Http\Controllers\CircuitController::class, 'detachSeason'])
        ->name('circuits.seasons.detach');
    Route::post('circuits/{circuit}/seasons/{rankingSystem}/default', [\App\Http\Controllers\CircuitController::class, 'setDefaultSeason'])
        ->name('circuits.seasons.default');

    // Stripe Connect onboarding (managers)
    Route::get('/connect', [\App\Http\Controllers\Dashboard\ConnectController::class, 'index'])->name('connect.index');
    Route::post('/connect/start', [\App\Http\Controllers\Dashboard\ConnectController::class, 'start'])->name('connect.start');
    Route::get('/connect/return', [\App\Http\Controllers\Dashboard\ConnectController::class, 'return'])->name('connect.return');
    Route::get('/connect/refresh', [\App\Http\Controllers\Dashboard\ConnectController::class, 'refresh'])->name('connect.refresh');

    // Payments
    Route::get('/payments', [\App\Http\Controllers\Dashboard\PaymentController::class, 'index'])->name('payments.index');
    Route::post('/payments/{payment}/refund', [\App\Http\Controllers\Dashboard\PaymentController::class, 'refund'])->name('payments.refund');

    // Issues queue (stuck self-registrations)
    Route::get('/issues', [\App\Http\Controllers\Dashboard\IssueController::class, 'index'])->name('issues.index');
    Route::post('/issues/{registration}/resolve', [\App\Http\Controllers\Dashboard\IssueController::class, 'resolve'])->name('issues.resolve');

    // Self-registration (player registers themselves into a category)
    Route::get('/inscribir/{category}', [\App\Http\Controllers\Registration\SelfRegistrationController::class, 'create'])->name('registration.create');
    Route::post('/inscribir/{category}', [\App\Http\Controllers\Registration\SelfRegistrationController::class, 'store'])->name('registration.store');
    Route::get('/inscripcion/{registration}/pago', [\App\Http\Controllers\Registration\SelfRegistrationController::class, 'pay'])->name('registration.pay');
    Route::get('/inscripcion/{registration}/estado', [\App\Http\Controllers\Registration\SelfRegistrationController::class, 'confirmation'])->name('registration.confirmation');

    // Sidebar stubs still pending real controllers (Phase 5-8)
    Route::view('/brackets', 'dashboard.index')->name('brackets.index');

    // Aliases used by the sidebar links
    Route::get('/categories', fn() => redirect()->route('tournaments.index'))->name('categories.index');
    Route::get('/pairs', fn() => redirect()->route('tournaments.index'))->name('pairs.index');
});

// --- Admin-only ---
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/managers', [ManagerController::class, 'index'])->name('managers.index');
    Route::get('/managers/create', [ManagerController::class, 'create'])->name('managers.create');
    Route::post('/managers', [ManagerController::class, 'store'])->name('managers.store');

    // Platform ads (16:9 carousel on public pages)
    Route::get('/anuncios', [AdController::class, 'index'])->name('ads.index');
    Route::post('/anuncios', [AdController::class, 'store'])->name('ads.store');
    Route::post('/anuncios/{ad}', [AdController::class, 'update'])->name('ads.update');
    Route::delete('/anuncios/{ad}', [AdController::class, 'destroy'])->name('ads.destroy');

    // Platform sponsors (admin: global or per-tournament)
    Route::get('/patrocinadores', [\App\Http\Controllers\Admin\SponsorController::class, 'index'])->name('sponsors.index');
    Route::post('/patrocinadores', [\App\Http\Controllers\Admin\SponsorController::class, 'store'])->name('sponsors.store');
    Route::post('/patrocinadores/{sponsor}', [\App\Http\Controllers\Admin\SponsorController::class, 'update'])->name('sponsors.update');
    Route::delete('/patrocinadores/{sponsor}', [\App\Http\Controllers\Admin\SponsorController::class, 'destroy'])->name('sponsors.destroy');

    // Umami analytics report (per tournament public page)
    Route::get('/analitica', [\App\Http\Controllers\Admin\AnalyticsController::class, 'index'])->name('analytics.index');
    // Route::get('/analitica/{tournament:slug}/pdf', [\App\Http\Controllers\Admin\AnalyticsController::class, 'exportPdf'])->name('analytics.pdf');
    Route::get('/analitica/pdf', [\App\Http\Controllers\Admin\AnalyticsController::class, 'exportPdf'])->name('analytics.pdf');

    Route::get('/reclamos', [AdminPlayerClaimController::class, 'index'])->name('claims.index');
    Route::post('/reclamos/{claim}/aprobar', [AdminPlayerClaimController::class, 'approve'])->name('claims.approve');
    Route::post('/reclamos/{claim}/rechazar', [AdminPlayerClaimController::class, 'reject'])->name('claims.reject');
});

// Route::get('/', fn() => redirect()->route('dashboard'));
Route::get('/', [\App\Http\Controllers\PublicTournamentController::class, 'landing'])->name('landing');
//   Route::get('/', function () {
//        return auth()->check()
//            ? redirect()->route('dashboard')
//            : view('public.landing');
//    })->name('landing');


// Public, read-only tournament pages (Phase 8) — no auth.
Route::get('/torneos', [\App\Http\Controllers\PublicTournamentController::class, 'directory'])->name('public.directory');
Route::get('/t/{tournament}/cambios', [\App\Http\Controllers\PublicTournamentController::class, 'changes'])->name('public.changes');
Route::get('/t/{tournament}/categorias/{category}/cambios', [\App\Http\Controllers\PublicTournamentController::class, 'categoryChanges'])->name('public.category.changes');
Route::get('/anuncio/{ad}/clic', [\App\Http\Controllers\Admin\AdController::class, 'click'])->name('ads.click');
Route::get('/anuncio/{ad}/impresion', [\App\Http\Controllers\Admin\AdController::class, 'impression'])->name('ads.impression');
// Team-event leader portal (magic link → session-scoped to one team). Public, no account.
Route::get('/equipo-torneo/{token}', [\App\Http\Controllers\TeamRoundRobin\LeaderPortalController::class, 'enter'])->name('tournament.team.enter');
Route::get('/equipo-torneo', [\App\Http\Controllers\TeamRoundRobin\LeaderPortalController::class, 'home'])->name('tournament.team.home');
Route::post('/equipo-torneo/elegibilidad', [\App\Http\Controllers\TeamRoundRobin\LeaderPortalController::class, 'saveEligibility'])->name('tournament.team.eligibility.save');
Route::post('/equipo-torneo/disponibilidad', [\App\Http\Controllers\TeamRoundRobin\LeaderPortalController::class, 'saveAvailability'])->name('tournament.team.availability.save');
Route::post('/equipo-torneo/salir', [\App\Http\Controllers\TeamRoundRobin\LeaderPortalController::class, 'exit'])->name('tournament.team.exit');

Route::get('/t/{tournament}/posiciones-equipos', [\App\Http\Controllers\TeamRoundRobin\PublicLeaderboardController::class, 'show'])->name('public.teamrr.leaderboard');
Route::get('/t/{tournament}', [\App\Http\Controllers\PublicTournamentController::class, 'show'])->name('public.tournament');
Route::get('/t/{tournament}/quiniela', [\App\Http\Controllers\Public\PredictionController::class, 'leaderboard'])->name('public.predictions.leaderboard');
Route::get('/t/{tournament}/calendario', [\App\Http\Controllers\PublicTournamentController::class, 'schedule'])->name('public.schedule');
Route::get('/t/{tournament}/jugador/{player}', [\App\Http\Controllers\PublicTournamentController::class, 'player'])->name('public.player');
Route::get('/t/{tournament}/campeones', [\App\Http\Controllers\PublicTournamentController::class, 'winners'])->name('public.winners');
Route::get('/t/{tournament}/jugadores', [\App\Http\Controllers\PublicTournamentController::class, 'players'])->name('public.players');
// Arrivals-board display (TV/kiosk) + its JSON feed. MUST precede the category
// catch-all below, or "pantalla" is matched as a category slug.
Route::get('/t/{tournament}/pantalla', [\App\Http\Controllers\PublicTournamentController::class, 'display'])->name('public.display');
Route::get('/t/{tournament}/pantalla/data', [\App\Http\Controllers\PublicTournamentController::class, 'displayData'])->name('public.display.data');
Route::get('/t/{tournament}/{category:slug}', [\App\Http\Controllers\PublicTournamentController::class, 'category'])
    ->scopeBindings()
    ->name('public.category');

Route::get('r/{rankingSystem}', [PublicRankingController::class, 'show'])
    ->name('public.rankings.show');
Route::get(
    'r/{rankingSystem}/jugador/{key}',
    [PublicRankingPlayerController::class, 'show']
)
    ->name('public.rankings.player');


// Public search (players + tournaments across listed tournaments)
Route::get('/buscar', [\App\Http\Controllers\PublicSearchController::class, 'index'])->name('public.search');

// Legal
// Public documentation / tutorials
Route::get('/docs', [\App\Http\Controllers\DocsController::class, 'index'])->name('docs.index');
Route::get('/docs/{slug}', [\App\Http\Controllers\DocsController::class, 'show'])->name('docs.show');

Route::view('/terminos', 'legal.terminos')->name('legal.terminos');
Route::view('/privacidad', 'legal.privacidad')->name('legal.privacidad');
Route::view('/aviso-de-privacidad', 'legal.aviso')->name('legal.aviso');
Route::view('/reembolsos', 'legal.reembolsos')->name('legal.reembolsos');


// Quick-register (partner accepts invitation via token — PUBLIC, no auth)
Route::get('/invitacion/{invitation}', [\App\Http\Controllers\Registration\QuickRegistrationController::class, 'show'])->name('quick.show');
Route::post('/invitacion/{invitation}', [\App\Http\Controllers\Registration\QuickRegistrationController::class, 'store'])->name('quick.store');


Route::get('circuitos', [PublicCircuitController::class, 'index'])
    ->name('public.circuits.index');

// Legacy / standalone single ranking-system page (numeric id). Kept so existing
// shared links keep working; a system now in a circuit redirects to its circuit.
Route::get('circuitos/{rankingSystem}', [PublicCircuitController::class, 'show'])
    ->whereNumber('rankingSystem')
    ->name('public.circuits.show');

// Circuit parent page (slug) — opens on the default season, with a switcher.
// Slugs are forced non-numeric, so they never collide with the legacy id route.
Route::get('circuitos/{circuit:slug}', [PublicCircuitController::class, 'showCircuit'])
    ->name('public.circuits.circuit');

Route::middleware(['auth', 'role:player'])->prefix('mi-perfil')->name('player.')->group(function () {
    Route::get('/', [PlayerDashboardController::class, 'index'])->name('dashboard');
    Route::get('estadisticas', [PlayerStatsController::class, 'index'])->name('stats');   // ADD
    Route::get('reclamar', [PlayerClaimController::class, 'create'])->name('claim.create');
    Route::post('reclamar', [PlayerClaimController::class, 'store'])->name('claim.store');
    Route::get('reclamos', [PlayerClaimController::class, 'index'])->name('claims');
});
// Team-league public pages on their own subdomain (liga.voleo.mx). Only
// registered when LEAGUE_DOMAIN is set, so local/main routing is untouched
// until the subdomain is pointed at this app.
if (config('league.domain')) {
    Route::domain(config('league.domain'))->group(function () {
        Route::get('/', [\App\Http\Controllers\League\PublicLeagueController::class, 'index'])
            ->name('league.public.index');
        // Team-leader portal (magic link → session-scoped to one team).
        Route::get('equipo', [\App\Http\Controllers\League\LeaderPortalController::class, 'home'])
            ->name('league.leader.home');
        Route::post('equipo/roster', [\App\Http\Controllers\League\LeaderPortalController::class, 'addPlayer'])
            ->name('league.leader.roster.add');
        Route::delete('equipo/roster/{player}', [\App\Http\Controllers\League\LeaderPortalController::class, 'removePlayer'])
            ->name('league.leader.roster.remove');
        Route::post('equipo/salir', [\App\Http\Controllers\League\LeaderPortalController::class, 'exit'])
            ->name('league.leader.exit');
        // Per-jornada submission (availability + pairs).
        Route::get('equipo/jornada/{jornada}', [\App\Http\Controllers\League\LeaderPortalController::class, 'jornada'])
            ->whereNumber('jornada')->name('league.leader.jornada');
        Route::post('equipo/jornada/{jornada}/disponibilidad', [\App\Http\Controllers\League\LeaderPortalController::class, 'saveAvailability'])
            ->whereNumber('jornada')->name('league.leader.jornada.availability');
        Route::post('equipo/jornada/{jornada}/parejas', [\App\Http\Controllers\League\LeaderPortalController::class, 'addPair'])
            ->whereNumber('jornada')->name('league.leader.jornada.pair.add');
        Route::delete('equipo/parejas/{pair}', [\App\Http\Controllers\League\LeaderPortalController::class, 'removePair'])
            ->whereNumber('pair')->name('league.leader.jornada.pair.remove');
        Route::get('equipo/{token}', [\App\Http\Controllers\League\LeaderPortalController::class, 'enter'])
            ->name('league.leader.enter');

        Route::get('/{league:slug}', [\App\Http\Controllers\League\PublicLeagueController::class, 'show'])
            ->name('league.public.show');
        Route::get('/{league:slug}/jornada/{jornada}', [\App\Http\Controllers\League\PublicLeagueController::class, 'jornada'])
            ->whereNumber('jornada')->name('league.public.jornada');
    });
}

// Webhooks (CSRF-exempt; see routes/webhooks.php for bootstrap notes)
require __DIR__ . '/webhooks.php';
