/**
 * resources/js/app.js
 * Vite entry point. Imports fonts, Bootstrap JS, the theme stylesheet,
 * and initializes the core modules. Feature modules (scheduler, bracket,
 * groupBuilder) are imported lazily only on the pages that need them.
 */

// --- Fonts (self-hosted via @fontsource) ---
import '@fontsource/inter/400.css';
import '@fontsource/inter/500.css';
import '@fontsource/inter/600.css';
import '@fontsource/inter/700.css';
import '@fontsource/jetbrains-mono/400.css';
import '@fontsource/jetbrains-mono/700.css';

// --- Bootstrap JS (we import the bundle for Modal/Dropdown/etc.) ---
import * as bootstrap from 'bootstrap';
window.bootstrap = bootstrap; // available for inline data-bs-* components

// --- Alpine.js for interactive islands ---
import Alpine from 'alpinejs';
window.Alpine = Alpine;

// --- Styles: Bootstrap first, then our theme so tokens win ---
import 'bootstrap/dist/css/bootstrap.min.css';
import '../css/theme.css';

// --- Core modules ---
import { initTheme } from './core/theme';
import { toast } from './core/toast';
import http from './core/http';
import modal from './core/modal';
import forms from './core/forms';
import loading from './core/loading';
import { registerTiebreakOrder } from './modules/tiebreakOrder';
import { registerPlayersSheet } from './modules/playersSheet';
import { initScheduleValidation } from './modules/scheduleValidation';

// Expose a small app namespace for inline scripts / debugging
window.TC = { toast, http, modal, forms, loading };

// --- Mobile sidebar toggle (works without a framework) ---
function initSidebar() {
  const sidebar = document.querySelector('.sidebar');
  const backdrop = document.querySelector('.sidebar-backdrop');
  document.querySelectorAll('[data-sidebar-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      sidebar?.classList.toggle('is-open');
      backdrop?.classList.toggle('is-open');
    });
  });
  backdrop?.addEventListener('click', () => {
    sidebar?.classList.remove('is-open');
    backdrop?.classList.remove('is-open');
  });
}

// --- Boot ---
document.addEventListener('DOMContentLoaded', () => {
  initTheme();
  initSidebar();

  // Topbar search (present on every dashboard page; self-guards if absent).
  if (document.querySelector('[data-topbar-search]')) {
    import('./modules/topbarSearch').then((m) => m.initTopbarSearch());
  }

  if (document.querySelector('[data-cat-chip]')) {
import('./modules/categoryHighlight').then((m) => m.initCategoryHighlight());
}

  // Declarative themed confirmations (replaces native confirm()).
  import('./modules/confirms').then((m) => m.initConfirms());

  // Show/hide password toggles on any .pw-field wrapper (auth screens).
  if (document.querySelector('.pw-field')) {
    import('./modules/passwordToggle').then((m) => m.initPasswordToggle());
  }

  // Player-facing "propose result" + "predict score" drawers on match cards.
  if (document.querySelector('[data-propose-match], [data-predict-match]')) {
    import('./modules/matchPropose').then((m) => m.initMatchPropose());
  }

  // Expose the themed confirm for inline page scripts that need it.
  window.tcConfirm = modal.confirm;

  // Feature module: group builder (only on the groups page).
  if (document.querySelector('[data-group-board]')) {
    import('./modules/groupBuilder').then((m) => m.initGroupBuilder());
    import('./modules/groupReorder').then((m) => m.initGroupReorder());
  }
  if (document.querySelector('[data-bracket-preview]')) {
    import('./modules/bracketPreview').then((m) => m.initBracketPreview());
  }

  // Feature module: reorder groups / rename letters (groups page, always on —
  // works on started tournaments since it never moves matches).
  if (document.querySelector('[data-group-letters]')) {
    import('./modules/groupLetters').then((m) => m.initGroupLetters());
  }

  // Category edit: themed confirm before a format change wipes the structure.
  if (document.getElementById('categoryEditForm')) {
    import('./modules/categoryFormatConfirm').then((m) => m.initCategoryFormatConfirm());
  }

  // Feature module: scheduling board (only on the calendar page).
  if (document.querySelector('[data-sched-board]')) {
    import('./modules/schedule').then((m) => m.initSchedule());
    if (document.querySelector('[data-player-badges]')) {
      import('./modules/playerBadges').then((m) => m.initPlayerBadges());
    }
  }

  // Feature module: bracket results (tap a bracket match to score).
  if (document.querySelector('[data-bracket-board]')) {
    import('./modules/bracketResults').then((m) => m.initBracketResults());
    import('./modules/bracketSwap').then((m) => m.initBracketSwap());
  }

  // Feature module: agile score entry (results page).
  if (document.querySelector('[data-score-input]')) {
    import('./modules/scoreEntry').then((m) => m.initScoreEntry());
  }

  // Feature module: public pages (auto-refresh, share, QR).
  if (document.querySelector('[data-auto-refresh], [data-share], [data-qr]')) {
    import('./modules/publicPages').then((m) => m.initPublicPages());
  }

  // Feature module: public ranking — instant category switch + name search.
  // Its own gate: the ranking page has no auto-refresh/share/QR, so it is not
  // covered by the public-pages gate above.
  if (document.querySelector('[data-ranking-filter]')) {
    import('./modules/rankingFilter').then((m) => m.initRankingFilter());
  }
  if (document.querySelector('[data-changes-url]')) {
    import('./modules/publicChanges').then((m) => m.initPublicChanges());
  }
  // Feature module: shareable match result image.
  if (document.querySelector('[data-share-match]')) {
    import('./modules/matchShare').then((m) => m.initMatchShare());
  }
  if (document.querySelector('[data-validate-schedule]')) {
    initScheduleValidation();
  }
  if (document.querySelector('[data-conflicts-url]')) {
    import('./modules/scheduleConflicts').then((m) => m.initScheduleConflicts());
  }
  if (document.querySelector('[data-display-board]')) {
    import('./modules/displayBoard').then((m) => m.initDisplayBoard());
  }
  if (document.querySelector('[data-venues-root]')) {
    import('./modules/courtSchedule').then((m) => m.initCourtSchedule());
  }

  // Feature module: mesa de control (event-day board).
  if (document.querySelector('[data-control-board]')) {
    import('./modules/mesaControl').then((m) => m.initMesaControl());
  }

  registerPlayersSheet(Alpine);

  registerTiebreakOrder(Alpine);

  Alpine.start();
});