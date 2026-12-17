/**
 * Landing Page Core UI Controller (Lightweight, Modular, Zero Idle CPU)
 * ---------------------------------------------------------------------
 * Cleanly separates shared UI behaviors from heavy rendering engines:
 *   1. Mobile Frosted Glass Nav toggle (with outside-click & Escape dismiss)
 *   2. Desktop Liquid Glass Navbar GPU sliding hover indicator
 *   3. Zero-CLS Hero Typewriter state machine (grapheme-safe, offscreen-paused)
 *   4. Section 2 (.arch-motion-card) offscreen & tab-hidden GPU pause controller
 */
(function () {
  'use strict';

  var prefersReducedMotion =
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // =========================================================================
  // 1. MOBILE GLASS NAVIGATION SHEET
  // =========================================================================
  var mobileBtn = document.getElementById('yohaku-mobile-btn');
  var mobileNav = document.getElementById('yohaku-mobile-nav');
  if (mobileBtn && mobileNav) {
    function setMobileMenu(open) {
      mobileNav.hidden = !open;
      mobileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    mobileBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      setMobileMenu(mobileNav.hidden);
    });

    mobileNav.addEventListener('click', function (e) {
      if (e.target && e.target.closest('a')) {
        setMobileMenu(false);
      }
    });

    document.addEventListener('click', function (e) {
      if (!mobileNav.hidden && !mobileNav.contains(e.target) && !mobileBtn.contains(e.target)) {
        setMobileMenu(false);
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !mobileNav.hidden) {
        setMobileMenu(false);
        mobileBtn.focus();
      }
    });
  }

  // =========================================================================
  // 2. DESKTOP FLOATING GLASSMORPHISM NAVBAR — GPU SLIDING HOVER PILL
  // =========================================================================
  var glassNav = document.getElementById('glass-nav-bar');
  var glassInd = document.getElementById('glass-nav-indicator');
  if (glassNav && glassInd) {
    var navLinks = glassNav.querySelectorAll('.glass-nav-link');

    function moveGlassPill(el) {
      glassInd.style.width = el.offsetWidth + 'px';
      glassInd.style.transform = 'translate3d(' + el.offsetLeft + 'px, 0, 0)';
      glassInd.classList.add('is-visible');
    }

    for (var i = 0; i < navLinks.length; i++) {
      navLinks[i].addEventListener('mouseenter', function () { moveGlassPill(this); });
      navLinks[i].addEventListener('focus', function () { moveGlassPill(this); });
    }

    glassNav.addEventListener('mouseleave', function () {
      glassInd.classList.remove('is-visible');
    });

    glassNav.addEventListener('focusout', function (e) {
      if (!glassNav.contains(e.relatedTarget)) {
        glassInd.classList.remove('is-visible');
      }
    });
  }

  // =========================================================================
  // 3. HERO ZERO-CLS TYPEWRITER STATE MACHINE (Grapheme-safe, Offscreen-paused)
  // =========================================================================
  var twEl = document.getElementById('hero-typewriter');
  var twCaret = document.getElementById('hero-tw-caret');
  var heroTop = document.getElementById('hero-top');
  if (twEl && !prefersReducedMotion) {
    var phrases = [];
    try {
      phrases = JSON.parse(twEl.getAttribute('data-phrases') || '[]');
    } catch (_) {
      phrases = [];
    }

    if (phrases.length > 1) {
      var graphemes = phrases.map(function (s) { return Array.from(String(s)); });
      var phraseIdx = 0;
      var charLen = graphemes[0].length;
      var phase = 'hold'; // 'type' | 'hold' | 'delete' | 'gap'
      var timerId = 0;
      var inView = true;
      var tabVisible = !document.hidden;

      function setTypingCaret(active) {
        if (twCaret) twCaret.classList.toggle('is-typing', active);
      }

      function clearTwTimer() {
        if (timerId) {
          clearTimeout(timerId);
          timerId = 0;
        }
      }

      function scheduleTw(ms) {
        clearTwTimer();
        if (!inView || !tabVisible) return;
        timerId = setTimeout(stepTw, ms);
      }

      function stepTw() {
        timerId = 0;
        if (!inView || !tabVisible) return;
        var chars = graphemes[phraseIdx];

        if (phase === 'hold') {
          phase = 'delete';
          setTypingCaret(true);
          scheduleTw(34);
          return;
        }

        if (phase === 'delete') {
          if (charLen > 0) {
            charLen--;
            twEl.textContent = chars.slice(0, charLen).join('');
            scheduleTw(26 + ((charLen * 7) % 14));
          } else {
            phraseIdx = (phraseIdx + 1) % graphemes.length;
            phase = 'gap';
            setTypingCaret(false);
            scheduleTw(340);
          }
          return;
        }

        if (phase === 'gap') {
          phase = 'type';
          setTypingCaret(true);
          scheduleTw(55);
          return;
        }

        // 'type'
        if (charLen < chars.length) {
          var ch = chars[charLen];
          charLen++;
          twEl.textContent = chars.slice(0, charLen).join('');
          var cadence = (ch === ' ' || ch === '.' || ch === ',') ? 92 : 48 + ((charLen * 13) % 28);
          scheduleTw(cadence);
        } else {
          phase = 'hold';
          setTypingCaret(false);
          scheduleTw(2300);
        }
      }

      if (typeof IntersectionObserver !== 'undefined' && heroTop) {
        new IntersectionObserver(function (entries) {
          inView = Boolean(entries[0] && entries[0].isIntersecting);
          if (inView && tabVisible && !timerId) scheduleTw(320);
          else if (!inView) clearTwTimer();
        }, { threshold: 0.05 }).observe(heroTop);
      }

      document.addEventListener('visibilitychange', function () {
        tabVisible = !document.hidden;
        if (inView && tabVisible && !timerId) scheduleTw(320);
        else if (!tabVisible) clearTwTimer();
      });

      setTypingCaret(false);
      scheduleTw(1800);
    }
  }

  // =========================================================================
  // 4. SECTION 2 GPU MOTION CARDS — STRICT OFFSCREEN & TAB-HIDDEN PAUSE
  // =========================================================================
  var archCards = document.querySelectorAll('.arch-motion-card');
  if (archCards.length) {
    var visibleCards = new Set();

    function syncArchPlayback() {
      var allowPlay = !document.hidden;
      for (var k = 0; k < archCards.length; k++) {
        var card = archCards[k];
        card.classList.toggle('is-inview', allowPlay && visibleCards.has(card));
      }
    }

    if (typeof IntersectionObserver !== 'undefined') {
      var archObs = new IntersectionObserver(function (entries) {
        for (var j = 0; j < entries.length; j++) {
          if (entries[j].isIntersecting) visibleCards.add(entries[j].target);
          else visibleCards.delete(entries[j].target);
        }
        syncArchPlayback();
      }, { threshold: 0.06 });

      for (var m = 0; m < archCards.length; m++) {
        archObs.observe(archCards[m]);
      }

      document.addEventListener('visibilitychange', syncArchPlayback);
    } else {
      for (var n = 0; n < archCards.length; n++) {
        archCards[n].classList.add('is-inview');
      }
    }
  }
})();
