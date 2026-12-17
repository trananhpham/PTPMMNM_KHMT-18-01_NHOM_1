/**
 * Keep Mates Isometric 3D Diagonal Folder Stack — Hover-Only Interactive Scrub Engine
 * -----------------------------------------------------------------------------------
 * - ZERO auto-drift, ZERO movement during normal page scroll (0.0% idle CPU/GPU!).
 * - Moves ONLY when the pointer is directly over the folder stack (wheel scrub or drag)
 *   or when stepping via the < / > buttons.
 * - Releases vertical scroll seamlessly back to the page at start/end boundaries so
 *   scrolling never feels trapped.
 */
(function () {
  'use strict';

  var section = document.getElementById('collections-showcase');
  var runway = document.getElementById('a24-folder-runway');
  if (!section || !runway) return;

  var cards = runway.querySelectorAll('.km-folder');
  var count = cards.length;
  if (count === 0) return;

  var albums = [];
  for (var i = 0; i < count; i++) {
    albums.push({
      el: cards[i],
      title: cards[i].getAttribute('data-title') || '',
      category: cards[i].getAttribute('data-category') || '',
      count: cards[i].getAttribute('data-count') || '0',
      href: cards[i].getAttribute('data-href') || '/gallery',
      tab: cards[i].getAttribute('data-tab') || '#10B981'
    });
  }

  var elDot = document.getElementById('km-act-dot');
  var elTitle = document.getElementById('km-act-title');
  var elMeta = document.getElementById('km-act-meta');
  var elOpen = document.getElementById('km-act-open');
  var prevBtn = document.getElementById('a24-prev-btn');
  var nextBtn = document.getElementById('a24-next-btn');

  var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Starts cleanly right at ALBUM 01 in front-center spotlight -> cascades cleanly up-right!
  var initialPos = 0;
  var currentPos = initialPos;
  var targetPos = initialPos;

  var isDragging = false;
  var activePointerId = null;
  var lastX = 0;
  var lastY = 0;
  var dragDist = 0;
  var touchAxis = ''; // '' | 'x' | 'y'
  var hoveredIdx = -1;
  var displayedIdx = -1;

  var viewW = 1440;
  var viewH = 780;
  var rafId = 0;
  var lastFrame = 0;

  function clampPos(v) {
    return Math.max(0, Math.min(count - 1, v));
  }

  function updateActivePill(idx) {
    if (idx === displayedIdx || !albums[idx]) return;
    displayedIdx = idx;
    var a = albums[idx];
    if (elDot) elDot.style.backgroundColor = a.tab;
    if (elTitle) elTitle.textContent = a.title;
    if (elMeta) elMeta.textContent = a.count + ' ảnh thực tế · ' + a.category;
    if (elOpen) elOpen.href = a.href;
  }

  function measure() {
    viewW = runway.clientWidth || window.innerWidth || 1440;
    viewH = runway.clientHeight || 780;
  }

  function layoutStack() {
    var isDesktop = viewW >= 1024;
    var isMobile = viewW < 640;

    // Desktop: ALBUM 01 sits right in front-center spotlight & cascades cleanly up-right
    // Tablet & Mobile: anchor ALBUM 01 lower-left so 6+ trailing folders climb cleanly inside runway height!
    var cx = isDesktop ? viewW * 0.54 : (isMobile ? viewW * 0.30 : viewW * 0.30);
    var cy = isDesktop ? viewH * 0.56 : (isMobile ? viewH * 0.68 : viewH * 0.68);

    var stepX = isMobile ? 48 : (isDesktop ? 74 : 62);
    var stepY = isMobile ? -20 : (isDesktop ? -39 : -28);

    var cardW = isMobile ? 176 : (isDesktop ? 248 : 205);
    var cardH = isMobile ? 148 : (isDesktop ? 206 : 172);
    var maxSpan = isDesktop ? 13.5 : (isMobile ? 7.5 : 9.5);

    var closestIdx = Math.round(clampPos(currentPos));

    for (var i = 0; i < count; i++) {
      var d = i - currentPos;
      var absD = d < 0 ? -d : d;
      var el = albums[i].el;

      if (absD > maxSpan) {
        if (el.style.visibility !== 'hidden') {
          el.style.visibility = 'hidden';
          el.style.opacity = '0';
        }
        continue;
      }

      var partShift = 0;
      if (hoveredIdx >= 0 && i !== hoveredIdx) {
        var hd = i - hoveredIdx;
        if (Math.abs(hd) <= 3) {
          partShift = (hd > 0 ? 1 : -1) * (1 - Math.abs(hd) / 3.5) * 28;
        }
      }

      var scale = 1.0 - d * 0.018;
      if (scale < 0.72) scale = 0.72;
      else if (scale > 1.14) scale = 1.14;

      var x = cx + d * stepX + partShift - cardW * 0.5;
      var y = cy + d * stepY + partShift * -0.52 - cardH * 0.5;
      var alpha = absD > maxSpan - 1.2 ? Math.max(0, (maxSpan - absD) / 1.2) : 1;
      var zIdx = (i === hoveredIdx) ? 75 : (60 - i);

      el.style.visibility = 'visible';
      el.style.zIndex = String(zIdx);
      el.style.opacity = alpha.toFixed(3);
      el.style.transform =
        'translate3d(' + x.toFixed(2) + 'px,' + y.toFixed(2) + 'px,0) scale(' + scale.toFixed(3) + ')';
      el.classList.toggle('is-active', i === closestIdx && hoveredIdx < 0);
    }

    var focusIdx = hoveredIdx >= 0 ? hoveredIdx : closestIdx;
    updateActivePill(focusIdx);
  }

  function startLoop() {
    if (rafId) return;
    if (reducedMotion) {
      currentPos = targetPos;
      layoutStack();
      return;
    }
    runway.classList.add('is-scrubbing');
    lastFrame = performance.now();
    rafId = requestAnimationFrame(tick);
  }

  function tick(now) {
    rafId = 0;
    var dt = Math.min(0.05, Math.max(0.004, (now - lastFrame) * 0.001));
    lastFrame = now;

    var diff = targetPos - currentPos;
    if (Math.abs(diff) > 0.002) {
      currentPos += diff * (1 - Math.exp(-10.5 * dt));
      layoutStack();
      rafId = requestAnimationFrame(tick);
    } else {
      currentPos = targetPos;
      layoutStack();
      if (!isDragging) runway.classList.remove('is-scrubbing');
    }
  }

  // Pointer drag: on Mouse ONLY when starting directly on a folder; on Touch allow horizontal swipe across runway
  runway.addEventListener('pointerdown', function (e) {
    var isTouch = e.pointerType === 'touch';
    if (!isTouch) {
      if (e.button !== 0) return;
      if (!e.target || !e.target.closest('.km-folder')) return;
    }
    isDragging = true;
    activePointerId = e.pointerId;
    lastX = e.clientX;
    lastY = e.clientY;
    dragDist = 0;
    touchAxis = isTouch ? '' : 'x';
  });

  window.addEventListener('pointermove', function (e) {
    if (!isDragging || e.pointerId !== activePointerId) return;
    var dx = e.clientX - lastX;
    var dy = e.clientY - lastY;

    // On touch devices, wait for intent so vertical page scrolling is never hijacked
    if (touchAxis === '') {
      if (Math.abs(dx) < 5 && Math.abs(dy) < 5) return;
      if (Math.abs(dy) > Math.abs(dx)) {
        isDragging = false;
        activePointerId = null;
        return;
      }
      touchAxis = 'x';
    }

    lastX = e.clientX;
    lastY = e.clientY;
    dragDist += Math.abs(dx);
    targetPos = clampPos(targetPos - dx / 92);
    startLoop();
  }, { passive: true });

  function endDrag(e) {
    if (!isDragging || (e && e.pointerId !== undefined && e.pointerId !== activePointerId)) return;
    isDragging = false;
    activePointerId = null;
    touchAxis = '';
    if (!rafId) runway.classList.remove('is-scrubbing');
  }
  window.addEventListener('pointerup', endDrag);
  window.addEventListener('pointercancel', endDrag);

  // Wheel scrub ONLY when pointer is directly hovering over a folder in the diagonal stack!
  // Outside the folder stack, normal webpage scroll is untouched and folders stay 100% still.
  runway.addEventListener('wheel', function (e) {
    var overFolder = hoveredIdx >= 0 || (e.target && e.target.closest('.km-folder'));
    if (!overFolder) return;

    var delta = Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : e.deltaY;
    if (delta === 0) return;

    // Release scroll cleanly back to page at stack boundaries so user is never trapped
    var atStart = targetPos <= 0.01 && delta < 0;
    var atEnd = targetPos >= count - 1.01 && delta > 0;
    if (atStart || atEnd) return;

    e.preventDefault();
    targetPos = clampPos(targetPos + delta * 0.0085);
    startLoop();
  }, { passive: false });

  // Hover lift-out & click-to-open on each standing folder
  for (var k = 0; k < count; k++) {
    (function (idx) {
      var el = albums[idx].el;
      el.addEventListener('mouseenter', function () {
        hoveredIdx = idx;
        layoutStack();
      });
      el.addEventListener('mouseleave', function () {
        if (hoveredIdx === idx) {
          hoveredIdx = -1;
          layoutStack();
        }
      });
      el.addEventListener('focus', function () {
        hoveredIdx = idx;
        targetPos = clampPos(idx);
        startLoop();
      });
      el.addEventListener('click', function () {
        if (dragDist > 8) return;
        window.location.href = albums[idx].href;
      });
    })(k);
  }

  if (prevBtn) {
    prevBtn.addEventListener('click', function () {
      targetPos = clampPos(Math.round(targetPos) - 1);
      startLoop();
    });
  }

  if (nextBtn) {
    nextBtn.addEventListener('click', function () {
      targetPos = clampPos(Math.round(targetPos) + 1);
      startLoop();
    });
  }

  var resizeTimer = 0;
  function onResize() {
    if (resizeTimer) clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      resizeTimer = 0;
      measure();
      layoutStack();
    }, 60);
  }

  measure();
  layoutStack();

  if (typeof ResizeObserver !== 'undefined') {
    new ResizeObserver(onResize).observe(runway);
  } else {
    window.addEventListener('resize', onResize, { passive: true });
  }
})();
