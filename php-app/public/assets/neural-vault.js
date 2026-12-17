/**
 * Scroll-Triggered Burst + Shared-Element FLIP Satellite-to-Spotlight Engine
 * --------------------------------------------------------------------------
 * Engineered for razor-smooth 60/120fps on weak PCs with ZERO idle CPU:
 *   1. Scroll-Triggered Constellation Burst: whenever #featured-gallery enters the
 *      viewport (including scrolling away & back), all 35 rectangular satellites
 *      smoothly burst outward from center over 820ms using sub-pixel floating-point
 *      coordinates, then LOCK COMPLETELY STILL (zero continuous drift/jitter!).
 *   2. Shared-Element FLIP Morph Transition (740ms):
 *      - The incoming satellite physically lifts from its exact constellation slot
 *        and glides + zooms smoothly into the exact 4:3 rectangular spotlight box!
 *      - Simultaneously, the outgoing spotlight photo shrinks + glides back into
 *        its own constellation slot!
 *      - All other 34 satellites stay rock-solid still, while the dominant-color
 *        volumetric aura smoothly crossfades in lockstep.
 *   3. 3-Layer Algorithmic Vector-Search Text Decode:
 *      - Live floating-point vector coordinates cycle & lock onto target vector,
 *        followed by scattered-glyph decode for title & Vietnamese description.
 *   4. Strict 0.0% idle CPU/GPU once burst, FLIP flight, and decode settle!
 */
