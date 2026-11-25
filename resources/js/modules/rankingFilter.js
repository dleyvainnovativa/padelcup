// Public ranking page: instant category switching + accent-insensitive name search.
//
// Progressive enhancement. The category chips are real ?cat= links that work
// server-side with JS off; here we intercept them to swap the pre-rendered
// per-category boards without a reload. The search box is hidden until this
// runs, then filters the rows of the *visible* board, ignoring accents and
// case ("nicolas" matches "Nicolás").

export function initRankingFilter() {
  const root = document.querySelector('[data-ranking-filter]');
  if (!root) return;

  const boards = Array.from(root.querySelectorAll('[data-cat-board]'));
  if (!boards.length) return;

  const chips = Array.from(root.querySelectorAll('[data-cat-filter]'));
  const searchWrap = root.querySelector('[data-ranking-search-wrap]');
  const input = root.querySelector('[data-ranking-search]');
  const clearBtn = root.querySelector('[data-ranking-search-clear]');
  const scopeLabel = root.querySelector('[data-ranking-scope-label]');

  // Strip diacritics + lowercase. "Nicolás" -> "nicolas".
  const norm = (s) =>
    (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

  // Precompute each row's normalized name once (not on every keystroke).
  boards.forEach((board) => {
    board.querySelectorAll('.pub-rank__row').forEach((row) => {
      const nameEl = row.querySelector('.pub-rank__name');
      row._searchName = norm(nameEl ? nameEl.textContent : '');
    });
  });

  const activeChip = chips.find((c) => c.classList.contains('is-active'));
  let activeCat = (activeChip && activeChip.dataset.catFilter) || 'all';

  const visibleBoard = () =>
    boards.find((b) => b.dataset.catBoard === activeCat) || boards[0];

  function applySearch() {
    const q = norm(input ? input.value : '');
    const board = visibleBoard();
    if (!board) return;
    let shown = 0;
    board.querySelectorAll('.pub-rank__row').forEach((row) => {
      const match = !q || row._searchName.indexOf(q) !== -1;
      row.hidden = !match;
      if (match) shown += 1;
    });
    const none = board.querySelector('[data-ranking-noresults]');
    if (none) none.hidden = !(q && shown === 0);
    if (clearBtn) clearBtn.hidden = !q;
  }

  function showCat(cat) {
    activeCat = cat;
    boards.forEach((b) => { b.hidden = b.dataset.catBoard !== cat; });
    chips.forEach((c) => c.classList.toggle('is-active', c.dataset.catFilter === cat));
    if (scopeLabel) {
      const chip = chips.find((c) => c.dataset.catFilter === cat);
      const label = chip ? chip.dataset.catLabel : 'General';
      scopeLabel.textContent = label && label !== 'General' ? ' · ' + label : '';
    }
    applySearch(); // re-filter the newly shown board with the current query
    try {
      const url = new URL(location.href);
      if (cat === 'all') url.searchParams.delete('cat');
      else url.searchParams.set('cat', cat);
      history.replaceState(null, '', url);
    } catch (e) { /* ignore */ }
  }

  chips.forEach((chip) => {
    chip.addEventListener('click', (e) => {
      if (!chip.dataset.catFilter) return; // e.g. the "Resumen" link navigates normally
      e.preventDefault();
      showCat(chip.dataset.catFilter);
    });
  });

  // Reveal search only if there is anything to search.
  const anyRows = boards.some((b) => b.querySelector('.pub-rank__row'));
  if (searchWrap && anyRows) searchWrap.hidden = false;

  if (input) input.addEventListener('input', applySearch);
  if (clearBtn) {
    clearBtn.addEventListener('click', () => {
      if (input) { input.value = ''; input.focus(); }
      applySearch();
    });
  }
}
