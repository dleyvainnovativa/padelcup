{{-- resources/views/layouts/partials/sidebar.blade.php
     Role-aware, context-aware sidebar.

     Roles:
       • player  → only "Mi perfil" (their own area). No manager nav.
       • manager → global manager nav + tournament-context nav.
       • admin   → everything a manager sees + an "Administración" section.

     Contexts (manager/admin only):
       • GLOBAL      → top-level nav (panel, torneos, operación, config).
       • TOURNAMENT  → inside /tournaments/{tournament}/… swaps to that
                       tournament's working nav, resolved to THIS tournament.
--}}
@php
$isActive = fn (string $pattern) => request()->routeIs($pattern) ? 'active' : '';
$to = fn (string $name, $params = []) => \Route::has($name) ? route($name, $params) : '#';

$user = auth()->user();
$isAdmin = $user && $user->isAdmin();
$isManager = $user && $user->isManager();
$isPlayer = $user && $user->isPlayer();
$isStaff = $isAdmin || $isManager; // sees the manager working area

// Tournament context only matters for staff.
$ctxTournament = request()->route('tournament');
if (is_string($ctxTournament)) {
$ctxTournament = \App\Models\Tournament::where('slug', $ctxTournament)->first();
}
$inTournament = $isStaff && $ctxTournament instanceof \App\Models\Tournament;

// League context (same idea as tournaments): inside /leagues/{league}/… the
// sidebar swaps to that league's working nav. Manager routes bind {league} by
// id (implicit binding), so this is usually already a model; resolve a raw
// string defensively by id or slug.
$ctxLeague = request()->route('league');
if (is_string($ctxLeague)) {
$ctxLeague = \App\Models\League::where('slug', $ctxLeague)
    ->orWhere('id', ctype_digit($ctxLeague) ? (int) $ctxLeague : 0)
    ->first();
}
$inLeague = $isStaff && $ctxLeague instanceof \App\Models\League;
@endphp