(function () {
  'use strict';

  var section = document.getElementById('featured-gallery');
  var stage = document.getElementById('neural-vault-stage');
  var canvas = document.getElementById('neural-vault-canvas');
  var spotCard = document.getElementById('nv-spotlight-card');
  var spotMedia = document.getElementById('nv-spot-link');
  var spotImg = document.getElementById('nv-spot-img');
  var spotVec = document.getElementById('nv-spot-vec');
  var spotTitle = document.getElementById('nv-spot-title');
  var spotDesc = document.getElementById('nv-spot-desc');
  var spotAuthor = document.getElementById('nv-spot-author');
  var spotLicense = document.getElementById('nv-spot-license');
  var spotDetailLink = document.getElementById('nv-center-link');
  if (!section || !stage || !canvas) return;

  var ctx = canvas.getContext('2d', { alpha: false });
  if (!ctx) return;

  var rawNodes = [];
  try {
    rawNodes = JSON.parse(stage.getAttribute('data-nodes') || '[]');
  } catch (_) {
    rawNodes = [];
  }
  var count = rawNodes.length;
  if (count === 0) return;

  var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var SCRAMBLE_CHARS = 'abcdefghijklmnopqrstuvwxyz0123456789._-+[]#%';

  var FALLBACK_PALETTES = [
    [[192, 54, 78],  [112, 32, 82]],
    [[58, 118, 224], [138, 66, 198]],
    [[212, 112, 38], [164, 134, 42]],
    [[42, 152, 132], [58, 92, 196]],
    [[182, 66, 128], [68, 96, 214]],
    [[168, 122, 46], [54, 128, 98]]
  ];

  // =========================================================================
  // 3-LAYER ALGORITHMIC VECTOR-SEARCH TEXT DECODE
  // =========================================================================
  var decodeRaf = 0;
  function runAlgorithmicTextDecode(vecStr, titleStr, descStr) {
    if (decodeRaf) {
      cancelAnimationFrame(decodeRaf);
      decodeRaf = 0;
    }
    if (reducedMotion) {
      if (spotVec) spotVec.textContent = 'SIGLIP 768D · ' + vecStr;
      if (spotTitle) spotTitle.textContent = titleStr;
      if (spotDesc) spotDesc.textContent = descStr;
      return;
    }

    var tChars = Array.from(titleStr);
    var dChars = Array.from(descStr);
    var tThresh = tChars.map(function (_, k) { return 0.08 + (((k * 47 + 13) % 100) / 100) * 0.76; });
    var dThresh = dChars.map(function (_, k) { return 0.14 + (((k * 59 + 23) % 100) / 100) * 0.80; });
    var start = performance.now();
    var totalDur = 980;

    function scrambleArr(arr, thresh, prog, seed) {
      var out = '';
      for (var k = 0; k < arr.length; k++) {
        var ch = arr[k];
        if (ch === ' ' || ch === ',' || ch === '.') {
          out += ch;
        } else if (prog >= thresh[k]) {
          out += ch;
        } else if (prog >= thresh[k] - 0.24) {
          out += SCRAMBLE_CHARS[(k * 13 + seed) % SCRAMBLE_CHARS.length];
        } else {
          out += '\u00A0';
        }
      }
      return out;
    }

    function fmtRandFloat(seed) {
      var v = Math.sin(seed * 12.9898) * 43758.5453;
      var f = ((v - Math.floor(v)) * 1.98 - 0.99);
      return (f >= 0 ? ' ' : '') + f.toFixed(2);
    }

    function stepDecode(now) {
      var elapsed = now - start;
      var p = Math.min(1, elapsed / totalDur);
      var tick = Math.floor(elapsed / 32);

      if (spotVec) {
        if (p < 0.70) {
          spotVec.textContent =
            'SIGLIP 768D · [' +
            fmtRandFloat(tick + 1.1) + ',' +
            fmtRandFloat(tick + 7.3) + ',' +
            fmtRandFloat(tick + 19.7) + ']';
        } else {
          spotVec.textContent = 'SIGLIP 768D · ' + vecStr;
        }
      }
      if (spotTitle) {
        spotTitle.textContent = p >= 0.88 ? titleStr : scrambleArr(tChars, tThresh, p / 0.88, tick);
      }
      if (spotDesc) {
        spotDesc.textContent = p >= 1 ? descStr : scrambleArr(dChars, dThresh, p, tick + 5);
      }

      if (p < 1 && isInViewport && isPageVisible) {
        decodeRaf = requestAnimationFrame(stepDecode);
      } else {
        decodeRaf = 0;
        if (spotVec) spotVec.textContent = 'SIGLIP 768D · ' + vecStr;
        if (spotTitle) spotTitle.textContent = titleStr;
        if (spotDesc) spotDesc.textContent = descStr;
      }
    }

    decodeRaf = requestAnimationFrame(stepDecode);
  }

  // =========================================================================
  // IMAGE PALETTE EXTRACTION & HIGH-RES + BOKEH BITMAP CACHING
  // =========================================================================
  function extractPalette(img, fallbackIdx) {
    var fbPair = FALLBACK_PALETTES[fallbackIdx % FALLBACK_PALETTES.length];
    try {
      var tiny = document.createElement('canvas');
      tiny.width = 8;
      tiny.height = 8;
      var tctx = tiny.getContext('2d');
      tctx.drawImage(img, 0, 0, 8, 8);
      var data = tctx.getImageData(0, 0, 8, 8).data;
      var r1 = 0, g1 = 0, b1 = 0, w1 = 0;
      var r2 = 0, g2 = 0, b2 = 0, w2 = 0;
      for (var p = 0; p < data.length; p += 4) {
        var r = data[p], g = data[p + 1], b = data[p + 2];
        var mx = Math.max(r, g, b), mn = Math.min(r, g, b);
        var sat = mx > 0 ? (mx - mn) / mx : 0;
        var lum = (r + g + b) / 3;
        var weight = 0.2 + sat * 2.8 + (lum > 36 && lum < 232 ? 0.5 : 0.08);
        if (p < data.length * 0.5) {
          r1 += r * weight; g1 += g * weight; b1 += b * weight; w1 += weight;
        } else {
          r2 += r * weight; g2 += g * weight; b2 += b * weight; w2 += weight;
        }
      }
      function boost(r, g, b, fb) {
        var rn = r / 255, gn = g / 255, bn = b / 255;
        var mx = Math.max(rn, gn, bn), mn = Math.min(rn, gn, bn);
        var d = mx - mn;
        if (d < 0.08) return fb;
        var h = 0;
        if (mx === rn) h = ((gn - bn) / d + (gn < bn ? 6 : 0)) / 6;
        else if (mx === gn) h = ((bn - rn) / d + 2) / 6;
        else h = ((rn - gn) / d + 4) / 6;
        var s = Math.min(0.84, Math.max(0.58, (d / Math.max(0.01, mx)) * 1.4));
        var l = 0.46;
        function h2r(p, q, t) {
          if (t < 0) t += 1;
          if (t > 1) t -= 1;
          if (t < 1 / 6) return p + (q - p) * 6 * t;
          if (t < 1 / 2) return q;
          if (t < 2 / 3) return p + (q - p) * (2 / 3 - t) * 6;
          return p;
        }
        var q = l < 0.5 ? l * (1 + s) : l + s - l * s;
        var p = 2 * l - q;
        return [
          Math.round(h2r(p, q, h + 1 / 3) * 255),
          Math.round(h2r(p, q, h) * 255),
          Math.round(h2r(p, q, h - 1 / 3) * 255)
        ];
      }
      return [
        w1 > 0 ? boost(r1 / w1, g1 / w1, b1 / w1, fbPair[0]) : fbPair[0],
        w2 > 0 ? boost(r2 / w2, g2 / w2, b2 / w2, fbPair[1]) : fbPair[1]
      ];
    } catch (_) {
      return fbPair;
    }
  }

  function buildRectCache(img, w, h, softBlur) {
    var off = document.createElement('canvas');
    off.width = w;
    off.height = h;
    var octx = off.getContext('2d');
    if (!octx) return null;

    var iw = img.naturalWidth || img.width || 1;
    var ih = img.naturalHeight || img.height || 1;
    var ir = iw / ih;
    var tr = w / h;
    var sx = 0, sy = 0, sw = iw, sh = ih;
    if (ir > tr) {
      sw = ih * tr;
      sx = (iw - sw) * 0.5;
    } else {
      sh = iw / tr;
      sy = (ih - sh) * 0.5;
    }

    if (softBlur) {
      var small = document.createElement('canvas');
      small.width = 24;
      small.height = 18;
      var sctx = small.getContext('2d');
      sctx.imageSmoothingEnabled = true;
      sctx.drawImage(img, sx, sy, sw, sh, 0, 0, 24, 18);
      octx.imageSmoothingEnabled = true;
      octx.drawImage(small, 0, 0, 24, 18, 0, 0, w, h);
      return off;
    }

    octx.imageSmoothingEnabled = true;
    octx.drawImage(img, sx, sy, sw, sh, 0, 0, w, h);
    return off;
  }

  // Fast 128x128 offscreen volumetric dominant-color aura sprite
  var auraCanvas = document.createElement('canvas');
  auraCanvas.width = 128;
  auraCanvas.height = 128;
  var auraCtx = auraCanvas.getContext('2d');
  var lastAuraKey = '';

  function updateAuraTexture(c1, c2) {
    var r1 = c1[0] | 0, g1 = c1[1] | 0, b1 = c1[2] | 0;
    var r2 = c2[0] | 0, g2 = c2[1] | 0, b2 = c2[2] | 0;
    var key = (r1 >> 1) + ',' + (g1 >> 1) + ',' + (b1 >> 1) + '|' + (r2 >> 1) + ',' + (g2 >> 1) + ',' + (b2 >> 1);
    if (key === lastAuraKey) return;
    lastAuraKey = key;

    auraCtx.clearRect(0, 0, 128, 128);
    auraCtx.globalCompositeOperation = 'lighter';

    var gA = auraCtx.createRadialGradient(54, 60, 2, 54, 60, 56);
    gA.addColorStop(0, 'rgba(' + r1 + ',' + g1 + ',' + b1 + ',0.58)');
    gA.addColorStop(0.45, 'rgba(' + r1 + ',' + g1 + ',' + b1 + ',0.24)');
    gA.addColorStop(1, 'rgba(0,0,0,0)');
    auraCtx.fillStyle = gA;
    auraCtx.fillRect(0, 0, 128, 128);

    var gB = auraCtx.createRadialGradient(78, 66, 2, 78, 66, 52);
    gB.addColorStop(0, 'rgba(' + r2 + ',' + g2 + ',' + b2 + ',0.44)');
    gB.addColorStop(0.48, 'rgba(' + r2 + ',' + g2 + ',' + b2 + ',0.16)');
    gB.addColorStop(1, 'rgba(0,0,0,0)');
    auraCtx.fillStyle = gB;
    auraCtx.fillRect(0, 0, 128, 128);

    auraCtx.globalCompositeOperation = 'source-over';
  }

  // Generate 36 wide, evenly-spread stationary perimeter slots
  var GOLDEN = 2.399963229728653;
  var items = [];
  for (var i = 0; i < count; i++) {
    var d = rawNodes[i];
    var u = (i + 0.5) / count;
    var ang = i * GOLDEN + 0.35;
    var ring = 0.56 + Math.sqrt(u) * 0.42;
    var nx = Math.max(0.045, Math.min(0.955, 0.5 + Math.cos(ang) * 0.485 * ring));
    var ny = Math.max(0.075, Math.min(0.925, 0.5 + Math.sin(ang) * 0.465 * ring));
    var depth = 0.42 + ((i * 41) % 100) / 100 * 0.58;

    var it = {
      idx: i,
      id: d.id || '',
      title: d.title || '',
      desc: d.desc || d.title || '',
      author: d.author || '',
      license: d.license || '',
      vec: d.vec || '[0.84, -0.31, 0.92]',
      detailUrl: d.detailUrl || '/gallery',
      thumbUrl: d.thumb || '',
      palette: FALLBACK_PALETTES[i % FALLBACK_PALETTES.length],
      heroTex: null,  // Crisp 380x285 for zero-jump FLIP flight into spotlight!
      sharpTex: null,
      softTex: null,
      nx: nx,
      ny: ny,
      depth: depth,
      burstDelay: (i % 9) * 0.022,
      // Fixed stationary perimeter screen coordinates
      x: 0,
      y: 0,
      w: 72,
      h: 54,
      visible: true
    };
    items.push(it);
  }

  // Defer all 36 satellite image fetches & offscreen canvas pre-bakes until Section 3
  // comes within 700px of viewport -> ZERO network/CPU contention during Hero initial paint!
  var assetsLoaded = false;
  function loadSatelliteAssets() {
    if (assetsLoaded) return;
    assetsLoaded = true;
    for (var li = 0; li < count; li++) {
      (function (item, idx) {
        if (!item.thumbUrl) return;
        var im = new Image();
        im.decoding = 'async';
        im.onload = function () {
          item.palette = extractPalette(im, idx);
          item.heroTex = buildRectCache(im, 380, 285, false);
          item.sharpTex = buildRectCache(im, 144, 108, false);
          item.softTex = buildRectCache(im, 96, 72, true);
          if (idx === activeIdx) {
            targetC1 = item.palette[0];
            targetC2 = item.palette[1];
            if (isInViewport && isPageVisible) startAnimLoop();
            else drawCanvas();
          } else if (isInViewport) {
            drawCanvas();
          }
        };
        im.src = item.thumbUrl;
      })(items[li], li);
    }
  }

  var activeIdx = 0;
  var hoveredIdx = -1;
  var viewW = 1440;
  var viewH = 600;
  var dpr = 1;
  var isInViewport = false;
  var isPageVisible = !document.hidden;

  // Center Spotlight exact box in canvas coordinates (measured from DOM #nv-spot-link!)
  var spotBox = { cx: 520, cy: 300, w: 355, h: 266 };

  // Smooth aura colors
  var curC1 = items[0].palette[0].slice();
  var curC2 = items[0].palette[1].slice();
  var targetC1 = items[0].palette[0];
  var targetC2 = items[0].palette[1];

  // On-demand animation states (RAF stops completely to 0% CPU whenever all three are idle!)
  var burstActive = false;
  var burstStart = 0;
  var burstDur = 860; // ms
  var burstProgress = reducedMotion ? 1 : 1;

  // Shared-Element FLIP Flight state (satellite -> center spotlight & old spotlight -> satellite!)
  var flipActive = false;
  var flipStart = 0;
  var flipDur = 760; // ms
  var flipFromIdx = -1;
  var flipToIdx = -1;

  var animRaf = 0;
  var animLast = 0;
  var autoTimer = 0;

  function easeOutQuart(t) {
    t = t < 0 ? 0 : (t > 1 ? 1 : t);
    return 1 - Math.pow(1 - t, 4);
  }

  function easeInOutQuint(t) {
    t = t < 0 ? 0 : (t > 1 ? 1 : t);
    return t < 0.5 ? 16 * t * t * t * t * t : 1 - Math.pow(-2 * t + 2, 5) / 2;
  }

  function measureSpotBox() {
    if (!spotMedia || !stage) return;
    var sRect = stage.getBoundingClientRect();
    var mRect = spotMedia.getBoundingClientRect();
    if (mRect.width > 40 && mRect.height > 30) {
      spotBox.cx = (mRect.left - sRect.left) + mRect.width * 0.5;
      spotBox.cy = (mRect.top - sRect.top) + mRect.height * 0.5;
      spotBox.w = mRect.width;
      spotBox.h = mRect.height;
    } else {
      spotBox.cx = viewW * 0.5 - (viewW < 640 ? 0 : 185);
      spotBox.cy = viewH * 0.5;
      spotBox.w = viewW < 640 ? 260 : 355;
      spotBox.h = spotBox.w * 0.75;
    }
  }

  function computeStaticLayout() {
    viewW = stage.clientWidth || window.innerWidth || 1440;
    viewH = stage.clientHeight || 600;
    // Cap DPR at 1.35: razor-sharp 0px edges with ~30% less canvas fill-rate on high-DPI/weak GPUs
    dpr = Math.min(window.devicePixelRatio || 1, 1.35);
    var pw = Math.max(2, Math.round(viewW * dpr));
    var ph = Math.max(2, Math.round(viewH * dpr));
    if (canvas.width !== pw || canvas.height !== ph) {
      canvas.width = pw;
      canvas.height = ph;
    }

    measureSpotBox();

    var isMobile = viewW < 640;
    var isTablet = viewW >= 640 && viewW < 1024;
    var cx = viewW * 0.5;
    var cy = viewH * 0.5;

    // Measure ACTUAL #nv-spotlight-card bounding box so ZERO satellites ever overlap photo or text!
    var safeHalfW = isMobile ? viewW * 0.48 : (isTablet ? 348 : 440);
    var safeHalfH = isMobile ? 225 : 172;
    if (spotCard) {
      var cRect = spotCard.getBoundingClientRect();
      if (cRect.width > 120 && cRect.height > 100) {
        safeHalfW = Math.min(viewW * 0.48, cRect.width * 0.5 + (isMobile ? 12 : 34));
        safeHalfH = Math.min(viewH * 0.44, cRect.height * 0.5 + (isMobile ? 14 : 26));
      }
    }

    // Mobile (< 640px) & Tablet Portrait (< 1024px):
    // #nv-spotlight-card occupies nearly the full horizontal width, so pushing satellites to the
    // left/right would clamp them back onto the card! Instead, arrange crisp satellites cleanly
    // in upper & lower perimeter bands with ZERO overlap on photo or text!
    if (isMobile || isTablet) {
      var compactVisible = Math.min(count, isMobile ? 12 : 18);
      var topRowCount = Math.ceil(compactVisible / 2);
      var botRowCount = compactVisible - topRowCount;
      var topBandMax = Math.max(32, cy - safeHalfH);
      var botBandMin = Math.min(viewH - 32, cy + safeHalfH);
      var tileBase = isMobile ? 46 : 58;
      var topY = Math.max(tileBase * 0.45 + 8, topBandMax * 0.52);
      var botY = Math.min(viewH - tileBase * 0.45 - 8, botBandMin + (viewH - botBandMin) * 0.48);

      for (var mi = 0; mi < count; mi++) {
        var mit = items[mi];
        var mw = tileBase * (0.78 + 0.32 * mit.depth);
        var mh = mw * 0.75;
        mit.w = mw;
        mit.h = mh;
        if (mi < compactVisible) {
          mit.visible = true;
          var inTop = mi < topRowCount;
          var rowIdx = inTop ? mi : (mi - topRowCount);
          var rowLen = inTop ? topRowCount : botRowCount;
          var padX = mw * 0.5 + 16;
          var frac = rowLen > 1 ? rowIdx / (rowLen - 1) : 0.5;
          mit.x = padX + frac * Math.max(0, viewW - padX * 2);
          var jitterY = (mi % 2 === 0 ? -1 : 1) * (isMobile ? 5 : 10);
          mit.y = Math.max(
            mh * 0.5 + 6,
            Math.min(viewH - mh * 0.5 - 6, (inTop ? topY : botY) + jitterY)
          );
        } else {
          mit.visible = false;
          mit.x = cx;
          mit.y = cy;
        }
      }
      return;
    }

    var baseTileW = Math.min(78, Math.max(58, viewW * 0.046));

    for (var i = 0; i < count; i++) {
      var it = items[i];
      it.visible = true;
      var tx = it.nx * viewW;
      var ty = it.ny * viewH;
      var dx = tx - cx;
      var dy = ty - cy;
      var ax = Math.abs(dx);
      var ay = Math.abs(dy);

      var w = baseTileW * (0.62 + 0.46 * it.depth);
      var h = w * 0.75;
      var needX = safeHalfW + w * 0.52;
      var needY = safeHalfH + h * 0.52;

      if (ax < needX && ay < needY) {
        if (needX - ax < needY - ay) {
          tx = cx + (dx >= 0 ? needX : -needX);
        } else {
          ty = cy + (dy >= 0 ? needY : -needY);
        }
      }

      it.w = w;
      it.h = h;
      it.x = Math.max(w * 0.5 + 14, Math.min(viewW - w * 0.5 - 14, tx));
      it.y = Math.max(h * 0.5 + 12, Math.min(viewH - h * 0.5 - 12, ty));
    }
  }

  function applySpotlightDom(idx, withDecode) {
    var it = items[idx];
    if (!it) return;
    if (spotImg) {
      spotImg.src = it.thumbUrl;
      spotImg.alt = it.title;
    }
    if (spotMedia) {
      spotMedia.href = it.detailUrl;
      spotMedia.setAttribute('aria-label', 'Xem chi tiết ảnh gốc: ' + it.title);
    }
    if (spotAuthor) spotAuthor.textContent = it.author;
    if (spotLicense) spotLicense.textContent = it.license;
    if (spotDetailLink) spotDetailLink.href = it.detailUrl;

    if (withDecode) {
      runAlgorithmicTextDecode(it.vec, it.title, it.desc);
    } else {
      if (spotVec) spotVec.textContent = 'SIGLIP 768D · ' + it.vec;
      if (spotTitle) spotTitle.textContent = it.title;
      if (spotDesc) spotDesc.textContent = it.desc;
    }
  }

  // Draw one flying card smoothly on sub-pixel floating-point coords (zero pixel snapping!)
  function drawFlyingPhoto(it, x, y, w, h, alpha, blurMix, borderAlpha) {
    var x0 = x - w * 0.5;
    var y0 = y - h * 0.5;
    var tex = (w > 130 && it.heroTex) ? it.heroTex : it.sharpTex;

    if (tex && it.softTex) {
      var softA = alpha * blurMix;
      var sharpA = alpha * (1 - blurMix);
      if (softA > 0.01) {
        ctx.globalAlpha = softA;
        ctx.drawImage(it.softTex, x0, y0, w, h);
      }
      if (sharpA > 0.01) {
        ctx.globalAlpha = sharpA;
        ctx.drawImage(tex, x0, y0, w, h);
      }
    } else {
      ctx.globalAlpha = alpha * 0.25;
      ctx.fillStyle = '#1C2230';
      ctx.fillRect(x0, y0, w, h);
    }

    ctx.globalAlpha = borderAlpha;
    ctx.strokeStyle = 'rgba(255,255,255,0.55)';
    ctx.lineWidth = w > 180 ? 1.1 : 0.85;
    ctx.strokeRect(x0 + 0.5, y0 + 0.5, w - 1, h - 1);
  }

  function drawCanvas(now) {
    var tNow = now || performance.now();
    ctx.save();
    ctx.scale(dpr, dpr);

    var cx = viewW * 0.5;
    var cy = viewH * 0.5;

    ctx.fillStyle = '#000000';
    ctx.fillRect(0, 0, viewW, viewH);

    // 1. Pre-baked Volumetric Dominant-Color Aura
    updateAuraTexture(curC1, curC2);
    var auraAlpha = burstActive ? easeOutQuart((tNow - burstStart) / burstDur) : 1;
    var auraW = Math.min(viewW * 0.88, 1120);
    var auraH = Math.min(viewH * 1.15, 680);
    ctx.globalAlpha = auraAlpha;
    ctx.drawImage(auraCanvas, cx - auraW * 0.5, cy - auraH * 0.5, auraW, auraH);
    ctx.globalAlpha = 1;

    // 2. Stationary Satellites (or smoothly bursting outward on scroll-in!)
    for (var pass = 0; pass < 2; pass++) {
      for (var k = 0; k < count; k++) {
        // Hide active spotlight photo AND currently-flying FLIP endpoints from the static layer
        if (k === activeIdx && !flipActive) continue;
        if (flipActive && (k === flipFromIdx || k === flipToIdx)) continue;

        var t = items[k];
        if (!t.visible) continue;
        var isHov = !burstActive && !flipActive && (k === hoveredIdx);
        var isFg = t.depth >= 0.70 || isHov;
        if ((pass === 0 && isFg) || (pass === 1 && !isFg)) continue;

        var bp = 1;
        if (burstActive) {
          var rawB = ((tNow - burstStart) / burstDur) - t.burstDelay;
          bp = easeOutQuart(rawB / (1 - t.burstDelay));
        }

        // Sub-pixel smooth burst from center -> exact stationary perimeter slot!
        var scale = (0.32 + 0.68 * bp) * (isHov ? 1.09 : 1.0);
        var px = cx + (t.x - cx) * bp;
        var py = cy + (t.y - cy) * bp;
        var dw = t.w * scale;
        var dh = t.h * scale;

        var alpha = (isHov ? 0.96 : (0.34 + 0.54 * t.depth)) * bp;
        if (alpha < 0.015) continue;
        var blurMix = isHov ? 0 : Math.max(0, (1 - t.depth) * 0.72 * bp);

        drawFlyingPhoto(t, px, py, dw, dh, alpha, blurMix, isHov ? 0.92 : alpha * 0.24);
      }
    }

    // 3. Shared-Element FLIP Flight Layer:
    //    - Outgoing spotlight photo physically shrinks & flies back to its exact satellite slot!
    //    - Incoming satellite photo physically lifts from its slot & zooms smoothly into the center spotlight box!
    if (flipActive) {
      var fp = Math.min(1, (tNow - flipStart) / flipDur);
      var e = easeInOutQuint(fp);
      // Slight graceful vertical arc so outgoing & incoming paths feel organic and never collide flatly
      var arc = Math.sin(fp * Math.PI);

      // Outgoing photo (center spotlight -> satellite slot)
      if (flipFromIdx >= 0 && items[flipFromIdx]) {
        var outIt = items[flipFromIdx];
        var ox = spotBox.cx + (outIt.x - spotBox.cx) * e;
        var oy = spotBox.cy + (outIt.y - spotBox.cy) * e + arc * 22;
        var ow = spotBox.w + (outIt.w - spotBox.w) * e;
        var oh = spotBox.h + (outIt.h - spotBox.h) * e;
        var oTargetAlpha = 0.34 + 0.54 * outIt.depth;
        var oAlpha = 1 + (oTargetAlpha - 1) * e;
        var oBlur = Math.max(0, (1 - outIt.depth) * 0.72) * e;
        drawFlyingPhoto(outIt, ox, oy, ow, oh, oAlpha, oBlur, 0.25 + (1 - e) * 0.22);
      }

      // Incoming photo (satellite slot -> exact center spotlight 4:3 box, drawn on TOP!)
      if (flipToIdx >= 0 && items[flipToIdx]) {
        var inIt = items[flipToIdx];
        var ix = inIt.x + (spotBox.cx - inIt.x) * e;
        var iy = inIt.y + (spotBox.cy - inIt.y) * e - arc * 26;
        var iw = inIt.w + (spotBox.w - inIt.w) * e;
        var ih = inIt.h + (spotBox.h - inIt.h) * e;
        var iStartAlpha = 0.34 + 0.54 * inIt.depth;
        var iAlpha = iStartAlpha + (1 - iStartAlpha) * e;
        var iBlur = Math.max(0, (1 - inIt.depth) * 0.72) * (1 - e);
        drawFlyingPhoto(inIt, ix, iy, iw, ih, iAlpha, iBlur, 0.22 + e * 0.24);
      }
    }

    ctx.globalAlpha = 1;
    ctx.restore();
  }

  // Unified on-demand RAF loop — runs ONLY during burst, FLIP flight, or aura color blend, then stops to 0% CPU!
  function startAnimLoop() {
    if (animRaf) return;
    animLast = performance.now();
    animRaf = requestAnimationFrame(stepAnim);
  }

  function stepAnim(now) {
    animRaf = 0;
    if (!isInViewport || !isPageVisible) return;

    var dt = Math.min(0.05, Math.max(0.004, (now - animLast) * 0.001));
    animLast = now;

    // 1. Aura smooth color blend
    var k = 1 - Math.exp(-5.0 * dt);
    var colorDiff = 0;
    for (var c = 0; c < 3; c++) {
      var d1 = targetC1[c] - curC1[c];
      var d2 = targetC2[c] - curC2[c];
      curC1[c] += d1 * k;
      curC2[c] += d2 * k;
      colorDiff = Math.max(colorDiff, Math.abs(d1), Math.abs(d2));
    }
    var auraMoving = colorDiff > 0.6;
    if (!auraMoving) {
      curC1 = targetC1.slice();
      curC2 = targetC2.slice();
    }

    // 2. Scroll-in burst completion check
    if (burstActive && (now - burstStart) >= burstDur) {
      burstActive = false;
      burstProgress = 1;
    }

    // 3. Shared-Element FLIP completion -> seamlessly hand off from canvas to crisp DOM <img>!
    if (flipActive && (now - flipStart) >= flipDur) {
      flipActive = false;
      activeIdx = flipToIdx;
      flipFromIdx = -1;
      flipToIdx = -1;
      if (spotMedia) {
        spotMedia.style.visibility = 'visible';
        spotMedia.style.opacity = '1';
      }
    }

    drawCanvas(now);

    if (burstActive || flipActive || auraMoving) {
      animRaf = requestAnimationFrame(stepAnim);
    }
  }

  // Trigger Scroll-In Burst (satellites erupt outward from center + spotlight zooms in + algorithmic vector decode!)
  function triggerScrollBurst() {
    computeStaticLayout();
    var it = items[activeIdx];
    targetC1 = it.palette[0];
    targetC2 = it.palette[1];

    if (reducedMotion) {
      burstActive = false;
      applySpotlightDom(activeIdx, false);
      drawCanvas();
      return;
    }

    applySpotlightDom(activeIdx, true);
    burstActive = true;
    burstStart = performance.now();

    // Smooth spotlight entrance zoom synchronized with satellite burst!
    if (spotMedia) {
      spotMedia.style.visibility = 'visible';
      spotMedia.style.transition = 'none';
      spotMedia.style.transform = 'scale(0.80)';
      spotMedia.style.opacity = '0';
      void spotMedia.offsetWidth;
      spotMedia.style.transition = 'transform 760ms cubic-bezier(0.16, 1, 0.3, 1), opacity 560ms ease';
      spotMedia.style.transform = 'scale(1)';
      spotMedia.style.opacity = '1';
    }

    startAnimLoop();
  }

  // Trigger Shared-Element FLIP Transition: chosen satellite flies & zooms into spotlight!
  function selectPhoto(nextIdx) {
    var norm = ((nextIdx % count) + count) % count;
    if (norm === activeIdx && !flipActive) return;

    var fromIdx = flipActive ? flipToIdx : activeIdx;
    if (norm === fromIdx) return;

    measureSpotBox();
    var nextItem = items[norm];
    targetC1 = nextItem.palette[0];
    targetC2 = nextItem.palette[1];

    if (reducedMotion) {
      activeIdx = norm;
      applySpotlightDom(activeIdx, false);
      drawCanvas();
      return;
    }

    // Update DOM content immediately (so the <img> is pre-loaded & ready at handoff, and text decodes live during flight!)
    applySpotlightDom(norm, true);

    // Hide the DOM photo box ONLY while the real canvas FLIP photo is physically flying into place
    if (spotMedia) {
      spotMedia.style.transition = 'none';
      spotMedia.style.transform = 'scale(1)';
      spotMedia.style.visibility = 'hidden';
    }

    flipFromIdx = fromIdx;
    flipToIdx = norm;
    flipActive = true;
    flipStart = performance.now();
    hoveredIdx = -1;
    canvas.style.cursor = 'default';

    startAnimLoop();
    resetAutoCycle();
  }

  function stopAutoCycle() {
    if (autoTimer) {
      clearInterval(autoTimer);
      autoTimer = 0;
    }
  }

  function resetAutoCycle() {
    stopAutoCycle();
    if (reducedMotion || !isInViewport || !isPageVisible) return;
    autoTimer = setInterval(function () {
      if (!isInViewport || !isPageVisible || flipActive || burstActive) return;
      var cycleLen = viewW < 640 ? Math.min(count, 12) : (viewW < 1024 ? Math.min(count, 18) : count);
      selectPhoto((activeIdx + 1) % cycleLen);
    }, 5600);
  }

  // Hit-testing stationary satellites for instant hover highlight & click-to-FLIP into spotlight!
  function findHit(mx, my) {
    if (burstActive || flipActive) return -1;
    for (var i = count - 1; i >= 0; i--) {
      if (i === activeIdx || !items[i].visible) continue;
      var it = items[i];
      if (Math.abs(mx - it.x) <= it.w * 0.56 && Math.abs(my - it.y) <= it.h * 0.56) {
        return i;
      }
    }
    return -1;
  }

  canvas.addEventListener('pointermove', function (e) {
    var rect = canvas.getBoundingClientRect();
    var hit = findHit(e.clientX - rect.left, e.clientY - rect.top);
    if (hit !== hoveredIdx) {
      hoveredIdx = hit;
      canvas.style.cursor = hit >= 0 ? 'pointer' : 'default';
      if (!animRaf) drawCanvas();
    }
  }, { passive: true });

  canvas.addEventListener('pointerleave', function () {
    if (hoveredIdx !== -1) {
      hoveredIdx = -1;
      canvas.style.cursor = 'default';
      if (!animRaf) drawCanvas();
    }
  });

  canvas.addEventListener('click', function (e) {
    var rect = canvas.getBoundingClientRect();
    var hit = findHit(e.clientX - rect.left, e.clientY - rect.top);
    if (hit >= 0) {
      selectPhoto(hit);
    }
  });

  var resizeTimer = 0;
  function onResize() {
    if (resizeTimer) clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      resizeTimer = 0;
      computeStaticLayout();
      if (!animRaf) drawCanvas();
    }, 60);
  }

  computeStaticLayout();
  applySpotlightDom(activeIdx, false);
  drawCanvas();

  if (typeof ResizeObserver !== 'undefined') {
    new ResizeObserver(onResize).observe(stage);
  } else {
    window.addEventListener('resize', onResize, { passive: true });
  }

  // Early preload observer: fetches & bakes the 36 bitmaps silently when user is 700px away
  if (typeof IntersectionObserver !== 'undefined') {
    var preloadObs = new IntersectionObserver(function (entries) {
      if (entries[0] && entries[0].isIntersecting) {
        loadSatelliteAssets();
        preloadObs.disconnect();
      }
    }, { rootMargin: '700px 0px' });
    preloadObs.observe(section);

    // Re-triggers smooth satellite burst cleanly whenever scrolling away and scrolling back into #featured-gallery!
    new IntersectionObserver(function (entries) {
      var nowVisible = Boolean(entries[0] && entries[0].isIntersecting);
      if (nowVisible && !isInViewport) {
        isInViewport = true;
        loadSatelliteAssets();
        triggerScrollBurst();
        resetAutoCycle();
      } else if (!nowVisible && isInViewport) {
        isInViewport = false;
        stopAutoCycle();
        burstActive = false;
        if (flipActive) {
          flipActive = false;
          activeIdx = flipToIdx >= 0 ? flipToIdx : activeIdx;
          flipFromIdx = -1;
          flipToIdx = -1;
          if (spotMedia) {
            spotMedia.style.visibility = 'visible';
            spotMedia.style.opacity = '1';
          }
        }
        if (animRaf) { cancelAnimationFrame(animRaf); animRaf = 0; }
        if (decodeRaf) { cancelAnimationFrame(decodeRaf); decodeRaf = 0; }
      }
    }, { threshold: 0.16 }).observe(section);
  } else {
    isInViewport = true;
    loadSatelliteAssets();
    resetAutoCycle();
  }

  document.addEventListener('visibilitychange', function () {
    isPageVisible = !document.hidden;
    if (isPageVisible && isInViewport) {
      resetAutoCycle();
    } else {
      stopAutoCycle();
      burstActive = false;
      if (flipActive) {
        flipActive = false;
        activeIdx = flipToIdx >= 0 ? flipToIdx : activeIdx;
        flipFromIdx = -1;
        flipToIdx = -1;
        if (spotMedia) {
          spotMedia.style.visibility = 'visible';
          spotMedia.style.opacity = '1';
        }
        drawCanvas();
      }
      if (animRaf) { cancelAnimationFrame(animRaf); animRaf = 0; }
      if (decodeRaf) { cancelAnimationFrame(decodeRaf); decodeRaf = 0; }
    }
  });
})();
