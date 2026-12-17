(function () {
  // Hiển thị thông báo bằng chữ khi gửi biểu mẫu tìm kiếm hoặc lập chỉ mục
  document.querySelectorAll('form[data-loading-text]').forEach(function (form) {
    form.addEventListener('submit', function () {
      var msg = form.getAttribute('data-loading-text') || 'Đang xử lý...';
      var targetId = form.getAttribute('data-status-target');
      var statusEl = targetId ? document.getElementById(targetId) : null;
      if (statusEl) {
        statusEl.textContent = msg;
        statusEl.hidden = false;
      }
      var submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn && !submitBtn.disabled) {
        submitBtn.dataset.origText = submitBtn.textContent;
        submitBtn.textContent = 'Đang xử lý...';
      }
    });
  });

  // Phím tắt '/' đưa con trỏ vào ô tìm kiếm mô tả tiếng Việt
  document.addEventListener('keydown', function (ev) {
    if (ev.key === '/' && document.activeElement) {
      var tag = document.activeElement.tagName.toLowerCase();
      if (tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
        var searchInput = document.getElementById('search-query');
        if (searchInput) {
          ev.preventDefault();
          searchInput.focus();
        }
      }
    }
  });

  function copyTextWithFeedback(btn, text) {
    function done() {
      var old = btn.textContent;
      btn.textContent = 'Đã sao chép!';
      setTimeout(function () { btn.textContent = old; }, 1600);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () {
        fallbackCopy(text, done);
      });
    } else {
      fallbackCopy(text, done);
    }
  }

  function fallbackCopy(text, cb) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    cb();
  }

  // Nút sao chép nhanh mã nhúng / URL
  document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var sel = btn.getAttribute('data-copy-target');
      var el = sel ? document.querySelector(sel) : null;
      if (!el) return;
      var text = el.value !== undefined ? el.value : el.textContent;
      copyTextWithFeedback(btn, text);
    });
  });

  // Nút sao chép ghi công TASL 1 chạm (Plain / HTML / Markdown)
  document.querySelectorAll('[data-copy-text]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var text = btn.getAttribute('data-copy-text') || '';
      if (!text) return;
      copyTextWithFeedback(btn, text);
    });
  });

  // Thanh công cụ Sidebar cho khu vực Quản trị (thu gọn desktop + ngăn kéo mobile)
  var toggleBtn = document.getElementById('sidebar-toggle-btn');
  var backdrop = document.getElementById('admin-backdrop');
  if (toggleBtn && document.body.classList.contains('admin-body')) {
    var storageKey = 'iv_admin_sidebar_collapsed';
    if (window.innerWidth > 960 && localStorage.getItem(storageKey) === '1') {
      document.body.classList.add('sidebar-collapsed');
      toggleBtn.setAttribute('aria-expanded', 'false');
    }

    function closeMobileSidebar() {
      document.body.classList.remove('sidebar-mobile-open');
      if (backdrop) backdrop.hidden = true;
      toggleBtn.setAttribute('aria-expanded', 'false');
    }

    toggleBtn.addEventListener('click', function () {
      if (window.innerWidth <= 960) {
        var open = !document.body.classList.contains('sidebar-mobile-open');
        document.body.classList.toggle('sidebar-mobile-open', open);
        if (backdrop) backdrop.hidden = !open;
        toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      } else {
        var collapsed = !document.body.classList.contains('sidebar-collapsed');
        document.body.classList.toggle('sidebar-collapsed', collapsed);
        localStorage.setItem(storageKey, collapsed ? '1' : '0');
        toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
      }
    });

    if (backdrop) {
      backdrop.addEventListener('click', closeMobileSidebar);
    }
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && document.body.classList.contains('sidebar-mobile-open')) {
        closeMobileSidebar();
      }
    });
  }

  // ========================================================================
  // Gợi ý từ khóa liên quan động (/api/public/suggest) + Tự động lọc ảnh (/api/public/search)
  // ========================================================================
  function escapeHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function stripAccentsVi(s) {
    return String(s || '')
      .toLowerCase()
      .replace(/đ/g, 'd')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '');
  }

  function highlightMatch(text, query) {
    var cleanQ = String(query || '').trim();
    if (!cleanQ) return escapeHtml(text);
    var lowerText = text.toLowerCase();
    var lowerQ = cleanQ.toLowerCase();
    var idx = lowerText.indexOf(lowerQ);
    if (idx === -1) {
      var asciiText = stripAccentsVi(text);
      var asciiQ = stripAccentsVi(cleanQ);
      idx = asciiText.indexOf(asciiQ);
    }
    if (idx === -1) return escapeHtml(text);
    var end = idx + cleanQ.length;
    return (
      escapeHtml(text.slice(0, idx)) +
      '<mark class="search-suggest-mark">' +
      escapeHtml(text.slice(idx, end)) +
      '</mark>' +
      escapeHtml(text.slice(end))
    );
  }

  var liveForm = document.getElementById('gallery-search-form');
  var liveResultsBody = document.getElementById('gallery-results-body');
  var liveHeading = document.getElementById('results-heading');
  var liveMeta = document.getElementById('gallery-search-meta');
  var liveStatus = document.getElementById('search-live-status');
  var quickChips = document.getElementById('gallery-quick-chips');

  var initialResultsHtml = liveResultsBody ? liveResultsBody.innerHTML : '';
  var initialHeadingHtml = liveHeading ? liveHeading.innerHTML : '';
  var initialMetaHtml = liveMeta ? liveMeta.innerHTML : '';
  var initialMetaHidden = liveMeta ? liveMeta.hidden : true;
  var initialQueryVal = (function () {
    var el = document.getElementById('search-query');
    return el ? el.value.trim() : '';
  })();

  var liveSearchController = null;
  var liveSearchTimer = null;

  function getGalleryFilterParams() {
    var colEl = document.getElementById('filter-collection');
    var licEl = document.getElementById('filter-license');
    var oriEl = document.getElementById('filter-orientation');
    var limEl = document.getElementById('filter-limit');
    return {
      collection: colEl ? colEl.value : '',
      license: licEl ? licEl.value : '',
      orientation: oriEl ? oriEl.value : '',
      limit: limEl ? (parseInt(limEl.value, 10) || 12) : 12
    };
  }

  function renderGalleryCards(items) {
    if (!items || !items.length) {
      return (
        '<div class="panel" role="status" aria-live="polite">' +
        '<p style="margin:0 0 0.6rem;"><strong>Không tìm thấy ảnh phù hợp</strong> với từ khóa hiện tại.</p>' +
        '<p style="margin:0;color:var(--iv-muted);font-size:0.92rem;">' +
        'Hệ thống tự động chỉ hiển thị những ảnh có độ khớp cao với mô tả. Hãy thử chọn một gợi ý từ khóa liên quan hoặc diễn đạt cụ thể hơn.' +
        '</p></div>'
      );
    }

    var cards = items.map(function (img) {
      var detailUrl = img.detail_url || ('/image/' + encodeURIComponent(img.id || ''));
      var origUrl = img.original_url || '#';
      var thumbUrl = img.thumb_url || origUrl;
      var colBadge = img.collection_name
        ? '<span class="badge">' + escapeHtml(img.collection_name) + '</span>'
        : '';
      var simBadge = img.similarity_pct
        ? '<span class="badge badge-published">Độ tương đồng ~' + escapeHtml(img.similarity_pct) + '%</span>'
        : '';
      var payloadJson = escapeHtml(JSON.stringify({
        id: img.id || '',
        title: img.title || '',
        author_name: img.author_name || '',
        source_url: img.source_url || '',
        license_code: img.license_code || '',
        license_label: img.license_label || img.license_code || '',
        license_url: img.license_url || '',
        thumb_url: thumbUrl,
        original_url: origUrl,
        detail_url: detailUrl
      }));
      return (
        '<article class="image-card">' +
          '<div class="card-thumb-wrap">' +
            '<a class="card-thumb-link" href="' + escapeHtml(detailUrl) + '" aria-label="Xem chi tiết ảnh ' + escapeHtml(img.title) + '">' +
              '<img src="' + escapeHtml(thumbUrl) + '" alt="' + escapeHtml(img.title) + '" loading="lazy">' +
            '</a>' +
            '<button type="button" class="card-zoom-btn" data-lightbox-item="' + payloadJson + '" title="Phóng to xem toàn màn hình" aria-label="Phóng to ảnh ' + escapeHtml(img.title) + '">' +
              '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
                '<polyline points="15 3 21 3 21 9"></polyline><polyline points="9 21 3 21 3 15"></polyline><line x1="21" y1="3" x2="14" y2="10"></line><line x1="3" y1="21" x2="10" y2="14"></line>' +
              '</svg>' +
            '</button>' +
          '</div>' +
          '<div class="card-body">' +
            '<h3 class="card-title"><a href="' + escapeHtml(detailUrl) + '">' + escapeHtml(img.title) + '</a></h3>' +
            '<div class="inline-actions">' +
              '<span class="badge badge-license">' + escapeHtml(img.license_code || '') + '</span>' +
              colBadge +
              simBadge +
            '</div>' +
            '<div class="card-attribution">' +
              '<div><strong>Tác giả:</strong> ' + escapeHtml(img.author_name || '') + '</div>' +
              '<div><strong>Giấy phép:</strong> <a href="' + escapeHtml(img.license_url || '#') + '" target="_blank" rel="noopener noreferrer">' + escapeHtml(img.license_label || img.license_code || '') + '</a></div>' +
              '<div><strong>Nguồn:</strong> ' + escapeHtml(img.source_url || '') + '</div>' +
            '</div>' +
            '<div class="card-actions">' +
              '<a class="btn btn-primary btn-sm" href="' + escapeHtml(origUrl) + '" target="_blank" rel="noopener noreferrer">Mở ảnh gốc</a>' +
              '<a class="btn btn-secondary btn-sm" href="' + escapeHtml(detailUrl) + '">Chi tiết &amp; ghi công</a>' +
              '<button type="button" class="btn btn-secondary btn-sm btn-save-tasl" data-save-tasl="' + payloadJson + '" data-image-id="' + escapeHtml(img.id || '') + '">+ Lưu ghi công</button>' +
            '</div>' +
          '</div>' +
        '</article>'
      );
    });
    return '<div class="image-grid">' + cards.join('') + '</div>';
  }

  function runLiveGalleryFilter(queryText, immediate) {
    if (!liveForm || !liveResultsBody || !liveHeading) return;
    var q = String(queryText || '').trim();

    if (quickChips) {
      quickChips.hidden = q.length > 0;
    }

    if (liveSearchTimer) {
      clearTimeout(liveSearchTimer);
      liveSearchTimer = null;
    }

    if (q === '') {
      if (liveSearchController) {
        liveSearchController.abort();
        liveSearchController = null;
      }
      if (liveStatus) liveStatus.hidden = true;
      if (initialQueryVal === '') {
        liveResultsBody.innerHTML = initialResultsHtml;
        liveHeading.innerHTML = initialHeadingHtml;
        if (liveMeta) {
          liveMeta.innerHTML = initialMetaHtml;
          liveMeta.hidden = initialMetaHidden;
        }
        try {
          var cleanUrl = new URL(window.location.href);
          cleanUrl.searchParams.delete('q');
          window.history.replaceState({}, '', cleanUrl.pathname + cleanUrl.search);
        } catch (e) {}
      }
      return;
    }

    var delay = immediate ? 0 : 280;
    liveSearchTimer = setTimeout(function () {
      if (liveSearchController) {
        liveSearchController.abort();
      }
      liveSearchController = typeof AbortController !== 'undefined' ? new AbortController() : null;

      var f = getGalleryFilterParams();
      var params = new URLSearchParams();
      params.set('q', q);
      params.set('limit', String(f.limit));
      if (f.collection) params.set('collection', f.collection);
      if (f.license) params.set('license', f.license);
      if (f.orientation) params.set('orientation', f.orientation);

      if (liveStatus) {
        liveStatus.textContent = 'Đang tự động lọc ảnh phù hợp với "' + q + '"...';
        liveStatus.hidden = false;
      }

      fetch('/api/public/search?' + params.toString(), {
        signal: liveSearchController ? liveSearchController.signal : undefined
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          if (liveStatus) liveStatus.hidden = true;
          if (!data || data.status !== 'ok') {
            liveHeading.textContent = 'Kết quả cho "' + q + '"';
            liveResultsBody.innerHTML =
              '<div class="alert alert-error" role="alert">' +
              escapeHtml((data && data.error) || 'Không thể lọc ảnh lúc này.') +
              '</div>';
            return;
          }
          var items = data.results || [];
          liveHeading.textContent = 'Kết quả cho "' + q + '" (' + items.length + ' ảnh)';
          if (liveMeta) {
            liveMeta.textContent = 'Đã lọc tự động theo độ khớp cao · ' + (data.latency_ms || 0) + ' ms';
            liveMeta.hidden = false;
          }
          liveResultsBody.innerHTML = renderGalleryCards(items);
          syncSavedButtons();

          try {
            var nextUrl = new URL(window.location.href);
            nextUrl.pathname = '/gallery';
            nextUrl.searchParams.set('q', q);
            if (f.collection) nextUrl.searchParams.set('collection', f.collection);
            else nextUrl.searchParams.delete('collection');
            if (f.license) nextUrl.searchParams.set('license', f.license);
            else nextUrl.searchParams.delete('license');
            if (f.orientation) nextUrl.searchParams.set('orientation', f.orientation);
            else nextUrl.searchParams.delete('orientation');
            nextUrl.searchParams.delete('page');
            window.history.replaceState({}, '', nextUrl.pathname + '?' + nextUrl.searchParams.toString());
          } catch (e) {}
        })
        .catch(function (err) {
          if (err && err.name === 'AbortError') return;
          if (liveStatus) liveStatus.hidden = true;
        });
    }, delay);
  }

  // Gắn hộp gợi ý từ khóa liên quan cho mọi ô nhập có thuộc tính data-suggest-list
  document.querySelectorAll('input[data-suggest-list]').forEach(function (input) {
    var listId = input.getAttribute('data-suggest-list');
    var listEl = listId ? document.getElementById(listId) : null;
    if (!listEl) return;

    var submitOnSelect = input.getAttribute('data-suggest-submit') === '1';
    var isGalleryInput = input.id === 'search-query';
    var suggestTimer = null;
    var suggestController = null;
    var items = [];
    var activeIndex = -1;

    function closeList() {
      listEl.hidden = true;
      listEl.innerHTML = '';
      items = [];
      activeIndex = -1;
      input.setAttribute('aria-expanded', 'false');
    }

    function selectItem(text) {
      input.value = text;
      closeList();
      if (submitOnSelect && input.form) {
        input.form.submit();
      } else if (isGalleryInput) {
        runLiveGalleryFilter(text, true);
      }
    }

    function setActive(idx) {
      var btns = listEl.querySelectorAll('.search-suggest-item');
      btns.forEach(function (b, i) {
        b.classList.toggle('is-active', i === idx);
        b.setAttribute('aria-selected', i === idx ? 'true' : 'false');
      });
      activeIndex = idx;
    }

    function renderSuggestions(suggestions, relatedImages, totalRelated, queryText) {
      items = suggestions || [];
      var relImgs = relatedImages || [];
      activeIndex = -1;
      if (!items.length && !relImgs.length) {
        closeList();
        return;
      }
      var kindLabels = {
        query: 'Gợi ý chuẩn',
        phrase: 'Cụm liên quan',
        title: 'Chủ đề ảnh',
        tag: 'Mô tả'
      };

      var htmlParts = [];

      // 1. Lưới ảnh liên quan hiển thị ngay khi gõ từ khóa
      if (relImgs.length) {
        var totalBadge = totalRelated > relImgs.length
          ? ' (' + totalRelated + ' ảnh liên quan)'
          : ' (' + relImgs.length + ' ảnh)';
        var imgCards = relImgs
          .map(function (img) {
            return (
              '<a class="suggest-img-card" href="' + escapeHtml(img.detail_url) + '">' +
                '<div class="suggest-img-thumb">' +
                  '<img src="' + escapeHtml(img.thumb_url) + '" alt="' + escapeHtml(img.title) + '" loading="eager">' +
                  '<span class="suggest-img-lic">' + escapeHtml(img.license_code || '') + '</span>' +
                '</div>' +
                '<div class="suggest-img-title">' + escapeHtml(img.title) + '</div>' +
              '</a>'
            );
          })
          .join('');
        htmlParts.push(
          '<div class="suggest-images-section">' +
            '<div class="suggest-section-head">' +
              '<span>Ảnh liên quan cho "' + escapeHtml(queryText) + '"' + totalBadge + '</span>' +
              '<a class="suggest-view-all" href="/gallery?q=' + encodeURIComponent(queryText) + '">Xem tất cả &rarr;</a>' +
            '</div>' +
            '<div class="suggest-images-grid">' + imgCards + '</div>' +
          '</div>'
        );
      }

      // 2. Danh sách cụm từ khóa gợi ý bấm để lọc nhanh
      if (items.length) {
        var kwRows = items
          .map(function (item, idx) {
            var lbl = kindLabels[item.type] || 'Liên quan';
            return (
              '<button type="button" class="search-suggest-item" role="option" aria-selected="false" data-idx="' + idx + '">' +
                '<span>' + highlightMatch(item.text, queryText) + '</span>' +
                '<span class="search-suggest-kind">' + escapeHtml(lbl) + '</span>' +
              '</button>'
            );
          })
          .join('');
        htmlParts.push(
          '<div class="suggest-keywords-section">' +
            '<div class="suggest-section-head"><span>Gợi ý từ khóa liên quan</span></div>' +
            kwRows +
          '</div>'
        );
      }

      listEl.innerHTML = htmlParts.join('');
      listEl.hidden = false;
      input.setAttribute('aria-expanded', 'true');

      listEl.querySelectorAll('.search-suggest-item').forEach(function (btn) {
        btn.addEventListener('mousedown', function (ev) {
          ev.preventDefault();
          var i = parseInt(btn.getAttribute('data-idx'), 10);
          if (items[i]) selectItem(items[i].text);
        });
      });
    }

    function fetchSuggestions(queryText) {
      var q = String(queryText || '').trim();
      if (suggestTimer) {
        clearTimeout(suggestTimer);
        suggestTimer = null;
      }
      if (!q) {
        if (suggestController) suggestController.abort();
        closeList();
        return;
      }
      suggestTimer = setTimeout(function () {
        if (suggestController) suggestController.abort();
        suggestController = typeof AbortController !== 'undefined' ? new AbortController() : null;

        var params = new URLSearchParams();
        params.set('q', q);
        params.set('limit', '6');
        if (isGalleryInput) {
          var f = getGalleryFilterParams();
          if (f.collection) params.set('collection', f.collection);
          if (f.license) params.set('license', f.license);
        }

        fetch('/api/public/suggest?' + params.toString(), {
          signal: suggestController ? suggestController.signal : undefined
        })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (data && data.status === 'ok' && input.value.trim() === q) {
              renderSuggestions(
                data.suggestions || [],
                data.related_images || [],
                data.total_related_matches || 0,
                q
              );
            }
          })
          .catch(function (err) {
            if (err && err.name === 'AbortError') return;
          });
      }, 150);
    }

    input.addEventListener('input', function () {
      var val = input.value;
      fetchSuggestions(val);
      if (isGalleryInput) {
        runLiveGalleryFilter(val, false);
      }
    });

    input.addEventListener('focus', function () {
      if (input.value.trim()) {
        fetchSuggestions(input.value);
      }
    });

    input.addEventListener('keydown', function (ev) {
      if (listEl.hidden || !items.length) return;
      if (ev.key === 'ArrowDown') {
        ev.preventDefault();
        setActive((activeIndex + 1) % items.length);
      } else if (ev.key === 'ArrowUp') {
        ev.preventDefault();
        setActive((activeIndex - 1 + items.length) % items.length);
      } else if (ev.key === 'Enter' && activeIndex >= 0 && items[activeIndex]) {
        ev.preventDefault();
        selectItem(items[activeIndex].text);
      } else if (ev.key === 'Escape') {
        closeList();
      }
    });

    document.addEventListener('click', function (ev) {
      if (!listEl.contains(ev.target) && ev.target !== input) {
        closeList();
      }
    });
  });

  // Khi đổi bộ sưu tập, giấy phép hoặc khổ ảnh trên /gallery lúc đang có từ khóa -> lọc lại ngay
  if (liveForm) {
    ['filter-collection', 'filter-license', 'filter-orientation'].forEach(function (id) {
      var el = document.getElementById(id);
      if (!el) return;
      el.addEventListener('change', function () {
        var qInput = document.getElementById('search-query');
        if (qInput && qInput.value.trim() !== '') {
          runLiveGalleryFilter(qInput.value, true);
        }
      });
    });
  }

  // ========================================================================
  // FOREST & SAGE LANDING PAGE MOTION:
  // 1) Scroll-triggered vertical reveal (translateY(100px) -> 0, 1.2s)
  // 2) Floating organic cards scroll parallax (speed factor ~0.05)
  // 3) Header contrast adaptation over Forest footer
  // ========================================================================
  var prefersReducedMotion =
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  var revealEls = document.querySelectorAll('.fs-reveal');
  function revealVisibleInViewport() {
    var vh = window.innerHeight || document.documentElement.clientHeight || 900;
    revealEls.forEach(function (el) {
      if (el.classList.contains('is-visible')) return;
      var rect = el.getBoundingClientRect();
      if (rect.top < vh + 90 && rect.bottom > -120) {
        el.classList.add('is-visible');
      }
    });
  }
  if (revealEls.length) {
    if (prefersReducedMotion || typeof IntersectionObserver === 'undefined') {
      revealEls.forEach(function (el) { el.classList.add('is-visible'); });
    } else {
      var revealObserver = new IntersectionObserver(
        function (entries) {
          entries.forEach(function (entry) {
            if (entry.isIntersecting) {
              entry.target.classList.add('is-visible');
              revealObserver.unobserve(entry.target);
            }
          });
        },
        { threshold: 0.01, rootMargin: '80px 0px 80px 0px' }
      );
      revealEls.forEach(function (el) { revealObserver.observe(el); });
      revealVisibleInViewport();
      window.addEventListener('hashchange', function () {
        setTimeout(revealVisibleInViewport, 60);
      });
    }
  }

  var parallaxEls = document.querySelectorAll('.fs-float-parallax[data-parallax-speed]');
  var fsHero = document.getElementById('hero-top');
  var fsHeader = document.getElementById('fs-header');
  var fsFooter = document.getElementById('site-footer');
  var mouseNX = 0;
  var mouseNY = 0;

  if ((parallaxEls.length && !prefersReducedMotion) || fsHeader || revealEls.length) {
    var scrollTicking = false;
    function updateLandingScroll() {
      scrollTicking = false;
      var scrollY = window.scrollY || window.pageYOffset || 0;

      if (revealEls.length && !prefersReducedMotion) {
        revealVisibleInViewport();
      }

      if (parallaxEls.length && !prefersReducedMotion && window.innerWidth > 860) {
        parallaxEls.forEach(function (el) {
          var speed = parseFloat(el.getAttribute('data-parallax-speed')) || 0.05;
          var dir = parseFloat(el.getAttribute('data-parallax-dir')) || 1;
          var depth = parseFloat(el.getAttribute('data-mouse-depth')) || 0;
          var offsetY = Math.round((scrollY * speed * dir + mouseNY * depth) * 100) / 100;
          var offsetX = Math.round(mouseNX * depth * 100) / 100;
          el.style.transform = 'translate3d(' + offsetX + 'px, ' + offsetY + 'px, 0)';
        });
      } else if (parallaxEls.length) {
        parallaxEls.forEach(function (el) { el.style.transform = ''; });
      }

      if (fsHeader) {
        fsHeader.classList.toggle('is-scrolled', scrollY > 90);
        if (fsFooter) {
          var footerRect = fsFooter.getBoundingClientRect();
          fsHeader.classList.toggle('is-over-forest', footerRect.top < 78);
        }
      }
    }

    function requestMotionUpdate() {
      if (!scrollTicking) {
        scrollTicking = true;
        window.requestAnimationFrame(updateLandingScroll);
      }
    }

    window.addEventListener('scroll', requestMotionUpdate, { passive: true });
    window.addEventListener('resize', requestMotionUpdate, { passive: true });

    if (fsHero && parallaxEls.length && !prefersReducedMotion) {
      fsHero.addEventListener('mousemove', function (ev) {
        if (window.innerWidth <= 860) return;
        var rect = fsHero.getBoundingClientRect();
        mouseNX = ((ev.clientX - rect.left) / Math.max(rect.width, 1)) - 0.5;
        mouseNY = ((ev.clientY - rect.top) / Math.max(rect.height, 1)) - 0.5;
        requestMotionUpdate();
      }, { passive: true });
      fsHero.addEventListener('mouseleave', function () {
        mouseNX = 0;
        mouseNY = 0;
        requestMotionUpdate();
      });
    }
    updateLandingScroll();
  }

  // Luân phiên gợi ý mẫu sống động trong ô tìm kiếm Trang chủ khi chưa nhập chữ
  var heroInput = document.getElementById('hero-q');
  if (heroInput && !prefersReducedMotion) {
    var heroPlaceholders = [
      'Thử nhập: xe, xe buýt, xe đạp, ô tô điện...',
      'Thử nhập: phòng máy có bảng trắng...',
      'Thử nhập: tô phở bò nóng hổi, bánh mì Việt Nam...',
      'Thử nhập: vịnh hạ long, phố cổ hội an, đà nẵng...',
      'Thử nhập: chú mèo mắt xanh, thác nước rừng xanh...'
    ];
    var phIdx = 0;
    setInterval(function () {
      if (document.activeElement === heroInput || heroInput.value.trim() !== '') return;
      phIdx = (phIdx + 1) % heroPlaceholders.length;
      heroInput.setAttribute('placeholder', heroPlaceholders[phIdx]);
    }, 3400);
  }

  // Nút Tạm dừng / Tiếp tục cho dải ảnh nổi bật chạy ngang tự động
  var marqueeViewport = document.getElementById('fs-featured-marquee');
  var marqueeToggle = document.getElementById('fs-marquee-toggle');
  if (marqueeViewport && marqueeToggle) {
    marqueeToggle.addEventListener('click', function () {
      var paused = marqueeViewport.classList.toggle('is-paused');
      marqueeToggle.setAttribute('aria-pressed', paused ? 'true' : 'false');
      marqueeToggle.textContent = paused ? 'CHẠY TIẾP' : 'TẠM DỪNG';
    });
  }

  // ========================================================================
  // PHASE B: GIỎ ẢNH ĐÃ LƯU & XUẤT GHI CÔNG TASL HÀNG LOẠT (localStorage)
  // ========================================================================
  var TASL_STORAGE_KEY = 'iv_saved_tasl_v1';

  function loadSavedTasl() {
    try {
      var raw = localStorage.getItem(TASL_STORAGE_KEY);
      var arr = raw ? JSON.parse(raw) : [];
      return Array.isArray(arr) ? arr : [];
    } catch (e) {
      return [];
    }
  }

  function saveSavedTasl(list) {
    try {
      localStorage.setItem(TASL_STORAGE_KEY, JSON.stringify(list));
    } catch (e) {}
  }

  function formatSingleTaslPlain(item) {
    return (
      '"' + (item.title || '') + '" — Tác giả: ' + (item.author_name || '') +
      ' · Nguồn: ' + (item.source_url || '') +
      ' · Giấy phép: ' + (item.license_code || '') +
      (item.license_url ? ' (' + item.license_url + ')' : '') + '.'
    );
  }

  function syncSavedButtons() {
    var list = loadSavedTasl();
    var idSet = {};
    list.forEach(function (x) { if (x && x.id) idSet[x.id] = true; });

    var countBadge = document.getElementById('tasl-tray-count');
    if (countBadge) countBadge.textContent = String(list.length);
    var drawerTotal = document.getElementById('tasl-drawer-total');
    if (drawerTotal) drawerTotal.textContent = String(list.length);

    document.querySelectorAll('.btn-save-tasl[data-image-id]').forEach(function (btn) {
      var id = btn.getAttribute('data-image-id');
      var saved = Boolean(id && idSet[id]);
      btn.classList.toggle('is-saved', saved);
      btn.textContent = saved ? '✓ Đã lưu ghi công' : '+ Lưu ghi công';
    });
  }

  function toggleSavedItem(item) {
    if (!item || !item.id) return false;
    var list = loadSavedTasl();
    var idx = -1;
    for (var i = 0; i < list.length; i++) {
      if (list[i].id === item.id) { idx = i; break; }
    }
    var isNowSaved = false;
    if (idx >= 0) {
      list.splice(idx, 1);
    } else {
      list.unshift(item);
      isNowSaved = true;
    }
    saveSavedTasl(list);
    syncSavedButtons();
    renderTaslDrawer();
    return isNowSaved;
  }

  function renderTaslDrawer() {
    var listEl = document.getElementById('tasl-drawer-list');
    if (!listEl) return;
    var list = loadSavedTasl();
    if (!list.length) {
      listEl.innerHTML =
        '<div class="tasl-drawer-empty">' +
        '<strong>Chưa có ảnh nào được lưu.</strong><br>' +
        'Bấm nút <em>"+ Lưu ghi công"</em> trên bất kỳ ảnh nào để gom danh sách nguồn &amp; giấy phép xuất cho báo cáo hoặc slide.' +
        '</div>';
      return;
    }
    listEl.innerHTML = list
      .map(function (item) {
        return (
          '<div class="tasl-saved-item">' +
            '<a href="' + escapeHtml(item.detail_url || '#') + '">' +
              '<img src="' + escapeHtml(item.thumb_url || item.original_url || '') + '" alt="' + escapeHtml(item.title || '') + '">' +
            '</a>' +
            '<div class="tasl-saved-meta">' +
              '<strong>' + escapeHtml(item.title || '') + '</strong>' +
              '<div>Tác giả: ' + escapeHtml(item.author_name || '') + ' · <span class="badge badge-license">' + escapeHtml(item.license_code || '') + '</span></div>' +
            '</div>' +
            '<button type="button" class="btn btn-secondary btn-sm" data-remove-tasl-id="' + escapeHtml(item.id) + '" aria-label="Bỏ ảnh này">&times;</button>' +
          '</div>'
        );
      })
      .join('');
  }

  function downloadFile(filename, content, mimeType) {
    var blob = new Blob([content], { type: mimeType });
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
  }

  var taslDrawer = document.getElementById('tasl-drawer');
  var taslBackdrop = document.getElementById('tasl-drawer-backdrop');
  var btnOpenDrawer = document.getElementById('btn-open-tasl-drawer');
  var btnCloseDrawer = document.getElementById('btn-close-tasl-drawer');

  function setDrawerOpen(open) {
    if (!taslDrawer || !taslBackdrop) return;
    taslDrawer.hidden = !open;
    taslBackdrop.hidden = !open;
    if (btnOpenDrawer) btnOpenDrawer.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) renderTaslDrawer();
  }

  if (btnOpenDrawer) {
    btnOpenDrawer.addEventListener('click', function () { setDrawerOpen(taslDrawer ? taslDrawer.hidden : true); });
  }
  if (btnCloseDrawer) {
    btnCloseDrawer.addEventListener('click', function () { setDrawerOpen(false); });
  }
  if (taslBackdrop) {
    taslBackdrop.addEventListener('click', function () { setDrawerOpen(false); });
  }

  var btnExpPlain = document.getElementById('btn-export-tasl-plain');
  var btnExpMd = document.getElementById('btn-export-tasl-md');
  var btnExpHtml = document.getElementById('btn-export-tasl-html');
  var btnClearTasl = document.getElementById('btn-clear-tasl');
  var exportStatus = document.getElementById('tasl-export-status');

  function flashExportMsg(msg) {
    if (!exportStatus) return;
    exportStatus.textContent = msg;
    setTimeout(function () { exportStatus.textContent = ''; }, 2400);
  }

  if (btnExpPlain) {
    btnExpPlain.addEventListener('click', function () {
      var list = loadSavedTasl();
      if (!list.length) { flashExportMsg('Danh sách đang trống.'); return; }
      var text = 'DANH SÁCH GHI CÔNG NGUỒN ẢNH (CHUẨN WIKIMEDIA TASL)\n\n' +
        list.map(function (it, i) { return (i + 1) + '. ' + formatSingleTaslPlain(it); }).join('\n');
      copyTextWithFeedback(btnExpPlain, text);
      flashExportMsg('Đã sao chép ' + list.length + ' ghi công!');
    });
  }
  if (btnExpMd) {
    btnExpMd.addEventListener('click', function () {
      var list = loadSavedTasl();
      if (!list.length) { flashExportMsg('Danh sách đang trống.'); return; }
      var md = '# Danh sách ghi công nguồn ảnh (Chuẩn Wikimedia TASL)\n\n' +
        '| STT | Tiêu đề ảnh | Tác giả | Giấy phép | Nguồn gốc |\n' +
        '| :---: | --- | --- | :---: | --- |\n' +
        list.map(function (it, i) {
          var t = String(it.title || '').replace(/\|/g, '\\|');
          var a = String(it.author_name || '').replace(/\|/g, '\\|');
          var lic = '[' + (it.license_code || '') + '](' + (it.license_url || '#') + ')';
          var src = '[Wikimedia / Nguồn](' + (it.source_url || '#') + ')';
          return '| ' + (i + 1) + ' | ' + t + ' | ' + a + ' | ' + lic + ' | ' + src + ' |';
        }).join('\n') + '\n';
      downloadFile('ghi-cong-tasl.md', md, 'text/markdown;charset=utf-8');
      flashExportMsg('Đã tải ghi-cong-tasl.md (' + list.length + ' ảnh).');
    });
  }
  if (btnExpHtml) {
    btnExpHtml.addEventListener('click', function () {
      var list = loadSavedTasl();
      if (!list.length) { flashExportMsg('Danh sách đang trống.'); return; }
      var rows = list.map(function (it) {
        return '<li><a href="' + escapeHtml(it.source_url || '#') + '">' + escapeHtml(it.title || '') + '</a>' +
          ' — Tác giả: <strong>' + escapeHtml(it.author_name || '') + '</strong>' +
          ' · Giấy phép: <a href="' + escapeHtml(it.license_url || '#') + '">' + escapeHtml(it.license_code || '') + '</a></li>';
      }).join('\n');
      var doc = '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Danh sách ghi công TASL</title></head>' +
        '<body style="font-family:system-ui,sans-serif;max-width:860px;margin:2rem auto;line-height:1.6;">' +
        '<h1>Danh sách ghi công nguồn ảnh (Chuẩn Wikimedia TASL)</h1><ol>\n' + rows + '\n</ol></body></html>';
      downloadFile('ghi-cong-tasl.html', doc, 'text/html;charset=utf-8');
      flashExportMsg('Đã tải ghi-cong-tasl.html (' + list.length + ' ảnh).');
    });
  }
  if (btnClearTasl) {
    btnClearTasl.addEventListener('click', function () {
      saveSavedTasl([]);
      syncSavedButtons();
      renderTaslDrawer();
      flashExportMsg('Đã xóa toàn bộ danh sách.');
    });
  }

  // Delegated click for Save TASL & Remove from drawer
  document.addEventListener('click', function (ev) {
    var saveBtn = ev.target.closest ? ev.target.closest('[data-save-tasl]') : null;
    if (saveBtn) {
      ev.preventDefault();
      try {
        var obj = JSON.parse(saveBtn.getAttribute('data-save-tasl') || '{}');
        toggleSavedItem(obj);
      } catch (e) {}
      return;
    }
    var remBtn = ev.target.closest ? ev.target.closest('[data-remove-tasl-id]') : null;
    if (remBtn) {
      var rid = remBtn.getAttribute('data-remove-tasl-id');
      var list = loadSavedTasl().filter(function (x) { return x.id !== rid; });
      saveSavedTasl(list);
      syncSavedButtons();
      renderTaslDrawer();
    }
  });
  syncSavedButtons();

  // ========================================================================
  // PHASE B: FULLSCREEN IMAGE LIGHTBOX (Phím tắt Esc / ← / →)
  // ========================================================================
  var lightboxEl = document.getElementById('iv-lightbox');
  var lbImg = document.getElementById('iv-lb-img');
  var lbTitle = document.getElementById('iv-lb-title');
  var lbSub = document.getElementById('iv-lb-sub');
  var lbSave = document.getElementById('iv-lb-save');
  var lbCopy = document.getElementById('iv-lb-copy');
  var lbDetail = document.getElementById('iv-lb-detail');
  var lbOrig = document.getElementById('iv-lb-orig');
  var lbPrev = document.getElementById('iv-lb-prev');
  var lbNext = document.getElementById('iv-lb-next');
  var lbItems = [];
  var lbIndex = -1;

  function renderLightboxCurrent() {
    if (!lightboxEl || lbIndex < 0 || lbIndex >= lbItems.length) return;
    var item = lbItems[lbIndex];
    if (lbImg) {
      lbImg.src = item.original_url || item.thumb_url || '';
      lbImg.alt = item.title || '';
    }
    if (lbTitle) lbTitle.textContent = item.title || '';
    if (lbSub) {
      lbSub.textContent =
        'Tác giả: ' + (item.author_name || '') + ' · Giấy phép: ' + (item.license_code || '') +
        (lbItems.length > 1 ? ' · Ảnh ' + (lbIndex + 1) + '/' + lbItems.length : '');
    }
    if (lbDetail) lbDetail.href = item.detail_url || '#';
    if (lbOrig) lbOrig.href = item.original_url || '#';
    if (lbSave) {
      lbSave.setAttribute('data-image-id', item.id || '');
      lbSave.setAttribute('data-save-tasl', JSON.stringify(item));
      lbSave.classList.add('btn-save-tasl');
      syncSavedButtons();
    }
    if (lbPrev) lbPrev.hidden = lbItems.length <= 1;
    if (lbNext) lbNext.hidden = lbItems.length <= 1;
  }

  function closeLightbox() {
    if (!lightboxEl) return;
    lightboxEl.hidden = true;
    lbIndex = -1;
  }

  if (lightboxEl) {
    document.addEventListener('click', function (ev) {
      var trigger = ev.target.closest ? ev.target.closest('[data-lightbox-item]') : null;
      if (trigger) {
        ev.preventDefault();
        var triggers = Array.prototype.slice.call(document.querySelectorAll('[data-lightbox-item]'));
        lbItems = [];
        var targetIdx = 0;
        var seenIds = {};
        triggers.forEach(function (el) {
          try {
            var it = JSON.parse(el.getAttribute('data-lightbox-item') || '{}');
            if (!it.id) return;
            if (seenIds[it.id] === undefined) {
              seenIds[it.id] = lbItems.length;
              lbItems.push(it);
            }
            if (el === trigger) targetIdx = seenIds[it.id];
          } catch (e) {}
        });
        if (lbItems.length) {
          lbIndex = targetIdx;
          lightboxEl.hidden = false;
          renderLightboxCurrent();
        }
        return;
      }
      if (ev.target.closest && ev.target.closest('[data-lightbox-close]')) {
        closeLightbox();
      }
    });

    if (lbPrev) {
      lbPrev.addEventListener('click', function () {
        if (!lbItems.length) return;
        lbIndex = (lbIndex - 1 + lbItems.length) % lbItems.length;
        renderLightboxCurrent();
      });
    }
    if (lbNext) {
      lbNext.addEventListener('click', function () {
        if (!lbItems.length) return;
        lbIndex = (lbIndex + 1) % lbItems.length;
        renderLightboxCurrent();
      });
    }
    if (lbCopy) {
      lbCopy.addEventListener('click', function () {
        if (lbIndex >= 0 && lbItems[lbIndex]) {
          copyTextWithFeedback(lbCopy, formatSingleTaslPlain(lbItems[lbIndex]));
        }
      });
    }

    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') {
        if (lightboxEl && !lightboxEl.hidden) closeLightbox();
        if (taslDrawer && !taslDrawer.hidden) setDrawerOpen(false);
      } else if (lightboxEl && !lightboxEl.hidden && lbItems.length > 1) {
        if (ev.key === 'ArrowLeft') {
          lbIndex = (lbIndex - 1 + lbItems.length) % lbItems.length;
          renderLightboxCurrent();
        } else if (ev.key === 'ArrowRight') {
          lbIndex = (lbIndex + 1) % lbItems.length;
          renderLightboxCurrent();
        }
      }
    });
  }

  // ========================================================================
  // PHASE A: REVERSE IMAGE SEARCH (/api/public/search-by-image trên /gallery)
  // ========================================================================
  var revToggle = document.getElementById('reverse-search-toggle');
  var revPanel = document.getElementById('reverse-search-panel');
  var revDropzone = document.getElementById('reverse-dropzone');
  var revInput = document.getElementById('reverse-image-input');
  var revPrevRow = document.getElementById('reverse-preview-row');
  var revPrevImg = document.getElementById('reverse-preview-img');
  var revPrevName = document.getElementById('reverse-preview-name');
  var revPrevStatus = document.getElementById('reverse-preview-status');
  var revResetBtn = document.getElementById('reverse-reset-btn');

  function runReverseImageSearch(file) {
    if (!file || !liveResultsBody || !liveHeading) return;
    if (revPrevImg && revPrevRow) {
      var objUrl = URL.createObjectURL(file);
      revPrevImg.src = objUrl;
      revPrevRow.hidden = false;
    }
    if (revPrevName) revPrevName.textContent = file.name;
    if (revPrevStatus) revPrevStatus.textContent = 'Đang mã hóa đặc trưng thị giác SigLIP 768 chiều...';
    if (liveStatus) {
      liveStatus.textContent = 'Đang tìm ảnh tương đồng thị giác với "' + file.name + '"...';
      liveStatus.hidden = false;
    }

    var f = getGalleryFilterParams();
    var fd = new FormData();
    fd.append('image_file', file);
    fd.append('limit', String(f.limit));
    if (f.collection) fd.append('collection', f.collection);
    if (f.license) fd.append('license', f.license);
    if (f.orientation) fd.append('orientation', f.orientation);

    fetch('/api/public/search-by-image', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (liveStatus) liveStatus.hidden = true;
        if (!data || data.status !== 'ok') {
          var errMsg = (data && data.error) || 'Không thể tìm kiếm bằng ảnh tải lên.';
          if (revPrevStatus) revPrevStatus.textContent = errMsg;
          liveResultsBody.innerHTML = '<div class="alert alert-error" role="alert">' + escapeHtml(errMsg) + '</div>';
          return;
        }
        var items = data.results || [];
        if (revPrevStatus) {
          revPrevStatus.textContent = 'Hoàn tất so khớp trên ' + (data.total_candidates || 0) + ' ảnh · ' + (data.latency_ms || 0) + ' ms';
        }
        liveHeading.textContent = 'Ảnh tương đồng thị giác với "' + file.name + '" (' + items.length + ' ảnh)';
        if (liveMeta) {
          liveMeta.textContent = 'SigLIP Image-to-Image Upload · ' + (data.latency_ms || 0) + ' ms';
          liveMeta.hidden = false;
        }
        if (quickChips) quickChips.hidden = true;
        liveResultsBody.innerHTML = renderGalleryCards(items);
        syncSavedButtons();
      })
      .catch(function () {
        if (liveStatus) liveStatus.hidden = true;
        if (revPrevStatus) revPrevStatus.textContent = 'Lỗi kết nối dịch vụ tìm kiếm bằng ảnh.';
      });
  }

  if (revToggle && revPanel) {
    revToggle.addEventListener('click', function () {
      var open = revPanel.hidden;
      revPanel.hidden = !open;
      revToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }
  if (revDropzone && revInput) {
    revDropzone.addEventListener('click', function (ev) {
      if (ev.target && ev.target.id === 'reverse-reset-btn') return;
      revInput.click();
    });
    revDropzone.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter' || ev.key === ' ') {
        ev.preventDefault();
        revInput.click();
      }
    });
    revDropzone.addEventListener('dragover', function (ev) {
      ev.preventDefault();
      revDropzone.classList.add('is-dragover');
    });
    revDropzone.addEventListener('dragleave', function () {
      revDropzone.classList.remove('is-dragover');
    });
    revDropzone.addEventListener('drop', function (ev) {
      ev.preventDefault();
      revDropzone.classList.remove('is-dragover');
      var f = ev.dataTransfer && ev.dataTransfer.files ? ev.dataTransfer.files[0] : null;
      if (f) runReverseImageSearch(f);
    });
    revInput.addEventListener('change', function () {
      var f = revInput.files && revInput.files[0] ? revInput.files[0] : null;
      if (f) runReverseImageSearch(f);
    });
  }
  if (revResetBtn) {
    revResetBtn.addEventListener('click', function (ev) {
      ev.stopPropagation();
      if (revInput) revInput.value = '';
      if (revPrevRow) revPrevRow.hidden = true;
      if (liveResultsBody && initialResultsHtml) {
        liveResultsBody.innerHTML = initialResultsHtml;
        if (liveHeading) liveHeading.innerHTML = initialHeadingHtml;
        if (liveMeta) {
          liveMeta.innerHTML = initialMetaHtml;
          liveMeta.hidden = initialMetaHidden;
        }
        if (quickChips) quickChips.hidden = false;
        syncSavedButtons();
      }
    });
  }

  // ========================================================================
  // PHASE A: ADMIN ZERO-SHOT AI AUTO-TAGGING (/admin/api/suggest-tags)
  // ========================================================================
  var uploadFileInput = document.getElementById('image_file');
  var autoTagBox = document.getElementById('ai-autotag-box');
  var autoTagPreview = document.getElementById('ai-autotag-preview');
  var btnAutoTag = document.getElementById('btn-ai-suggest-tags');
  var autoTagStatus = document.getElementById('ai-autotag-status');
  var autoTagChips = document.getElementById('ai-tag-chips');

  if (uploadFileInput && autoTagBox && btnAutoTag) {
    uploadFileInput.addEventListener('change', function () {
      var f = uploadFileInput.files && uploadFileInput.files[0] ? uploadFileInput.files[0] : null;
      if (!f) {
        autoTagBox.hidden = true;
        return;
      }
      if (autoTagPreview) autoTagPreview.src = URL.createObjectURL(f);
      autoTagBox.hidden = false;
      if (autoTagStatus) autoTagStatus.textContent = 'Sẵn sàng phân tích ảnh bằng SigLIP.';
      if (autoTagChips) { autoTagChips.hidden = true; autoTagChips.innerHTML = ''; }
    });

    btnAutoTag.addEventListener('click', function () {
      var f = uploadFileInput.files && uploadFileInput.files[0] ? uploadFileInput.files[0] : null;
      if (!f) return;
      var csrf = btnAutoTag.getAttribute('data-csrf') || '';
      btnAutoTag.disabled = true;
      if (autoTagStatus) autoTagStatus.textContent = 'Đang phân tích ảnh & gợi ý từ khóa tiếng Việt...';

      var fd = new FormData();
      fd.append('_csrf', csrf);
      fd.append('image_file', f);

      fetch('/admin/api/suggest-tags', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          btnAutoTag.disabled = false;
          if (!data || data.status !== 'ok') {
            if (autoTagStatus) autoTagStatus.textContent = (data && data.error) || 'Không thể gợi ý lúc này.';
            return;
          }
          var colSelect = document.getElementById('collection_id');
          if (colSelect && data.best_collection_id) {
            colSelect.value = data.best_collection_id;
          }
          var tags = data.suggested_tags || [];
          var descEl = document.getElementById('description_tags');
          if (descEl && tags.length && !descEl.value.trim()) {
            descEl.value = tags.join(', ');
          }
          if (autoTagStatus) {
            autoTagStatus.textContent =
              'Gợi ý chủ đề: ' + (data.best_collection_name || '—') + ' (' + (data.latency_ms || 0) + ' ms)';
          }
          if (autoTagChips && tags.length) {
            autoTagChips.innerHTML =
              '<span style="font-size:0.78rem;color:var(--iv-muted);">Bấm để thêm/bỏ thẻ:</span> ' +
              tags.map(function (t) {
                return '<button type="button" class="ai-tag-chip-btn is-applied" data-ai-tag="' + escapeHtml(t) + '">+ ' + escapeHtml(t) + '</button>';
              }).join('');
            autoTagChips.hidden = false;
            autoTagChips.querySelectorAll('[data-ai-tag]').forEach(function (chip) {
              chip.addEventListener('click', function () {
                if (!descEl) return;
                var val = chip.getAttribute('data-ai-tag') || '';
                var parts = descEl.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
                var foundIdx = -1;
                for (var i = 0; i < parts.length; i++) {
                  if (parts[i].toLowerCase() === val.toLowerCase()) { foundIdx = i; break; }
                }
                if (foundIdx >= 0) {
                  parts.splice(foundIdx, 1);
                  chip.classList.remove('is-applied');
                } else {
                  parts.push(val);
                  chip.classList.add('is-applied');
                }
                descEl.value = parts.join(', ');
              });
            });
          }
        })
        .catch(function () {
          btnAutoTag.disabled = false;
          if (autoTagStatus) autoTagStatus.textContent = 'Lỗi kết nối dịch vụ AI.';
        });
    });
  }
})();