<aside class="sidebar" id="appSidebar">
    <a href="{{ $isStaff ? $to('dashboard') : $to('player.dashboard') }}" class="sidebar-brand">
        <x-logo :height="26" />
    </a>

    @if($isPlayer)
    {{-- ===================== PLAYER ===================== --}}
    <a href="{{ $to('player.dashboard') }}" class="nav-item {{ $isActive('player.dashboard') }}">
        <i class="fa-solid fa-gauge-high"></i> Mi perfil
    </a>
    <a href="{{ $to('player.claims') }}" class="nav-item {{ $isActive('player.claims') }}">
        <i class="fa-solid fa-clipboard-check"></i> Mis solicitudes
    </a>
    <a href="{{ $to('player.claim.create') }}" class="nav-item {{ $isActive('player.claim.*') }}">
        <i class="fa-solid fa-user-plus"></i> Reclamar perfil
    </a>
    <a href="{{ $to('player.stats') }}" class="nav-item {{ $isActive('player.stats') }}">
        <i class="fa-solid fa-chart-line"></i> Estadísticas
    </a>

    <div class="nav-label">Explorar</div>
    <a href="{{ $to('public.directory') }}" class="nav-item" target="_blank" rel="noopener">
        <i class="fa-solid fa-magnifying-glass"></i> Ver torneos
    </a>

    @elseif($inTournament)
    {{-- ============== STAFF · TOURNAMENT CONTEXT ============== --}}
    <a href="{{ $to('tournaments.index') }}" class="nav-item nav-back">
        <i class="fa-solid fa-arrow-left"></i> Todos los torneos
    </a>

    <div class="nav-tournament" title="{{ $ctxTournament->name }}">
        <i class="fa-solid fa-trophy"></i>
        <span>{{ \Illuminate\Support\Str::limit($ctxTournament->name, 22) }}</span>
    </div>

    <a href="{{ $to('tournaments.show', $ctxTournament) }}" class="nav-item {{ $isActive('tournaments.show') }}">
        <i class="fa-solid fa-circle-info"></i> Resumen
    </a>
    <a href="{{ $to('categories.create', $ctxTournament) }}" class="nav-item {{ $isActive('categories.create') }}">
        <i class="fa-solid fa-layer-group"></i> Nueva categoría
    </a>
    @if($ctxTournament->team_mode)
    <a href="{{ $to('tournament.teams.index', $ctxTournament) }}" class="nav-item {{ $isActive('tournament.teams.*') }}">
        <i class="fa-solid fa-people-group"></i> Equipos
    </a>
    <a href="{{ $to('tournament.points.index', $ctxTournament) }}" class="nav-item {{ $isActive('tournament.points.*') }}">
        <i class="fa-solid fa-clock"></i> Puntos por horario
    </a>
    <a href="{{ $to('tournament.leaderboard', $ctxTournament) }}" class="nav-item {{ $isActive('tournament.leaderboard') }}">
        <i class="fa-solid fa-ranking-star"></i> Posiciones
    </a>
    @endif

    <div class="nav-label">Operación</div>
    <a href="{{ $to('schedule.index', $ctxTournament) }}" class="nav-item {{ $isActive('schedule.*') }}">
        <i class="fa-solid fa-calendar-days"></i> Calendario
    </a>
    <a href="{{ $to('venues.index', $ctxTournament) }}" class="nav-item {{ $isActive('venues.*') }}">
        <i class="fa-solid fa-location-dot"></i> Sedes y canchas
    </a>
    <a href="{{ $to('tournament.players', $ctxTournament) }}" class="nav-item {{ $isActive('tournament.players') }}">
        <i class="fa-solid fa-users"></i> Jugadores
    </a>
    <a href="{{ $to('tournaments.summary', $ctxTournament) }}" class="nav-item {{ $isActive('tournaments.summary') }}">
        <i class="fa-solid fa-chart-simple"></i> Resumen general
    </a>
    <a href="{{ $to('availability.player.index', $ctxTournament) }}" class="nav-item {{ $isActive('availability.player.*') }}">
        <i class="fa-solid fa-user-clock"></i> Disponibilidad
    </a>
    <a href="{{ $to('winners.index', $ctxTournament) }}" class="nav-item {{ $isActive('winners.*') }}">
        <i class="fa-solid fa-trophy"></i> Ganadores
    </a>
    <a href="{{ $to('display.config', $ctxTournament) }}" class="nav-item {{ $isActive('display.config') }}">
        <i class="fa-solid fa-display"></i> Pantalla
    </a>

    <div class="nav-label">Promoción</div>
    <a href="{{ $to('sponsors.index', $ctxTournament) }}" class="nav-item {{ $isActive('sponsors.*') }}">
        <i class="fa-solid fa-handshake"></i> Patrocinadores
    </a>
    <a href="{{ $to('tournaments.import.form', $ctxTournament) }}" class="nav-item {{ $isActive('tournaments.import.*') }}">
        <i class="fa-solid fa-file-import"></i> Importar
    </a>

    <div class="nav-label">Vista pública</div>
    <a href="{{ $to('public.tournament', $ctxTournament) }}" class="nav-item" target="_blank" rel="noopener">
        <i class="fa-solid fa-up-right-from-square"></i> Ver página pública
    </a>

    @elseif($inLeague)
    {{-- ============== STAFF · LEAGUE CONTEXT ============== --}}
    <a href="{{ $to('leagues.index') }}" class="nav-item nav-back">
        <i class="fa-solid fa-arrow-left"></i> Todas las ligas
    </a>

    <div class="nav-tournament" title="{{ $ctxLeague->name }}">
        <i class="fa-solid fa-people-group"></i>
        <span>{{ \Illuminate\Support\Str::limit($ctxLeague->name, 22) }}</span>
    </div>

    <a href="{{ $to('leagues.show', $ctxLeague) }}" class="nav-item {{ $isActive('leagues.show') }}">
        <i class="fa-solid fa-circle-info"></i> Resumen
    </a>

    <div class="nav-label">Operación</div>
    <a href="{{ $to('leagues.teams.index', $ctxLeague) }}" class="nav-item {{ $isActive('leagues.teams.*') }}">
        <i class="fa-solid fa-user-group"></i> Equipos
    </a>
    <a href="{{ $to('leagues.jornadas.index', $ctxLeague) }}" class="nav-item {{ $isActive('leagues.jornadas.*') }}">
        <i class="fa-solid fa-calendar-days"></i> Jornadas
    </a>
    <a href="{{ $to('leagues.standings', $ctxLeague) }}" class="nav-item {{ $isActive('leagues.standings') }}">
        <i class="fa-solid fa-ranking-star"></i> Posiciones
    </a>
    @if(\Route::has('leagues.import.form'))
    <a href="{{ $to('leagues.import.form', $ctxLeague) }}" class="nav-item {{ $isActive('leagues.import.*') }}">
        <i class="fa-solid fa-file-import"></i> Importar
    </a>
    @endif
    <a href="{{ $to('leagues.stats', $ctxLeague) }}" class="nav-item {{ $isActive('leagues.stats') }}">
        <i class="fa-solid fa-file-pdf"></i> Estadísticas
    </a>

    <div class="nav-label">Configuración</div>
    <a href="{{ $to('leagues.edit', $ctxLeague) }}" class="nav-item {{ $isActive('leagues.edit') }}">
        <i class="fa-solid fa-gear"></i> Ajustes
    </a>

    @if(\Route::has('league.public.show'))
    <div class="nav-label">Vista pública</div>
    <a href="{{ $to('league.public.show', $ctxLeague->slug) }}" class="nav-item" target="_blank" rel="noopener">
        <i class="fa-solid fa-up-right-from-square"></i> Ver página pública
    </a>
    @endif

    @elseif($isStaff)
    {{-- ============== STAFF · GLOBAL CONTEXT ============== --}}
    <a href="{{ $to('dashboard') }}" class="nav-item {{ $isActive('dashboard') }}">
        <i class="fa-solid fa-gauge-high"></i> Panel
    </a>
    <a href="{{ $to('tournaments.index') }}" class="nav-item {{ $isActive('tournaments.*') }}">
        <i class="fa-solid fa-trophy"></i> Torneos
    </a>

    <div class="nav-label">Operación</div>
    <a href="{{ $to('ranking-systems.index') }}" class="nav-item {{ $isActive('ranking-systems.*') }}">
        <i class="fa-solid fa-ranking-star"></i> Rankings
    </a>
    @if($isAdmin)
    <a href="{{ $to('circuits.index') }}" class="nav-item {{ $isActive('circuits.*') }}">
        <i class="fa-solid fa-trophy"></i> Circuitos
    </a>
    @endif
    <a href="{{ $to('leagues.index') }}" class="nav-item {{ $isActive('leagues.*') }}">
        <i class="fa-solid fa-people-group"></i> Ligas
    </a>
    <a href="{{ $to('payments.index') }}" class="nav-item {{ $isActive('payments.*') }}">
        <i class="fa-solid fa-credit-card"></i> Pagos
    </a>
    <a href="{{ $to('issues.index') }}" class="nav-item {{ $isActive('issues.*') }}">
        <i class="fa-solid fa-circle-exclamation"></i> Casos
    </a>

    <div class="nav-label">Configuración</div>
    <a href="{{ $to('connect.index') }}" class="nav-item {{ $isActive('connect.*') }}">
        <i class="fa-brands fa-stripe-s"></i> Cobros
    </a>

    @if($isAdmin)
    @php $pendingClaims = \Illuminate\Support\Facades\Cache::remember('admin.pending_claims_count', 60, fn() => \App\Models\PlayerClaim::where('status','pending')->count()); @endphp
    <div class="nav-label">Administración</div>
    <a href="{{ $to('admin.managers.index') }}" class="nav-item {{ $isActive('admin.managers.*') }}">
        <i class="fa-solid fa-user-shield"></i> Managers
    </a>
    <a href="{{ $to('admin.ads.index') }}" class="nav-item {{ $isActive('admin.ads.*') }}">
        <i class="fa-solid fa-rectangle-ad"></i> Anuncios
    </a>
    <a href="{{ $to('admin.sponsors.index') }}" class="nav-item {{ $isActive('admin.sponsors.*') }}">
        <i class="fa-solid fa-handshake-angle"></i> Patrocinadores
    </a>
    <a href="{{ $to('admin.analytics.index') }}" class="nav-item {{ $isActive('admin.analytics.*') }}">
        <i class="fa-solid fa-chart-line"></i> Analítica
    </a>
    <a href="{{ $to('admin.claims.index') }}" class="nav-item {{ $isActive('admin.claims.*') }}">
        <i class="fa-solid fa-user-check"></i> Reclamos
        @if($pendingClaims > 0)
        <span class="sidebar-badge">{{ $pendingClaims }}</span>
        @endif
    </a>
    @endif
    @endif

    <div class="mt-auto pt-3">
        <form method="POST" action="{{ $to('logout') }}">
            @csrf
            <button type="submit" class="nav-item w-100 text-start border-0 bg-transparent" style="cursor:pointer;">
                <i class="fa-solid fa-arrow-right-from-bracket"></i> Cerrar sesión
            </button>
        </form>
    </div>
</aside>