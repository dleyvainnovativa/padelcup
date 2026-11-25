// Ads carousel — gentle auto-slide, keeps each ad's current size.
//
// Works on the existing markup: .pub-ads__track[data-ad-carousel] containing
// .pub-ad children. It does NOT resize anything — it turns the track into a
// horizontally scrolling row and advances it on a timer, so several ads at their
// current size slide across, rather than one big ad at a time.
//
// - Always manually scrollable (thin scrollbar).
// - If the user manually scrolls (wheel / touch / drag), autoplay STOPS
//   permanently for this page load and hands control to the user.
// - Pauses (temporarily) on hover and when the tab is hidden.
// - Respects prefers-reduced-motion (no auto-slide; manual scroll only).
// - Does nothing if there's only one ad.
// - Loops seamlessly by cloning the leading ads onto the end.

export function initAdCarousel() {
  document.querySelectorAll('[data-ad-carousel]').forEach((track) =>
    setupTrack(track, { itemClass: 'pub-ad', cloneClass: 'pub-ad--clone', scrollClass: 'pub-ads__track--carousel' })
  );
}

// Count an ad impression when its slide is actually shown (≥50% visible).
// Fires a GET beacon to the per-tournament impression endpoint, once per ad.
// Because public pages auto-refresh every ~60s, a raw count would inflate on an
// idle tab, so each ad is throttled to once per 30 min per browser (aligns with
// the ~30-min session window). Clones made by the carousel are skipped.
export function initAdImpressions() {
  const ads = document.querySelectorAll(
    '.pub-ad[data-ad-impression]:not(.pub-ad--clone):not([data-clone])'
  );
  if (!ads.length || !('IntersectionObserver' in window)) return;

  const THROTTLE_MS = 30 * 60 * 1000;
  const throttled = (url) => {
    try {
      const k = 'adimp:' + url;
      const last = +(localStorage.getItem(k) || 0);
      if (Date.now() - last < THROTTLE_MS) return true;
      localStorage.setItem(k, String(Date.now()));
      return false;
    } catch {
      return false; // storage blocked → just count it
    }
  };
  const beacon = (url) => {
    try {
      fetch(url, { method: 'GET', keepalive: true, cache: 'no-store' });
    } catch {
      new Image().src = url;
    }
  };

  const io = new IntersectionObserver(
    (entries) => {
      entries.forEach((e) => {
        if (!e.isIntersecting || e.intersectionRatio < 0.5) return;
        io.unobserve(e.target);
        const url = e.target.getAttribute('data-ad-impression');
        if (url && !throttled(url)) beacon(url);
      });
    },
    { threshold: [0.5] }
  );

  ads.forEach((el) => io.observe(el));
}

// Sponsors reuse the exact same logic — just different item/clone classes.
export function initSponsorCarousel() {
  document.querySelectorAll('[data-sponsor-carousel]').forEach((track) =>
    setupTrack(track, { itemClass: 'pub-sponsor', cloneClass: 'pub-sponsor--clone', scrollClass: 'pub-sponsors__track--carousel' })
  );
}

function setupTrack(track, opts) {
  const { itemClass, cloneClass, scrollClass } = opts;
  const ads = Array.from(track.children).filter((c) => c.classList.contains(itemClass));
  if (ads.length <= 1) return; // nothing to rotate

  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Always a horizontal, MANUALLY scrollable row — without changing item sizes.
  track.style.display = 'flex';
  track.style.overflowX = 'auto';
  track.style.scrollBehavior = 'smooth';
  track.style.gap = track.style.gap || '12px';
  track.classList.add(scrollClass); // for the thin-scrollbar CSS
  ads.forEach((ad) => { ad.style.flex = ad.style.flex || '0 0 auto'; });

  if (reduce) return; // reduced motion: manual scroll only, no autoplay

  // Clone leading items to the end so the auto-loop is seamless.
  ads.forEach((ad) => {
    const c = ad.cloneNode(true);
    c.setAttribute('aria-hidden', 'true');
    c.dataset.clone = '1';
    c.classList.add(cloneClass);
    track.appendChild(c);
  });

  let stopped = false;   // permanent: user took manual control
  let paused = false;    // temporary: hover / tab hidden
  let idx = 0;
  const STEP_MS = 2000;
  let timer = null;

  // --- Permanent stop on a genuine USER gesture ---------------------
  // IMPORTANT: listen for real input (wheel / touch / pointer drag), NOT the
  // generic 'scroll' event — autoplay's own scrollTo() fires 'scroll' too and
  // would otherwise make autoplay stop itself on the first tick.
  const stop = () => {
    if (stopped) return;
    stopped = true;
    document.querySelectorAll('.' + cloneClass).forEach((t) => t.classList.add('d-none'));
    if (timer) { clearInterval(timer); timer = null; }
    // Leave the current scroll position as-is; the cloned ads just look like the
    // set repeating, which is fine for manual browsing.
  };
  track.addEventListener('wheel', stop, { passive: true });
  track.addEventListener('touchmove', stop, { passive: true });
  track.addEventListener('pointerdown', (e) => {
    // Pointer press for scrollbar drag / drag-scroll = manual control.
    if (e.pointerType === 'mouse' && e.button !== 0) return;
    stop();
  }, { passive: true });
  // Keyboard scrolling (arrows/space) while the track is focused.
  track.addEventListener('keydown', (e) => {
    if (['ArrowLeft', 'ArrowRight', 'Home', 'End', 'PageUp', 'PageDown', ' '].includes(e.key)) stop();
  });

  // --- Temporary pause (hover) -------------------------------------
  track.addEventListener('mouseenter', () => { paused = true; });
  track.addEventListener('mouseleave', () => { paused = false; });

  const advance = () => {
    if (stopped || paused || document.hidden) return;
    idx++;
    const target = ads[0].offsetWidth + gapPx(track);
    track.scrollTo({ left: track.scrollLeft + target, behavior: 'smooth' });

    // When we've scrolled past the original set into the clones, jump back to the
    // start with no animation so the loop is invisible.
    if (idx >= ads.length) {
      setTimeout(() => {
        if (stopped) return; // user grabbed it mid-loop — don't yank them back
        track.style.scrollBehavior = 'auto';
        track.scrollTo({ left: 0 });
        track.style.scrollBehavior = 'smooth';
        idx = 0;
      }, 600);
    }
  };

  timer = setInterval(advance, STEP_MS);

  // Pause when the tab is hidden; resume only if the user hasn't taken over.
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      if (timer) { clearInterval(timer); timer = null; }
    } else if (!stopped && !timer) {
      timer = setInterval(advance, STEP_MS);
    }
  });
}

function gapPx(el) {
  const g = parseInt(getComputedStyle(el).columnGap || getComputedStyle(el).gap || '0', 10);
  return Number.isFinite(g) ? g : 0;
}