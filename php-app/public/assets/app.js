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
    var limEl = document.getElementById('filter-limit');
    return {
      collection: colEl ? colEl.value : '',
      license: licEl ? licEl.value : '',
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
      return (
        '<article class="image-card">' +
          '<a class="card-thumb-link" href="' + escapeHtml(detailUrl) + '" aria-label="Xem chi tiết ảnh ' + escapeHtml(img.title) + '">' +
            '<img src="' + escapeHtml(thumbUrl) + '" alt="' + escapeHtml(img.title) + '" loading="lazy">' +
          '</a>' +
          '<div class="card-body">' +
            '<h3 class="card-title"><a href="' + escapeHtml(detailUrl) + '">' + escapeHtml(img.title) + '</a></h3>' +
            '<div class="inline-actions">' +
              '<span class="badge badge-license">' + escapeHtml(img.license_code || '') + '</span>' +
              colBadge +
            '</div>' +
            '<div class="card-attribution">' +
              '<div><strong>Tác giả:</strong> ' + escapeHtml(img.author_name || '') + '</div>' +
              '<div><strong>Giấy phép:</strong> <a href="' + escapeHtml(img.license_url || '#') + '" target="_blank" rel="noopener noreferrer">' + escapeHtml(img.license_label || img.license_code || '') + '</a></div>' +
              '<div><strong>Nguồn:</strong> ' + escapeHtml(img.source_url || '') + '</div>' +
            '</div>' +
            '<div class="card-actions">' +
              '<a class="btn btn-primary btn-sm" href="' + escapeHtml(origUrl) + '" target="_blank" rel="noopener noreferrer">Mở ảnh gốc</a>' +
              '<a class="btn btn-secondary btn-sm" href="' + escapeHtml(detailUrl) + '">Chi tiết &amp; ghi công</a>' +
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

          try {
            var nextUrl = new URL(window.location.href);
            nextUrl.pathname = '/gallery';
            nextUrl.searchParams.set('q', q);
            if (f.collection) nextUrl.searchParams.set('collection', f.collection);
            else nextUrl.searchParams.delete('collection');
            if (f.license) nextUrl.searchParams.set('license', f.license);
            else nextUrl.searchParams.delete('license');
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

  // Khi đổi bộ sưu tập hoặc giấy phép trên /gallery lúc đang có từ khóa -> lọc lại ngay
  if (liveForm) {
    ['filter-collection', 'filter-license'].forEach(function (id) {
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
})();
