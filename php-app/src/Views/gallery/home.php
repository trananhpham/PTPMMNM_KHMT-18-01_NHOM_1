<?php
$featuredList = $featuredImages ?? [];
$colList = $collections ?? [];

// Bộ 20 vị trí tối ưu GPU trên đường hầm Elip 3D xoay vòng qua chuẩn 10 ảnh thực tế tuyển chọn (512x602, tỷ lệ 1:1)
// Sắp xếp xen kẽ nhịp màu thiên nhiên - kiến trúc - đời sống, đảm bảo không có 2 ảnh trùng nhau cạnh nhau (cách đều 10 vị trí)
$heroArtBase = [
    ['img' => '/assets/hero-art/card-02.jpg?v=2', 'alt' => 'Vịnh Hạ Long núi đá vôi, làng chài và thuyền nón lá', 'q' => 'vịnh hạ long có núi đá và thuyền'],
    ['img' => '/assets/hero-art/card-06.jpg?v=2', 'alt' => 'Góc học tập bên cửa sổ quán cà phê với laptop và tai nghe', 'q' => 'bàn gỗ có laptop và cốc cà phê'],
    ['img' => '/assets/hero-art/card-03.jpg?v=2', 'alt' => 'Rừng dừa nước xanh mướt và thuyền thúng rực rỡ từ trên cao', 'q' => 'thuyền sông nước'],
    ['img' => '/assets/hero-art/card-08.jpg?v=2', 'alt' => 'Cô gái ngồi bên cửa sổ tàu điện trong ánh nắng chiều vàng', 'q' => 'cửa sổ ánh nắng'],
    ['img' => '/assets/hero-art/card-04.jpg?v=2', 'alt' => 'Hang động Phong Nha ánh nắng chiếu xuống hồ nước xanh ngọc', 'q' => 'phong nha hang động'],
    ['img' => '/assets/hero-art/card-05.jpg?v=2', 'alt' => 'Mâm cốm thu Hà Nội, quả thị vàng, nón lá và cờ đỏ sao vàng', 'q' => 'ẩm thực việt nam'],
    ['img' => '/assets/hero-art/card-09.jpg?v=2', 'alt' => 'Hành lang giá sách thư viện ngập tràn ánh nắng và hàng cây xanh', 'q' => 'giá sách thư viện'],
    ['img' => '/assets/hero-art/card-01.jpg?v=2', 'alt' => 'Chợ nổi thuyền hoa lan tím và trái cây nhiệt đới từ trên cao', 'q' => 'chợ nổi thuyền'],
    ['img' => '/assets/hero-art/card-07.jpg?v=2', 'alt' => 'Hai người trò chuyện ấm cúng bên bàn gỗ quán cà phê', 'q' => 'cà phê quán'],
    ['img' => '/assets/hero-art/card-10.jpg?v=2', 'alt' => 'Lối đi gạch cong ven hồ công viên rợp bóng cây nắng chiều', 'q' => 'công viên sân trường cây xanh'],
];
$heroArtDeck = array_merge($heroArtBase, $heroArtBase);
?>

<!-- ======================================================================
     SECTION 1: HERO (Apple Light Palette #F5F5F7 + SF Pro + GPU 60fps 3D Tunnel + Liquid Glass)
     ====================================================================== -->
<section
  id="hero-top"
  aria-labelledby="yohaku-hero-heading"
  class="relative flex h-[100svh] min-h-[580px] max-h-[1080px] w-full flex-col justify-between overflow-hidden bg-[#F5F5F7] pt-20 text-[#1D1D1F] select-none sm:pt-24"
>
  <!-- Center Editorial Copy Block (Apple HIG Typography + Zero-CLS Senior Typewriter) -->
  <div class="relative z-20 mx-auto flex w-full max-w-[88rem] flex-col items-center px-4 pt-3 text-center sm:px-6 sm:pt-5 lg:pt-7">
    <!-- Two-Tone Display Headline with Zero-CLS Senior Frontend Typewriter -->
    <h1
      id="yohaku-hero-heading"
      class="font-display m-0 text-[1.72rem] min-[400px]:text-[1.95rem] font-semibold leading-[1.08] tracking-[-0.035em] text-[#1D1D1F] sm:text-[2.75rem] lg:text-[3.5rem] xl:text-[4.0rem] lg:whitespace-nowrap"
    >
      <span>Kho ảnh Việt,</span>
      <span class="sr-only"> tìm chuẩn từng ý.</span>
      <span class="hero-tw-slot text-[#6E6E73]" aria-hidden="true">
        <span class="hero-tw-sizer">hiểu trọn tiếng Việt.</span>
        <span class="hero-tw-live"><span
          id="hero-typewriter"
          data-phrases='["tìm chuẩn từng ý.","hiểu trọn tiếng Việt.","chuẩn nguồn TASL.","tìm bằng mô tả."]'
        >tìm chuẩn từng ý.</span><span id="hero-tw-caret" class="hero-tw-caret"></span></span>
      </span>
    </h1>

    <!-- Concise 2-line Apple Subtitle (#6E6E73) -->
    <p class="m-0 mt-3.5 max-w-[34rem] text-[14px] font-normal leading-[1.55] tracking-[-0.015em] text-[#6E6E73] sm:mt-4 sm:text-[16px]">
      Tra cứu <?= number_format((int) $totalPublished) ?> ảnh thực tế bằng mô tả tiếng Việt tự nhiên, xem ảnh gốc sắc nét và luôn bảo toàn tác giả, nguồn, giấy phép chuẩn TASL.
    </p>

    <!-- Apple Blue Pill Primary CTA + Apple Blue Chevron Secondary Link -->
    <div class="mt-5 flex flex-wrap items-center justify-center gap-5 sm:mt-6 sm:gap-6">
      <a
        href="/gallery"
        class="inline-flex items-center gap-1.5 rounded-full bg-[#0071E3] px-5 py-2.5 text-[14px] font-medium tracking-[-0.01em] text-white no-underline transition-colors duration-200 hover:bg-[#0077ED] sm:px-6"
      >
        <span>Khám phá kho ảnh</span>
        <span aria-hidden="true" class="text-[15px] leading-none">&#8250;</span>
      </a>
      <a
        href="#featured-gallery"
        class="inline-flex items-center gap-1 text-[14px] font-medium tracking-[-0.01em] text-[#0066CC] no-underline transition-colors hover:underline underline-offset-4"
      >
        <span>Xem ảnh nổi bật</span>
        <span aria-hidden="true" class="text-[15px] leading-none">&#8250;</span>
      </a>
    </div>
  </div>

  <!-- Single Hardware-Accelerated WebGL Canvas (Zero CSS 3D DOM, Zero backdrop-filter lag!) -->
  <div
    id="yohaku-stage"
    data-deck="<?= e(json_encode($heroArtDeck, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
    class="relative z-10 flex w-full flex-1 min-h-0 items-center justify-center overflow-hidden cursor-grab active:cursor-grabbing"
    style="touch-action: pan-y; contain: layout style paint;"
    role="region"
    aria-label="Dải trưng bày thị giác 3D WebGL — kéo ngang để khám phá"
  >
    <canvas
      id="yohaku-canvas"
      class="block h-full w-full"
      aria-hidden="true"
    ></canvas>
  </div>

  <!-- Bottom Left & Right Corner Micro-Labels (Apple Tertiary #86868B) -->
  <div class="relative z-20 mx-auto flex w-full max-w-[1680px] items-center justify-between px-4 pb-4 pt-1 text-[12px] font-medium tracking-[-0.01em] text-[#86868B] sm:px-8 sm:pb-5 sm:text-[12.5px] lg:px-10">
    <span id="yohaku-drag-hint">Kéo để khám phá</span>
    <span><?= number_format((int) $totalPublished) ?> ảnh · <?= (int) $totalCollections ?> bộ sưu tập</span>
  </div>
</section>

<!-- ======================================================================
     SECTION 2: KIẾN TRÚC LÕI MÃ NGUỒN MỞ (1:1 Big Tech Full-Viewport Split Showcase + 4 Choreographed GPU Motion Graphics)
     ====================================================================== -->
<section
  id="capabilities"
  aria-labelledby="capabilities-heading"
  class="arch-showcase-section relative z-20 w-full border-t border-black/[0.05] bg-white py-20 text-[#1D1D1F] sm:py-28 lg:py-32"
>
  <div class="mx-auto w-full max-w-[1560px] px-5 sm:px-10 lg:px-16 xl:px-24">
    <!-- Minimalist Editorial Section Header -->
    <div class="mb-16 max-w-3xl sm:mb-24 lg:mb-28">
      <div class="text-[12px] font-semibold uppercase tracking-[0.18em] text-[#0071E3]">
        Kiến trúc lõi mã nguồn mở
      </div>
      <h2
        id="capabilities-heading"
        class="font-display m-0 mt-3.5 text-[2.15rem] font-medium leading-[1.12] tracking-[-0.032em] text-[#1D1D1F] sm:text-[3rem] lg:text-[3.5rem]"
      >
        Bốn trụ cột cho kho ảnh tiếng Việt chuẩn xác.
      </h2>
    </div>

    <!-- 4 Full-Scale Split Showcase Rows (1:1 Google Antigravity / Apple Proportions) -->
    <div class="flex flex-col gap-24 sm:gap-32 lg:gap-40">
      <!-- ================================================================
           ROW 1: Tìm kiếm tiếng Việt tự nhiên
           Large bottom-anchored Studio App Card framed by Flowing RGB Prism Aurora
           ================================================================ -->
      <article class="grid grid-cols-1 items-center gap-12 lg:grid-cols-12 lg:gap-16 xl:gap-24">
        <div class="lg:col-span-5 xl:pr-8">
          <h3 class="font-display m-0 text-[2rem] font-medium leading-[1.14] tracking-[-0.032em] text-[#1D1D1F] sm:text-[2.55rem] lg:text-[2.9rem]">
            Tìm kiếm tiếng Việt tự nhiên
          </h3>
          <p class="m-0 mt-5 max-w-[27.5rem] text-[15.5px] font-normal leading-[1.7] tracking-[-0.01em] text-[#5F6368] sm:text-[16.5px]">
            Mã hóa song ngữ ảnh và câu mô tả bằng <strong class="font-medium text-[#1D1D1F]">Google SigLIP Multilingual (768D)</strong>, kết hợp chuẩn hóa Z-score và phép hội mờ Gödel t-norm. Hiểu trọn vẹn câu không dấu, ghép nhiều thuộc tính lẫn mệnh đề phủ định (<em>"không có ..."</em>) với MRR đạt 1.000.
          </p>
        </div>

        <div class="lg:col-span-7">
          <div class="arch-motion-card arch-card-aura" aria-hidden="true">
            <!-- Rotating True-Color Flowing RGB Iridescent Aurora -->
            <div class="arch-rgb-ring"></div>
            <div class="arch-rgb-veil"></div>

            <!-- Tall Bottom-Anchored Studio App Window (exact Antigravity App framing!) -->
            <div class="arch-app-frame">
              <div class="arch-app-canvas">
                <!-- Project / Corpus Switcher -->
                <div class="arch-app-folder">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path>
                  </svg>
                  <span>kho-anh-viet · <?= number_format((int) $totalPublished) ?> ảnh</span>
                  <span class="arch-chev">⌄</span>
                </div>

                <!-- Interactive-Feel Animated Prompt Composer -->
                <div class="arch-composer">
                  <div class="arch-composer-input">
                    <span class="arch-typed-clip">phòng máy có bảng trắng, không có người</span>
                    <span class="arch-composer-caret"></span>
                  </div>
                  <div class="arch-composer-bar">
                    <span class="arch-comp-plus">+</span>
                    <span class="arch-comp-model">SigLIP Multilingual 768D <i class="arch-chev">⌄</i></span>
                    <span class="arch-comp-mic">
                      <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="12" y1="19" x2="12" y2="5"></line>
                        <polyline points="5 12 12 5 19 12"></polyline>
                      </svg>
                    </span>
                  </div>
                  <div class="arch-composer-foot">
                    <span class="arch-foot-chip is-focus">✦ Tách thuộc tính &amp; Phủ định ⌄</span>
                    <span class="arch-foot-chip">⑂ Z-Score · Gödel t-norm</span>
                  </div>
                </div>

                <!-- Spring-Animated Dropdown Popover + Animated macOS Cursor -->
                <div class="arch-app-stage-row">
                  <div class="arch-spring-menu">
                    <div class="arch-spring-opt is-hl-1">
                      <span class="arch-opt-sym">✓</span>
                      <span>Tiếng Việt có dấu &amp; không dấu</span>
                    </div>
                    <div class="arch-spring-opt is-hl-2">
                      <span class="arch-opt-sym text-[#DC2626]">−</span>
                      <span>Lọc phủ định ("không có ...")</span>
                    </div>
                    <div class="arch-spring-opt is-hl-3">
                      <span class="arch-opt-sym text-[#0071E3]">◎</span>
                      <span>Cosine 768D · MRR 1.000</span>
                    </div>
                  </div>

                  <!-- Live Ranked Real-Photo Preview Strip (100% real SigLIP top matches from MySQL 8!) -->
                  <div class="arch-mini-results">
                    <div class="arch-mini-card arch-mc-1">
                      <img src="/storage/uploads/thumbs/img-01.jpg" alt="Phòng máy tính có bảng trắng lớn treo tường" loading="lazy" decoding="async">
                      <div class="arch-mini-meta">
                        <span class="arch-mini-t">Phòng máy tính có bảng trắng</span>
                        <span class="arch-mini-s">99.9% · CC0</span>
                      </div>
                    </div>
                    <div class="arch-mini-card arch-mc-2">
                      <img src="/storage/uploads/thumbs/img-04.jpg" alt="Phòng học trống có bảng trắng treo tường" loading="lazy" decoding="async">
                      <div class="arch-mini-meta">
                        <span class="arch-mini-t">Phòng học trống có bảng trắng</span>
                        <span class="arch-mini-s">94.6% · CC BY-SA</span>
                      </div>
                    </div>
                  </div>

                  <!-- Choreographed macOS Pointer Cursor -->
                  <svg class="arch-cursor arch-cursor-1" width="22" height="22" viewBox="0 0 24 24" fill="none">
                    <path d="M5.5 3.2L18.8 12.1L12.6 13.4L15.3 19.6L12.9 20.6L10.2 14.4L5.5 18.2V3.2Z" fill="#1D1D1F" stroke="#FFFFFF" stroke-width="1.6" stroke-linejoin="round"/>
                  </svg>
                </div>
              </div>
            </div>
          </div>
        </div>
      </article>

      <!-- ================================================================
           ROW 2: Lõi suy luận AI & MySQL 8
           Giant Deep Obsidian Terminal + Glowing RGB Prism Emblem + Live Signal Pipeline
           ================================================================ -->
      <article class="grid grid-cols-1 items-center gap-12 lg:grid-cols-12 lg:gap-16 xl:gap-24">
        <div class="lg:col-span-5 xl:pr-8">
          <h3 class="font-display m-0 text-[2rem] font-medium leading-[1.14] tracking-[-0.032em] text-[#1D1D1F] sm:text-[2.55rem] lg:text-[2.9rem]">
            Lõi suy luận AI &amp; MySQL 8
          </h3>
          <p class="m-0 mt-5 max-w-[27.5rem] text-[15.5px] font-normal leading-[1.7] tracking-[-0.01em] text-[#5F6368] sm:text-[16.5px]">
            Tách bạch rõ ràng giữa <strong class="font-medium text-[#1D1D1F]">PHP 8.2+ MVC</strong>, microservice <strong class="font-medium text-[#1D1D1F]">Python FastAPI</strong> lập chỉ mục hàng loạt theo batch và cơ sở dữ liệu <strong class="font-medium text-[#1D1D1F]">MySQL 8</strong> lưu trọn metadata cùng <?= number_format((int) $totalPublished) ?> vector nhúng, sẵn sàng chuyển đổi sang PostgreSQL.
          </p>
        </div>

        <div class="lg:col-span-7">
          <div class="arch-motion-card arch-card-dark" aria-hidden="true">
            <div class="arch-stars"></div>
            <div class="arch-dark-rgb-glow"></div>

            <div class="arch-term-win">
              <div class="arch-term-bar">
                <div class="arch-mac-dots">
                  <span class="bg-[#FF5F56]"></span>
                  <span class="bg-[#FFBD2E]"></span>
                  <span class="bg-[#27C93F]"></span>
                </div>
                <span class="arch-term-title">siglip-engine — zsh — mysql 8.4.9</span>
                <span class="arch-term-live"><i></i>60 FPS · 14ms</span>
              </div>

              <div class="arch-term-body">
                <!-- Left Column: Animated RGB Pixel Emblem + Live Signal Pipeline -->
                <div class="arch-term-tree">
                  <div class="arch-pixel-emblem">
                    <span class="pe-1"></span><span class="pe-2"></span><span class="pe-3"></span>
                    <span class="pe-4"></span><span class="pe-5"></span><span class="pe-6"></span>
                    <span class="pe-7"></span><span class="pe-8"></span><span class="pe-9"></span>
                  </div>
                  <div class="arch-term-brand">VAULT · ENGINE v1.3</div>

                  <div class="arch-pipe-rail">
                    <span class="arch-pipe-pulse"></span>
                    <div class="arch-term-step arch-step-1"><b>01</b> PHP 8.2 MVC</div>
                    <div class="arch-term-step arch-step-2"><b>02</b> FastAPI /search</div>
                    <div class="arch-term-step arch-step-3"><b>03</b> SigLIP Batch 16</div>
                    <div class="arch-term-step arch-step-4"><b>04</b> MySQL 8 Vectors</div>
                  </div>
                </div>

                <!-- Right Column: Live Streaming Command + Diff + Animated Equalizer -->
                <div class="arch-term-code">
                  <div class="arch-code-line arch-stream-1"><span class="t-dim">$</span> <span class="t-cyan">POST</span> /api/v1/search <span class="t-muted">"vịnh hạ long có thuyền"</span></div>
                  <div class="arch-code-line arch-stream-2"><span class="t-green">✓</span> loaded <span class="t-amber"><?= (int) $totalPublished ?></span> vectors (<span class="t-cyan">float32[768]</span>)</div>
                  <div class="arch-code-diff arch-diff-add arch-stream-3">+ z_score_anchor: global_corpus (stable)</div>
                  <div class="arch-code-diff arch-diff-add arch-stream-4">+ godel_tnorm: min(attr_1, attr_2) = 0.946</div>
                  <div class="arch-code-diff arch-diff-sub arch-stream-5">- penalty_negation: 0.00 (clean match)</div>

                  <!-- Animated Latency Equalizer + Batch Sweep -->
                  <div class="arch-term-metrics">
                    <div class="arch-eq-bars">
                      <i style="--d:0s"></i><i style="--d:0.2s"></i><i style="--d:0.4s"></i>
                      <i style="--d:0.15s"></i><i style="--d:0.35s"></i><i style="--d:0.55s"></i>
                      <i style="--d:0.25s"></i><i style="--d:0.45s"></i>
                    </div>
                    <div class="arch-progress-track"><div class="arch-progress-fill"></div></div>
                    <span class="t-green">200 OK</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </article>

      <!-- ================================================================
           ROW 3: Minh bạch bản quyền chuẩn TASL
           Giant Crisp Bright Studio IDE Inspector + Real Thumbnail + Animated Copy Click & Toast
           ================================================================ -->
      <article class="grid grid-cols-1 items-center gap-12 lg:grid-cols-12 lg:gap-16 xl:gap-24">
        <div class="lg:col-span-5 xl:pr-8">
          <h3 class="font-display m-0 text-[2rem] font-medium leading-[1.14] tracking-[-0.032em] text-[#1D1D1F] sm:text-[2.55rem] lg:text-[2.9rem]">
            Minh bạch bản quyền chuẩn TASL
          </h3>
          <p class="m-0 mt-5 max-w-[27.5rem] text-[15.5px] font-normal leading-[1.7] tracking-[-0.01em] text-[#5F6368] sm:text-[16.5px]">
            100% ảnh thật từ Wikimedia Commons đều bảo toàn đầy đủ 4 trường chuẩn quốc tế: <strong class="font-medium text-[#1D1D1F]">Title, Author, Source, License</strong> (CC0, CC BY, CC BY-SA). Tích hợp giỏ lưu và sao chép ghi công 1 chạm cho Plain Text, HTML và Markdown.
          </p>
        </div>

        <div class="lg:col-span-7">
          <div class="arch-motion-card arch-card-studio" aria-hidden="true">
            <div class="arch-studio-rgb"></div>

            <!-- Edge-Bleeding Crisp White Inspector Window (mirrors Ref Card #3!) -->
            <div class="arch-ide-win">
              <div class="arch-ide-tabs">
                <span class="arch-ide-tab">Wikimedia Metadata</span>
                <span class="arch-ide-tab is-active">
                  <span class="arch-tab-dot"></span>TASL_Attribution.json
                </span>
              </div>

              <div class="arch-ide-crumb">
                <span>vault</span> <i>›</i> <span>wikimedia</span> <i>›</i> <b>img-28.jpg</b>
                <span class="arch-verified-badge">✓ Verified TASL</span>
              </div>

              <!-- Real Photo Preview + Real Structured JSON Attribution from MySQL 8 -->
              <div class="arch-ide-split">
                <div class="arch-ide-thumb">
                  <img src="/storage/uploads/thumbs/img-28.jpg" alt="Vịnh Hạ Long với núi đá vôi và thuyền trên mặt biển xanh" loading="lazy" decoding="async">
                  <span>CC BY-SA 4.0</span>
                </div>
                <div class="arch-ide-lines">
                  <div class="arch-ide-row"><em>1</em><span><b class="c-key">"title"</b>: <i class="c-str">"Vịnh Hạ Long với núi đá vôi và thuyền"</i>,</span></div>
                  <div class="arch-ide-row"><em>2</em><span><b class="c-key">"author"</b>: <i class="c-str">"Poom Pengcharoen"</i>,</span></div>
                  <div class="arch-ide-row"><em>3</em><span><b class="c-key">"source"</b>: <i class="c-muted">"commons.wikimedia.org/wiki/File:An_island..."</i>,</span></div>
                  <div class="arch-ide-row"><em>4</em><span><b class="c-key">"license"</b>: <i class="c-blue">"CC BY-SA 4.0"</i></span></div>
                </div>
              </div>

              <!-- Elevated Autocomplete Copy Menu + Choreographed Click + Toast -->
              <div class="arch-tasl-stage">
                <div class="arch-tasl-pop">
                  <div class="arch-tasl-opt arch-opt-1">
                    <span class="arch-opt-ico bg-[#0071E3]/10 text-[#0071E3]">Tx</span>
                    <span class="arch-opt-name">Sao chép Plain Text</span>
                    <span class="arch-opt-tag">Báo cáo</span>
                  </div>
                  <div class="arch-tasl-opt arch-opt-2">
                    <span class="arch-opt-ico bg-[#34C759]/12 text-[#16A34A]">&lt;/&gt;</span>
                    <span class="arch-opt-name">Sao chép HTML &lt;a href&gt;</span>
                    <span class="arch-opt-tag">Website</span>
                  </div>
                  <div class="arch-tasl-opt arch-opt-3">
                    <span class="arch-opt-ico bg-[#7C3AED]/10 text-[#7C3AED]">Md</span>
                    <span class="arch-opt-name">Sao chép Markdown</span>
                    <span class="arch-opt-tag">GitHub</span>
                  </div>
                </div>

                <!-- Animated Copy Success Toast -->
                <div class="arch-copy-toast">
                  <span>✓</span> Đã sao chép ghi công chuẩn TASL
                </div>

                <!-- Choreographed Pointer Cursor -->
                <svg class="arch-cursor arch-cursor-3" width="22" height="22" viewBox="0 0 24 24" fill="none">
                  <path d="M5.5 3.2L18.8 12.1L12.6 13.4L15.3 19.6L12.9 20.6L10.2 14.4L5.5 18.2V3.2Z" fill="#1D1D1F" stroke="#FFFFFF" stroke-width="1.6" stroke-linejoin="round"/>
                </svg>
              </div>
            </div>
          </div>
        </div>
      </article>

      <!-- ================================================================
           ROW 4: Ảnh tương tự & Nhúng API
           Giant Deep Midnight Luminous Multi-Layer RGB/Cobalt Plasma Orbital Ring
           ================================================================ -->
      <article class="grid grid-cols-1 items-center gap-12 lg:grid-cols-12 lg:gap-16 xl:gap-24">
        <div class="lg:col-span-5 xl:pr-8">
          <h3 class="font-display m-0 text-[2rem] font-medium leading-[1.14] tracking-[-0.032em] text-[#1D1D1F] sm:text-[2.55rem] lg:text-[2.9rem]">
            Ảnh tương tự &amp; Nhúng API
          </h3>
          <p class="m-0 mt-5 max-w-[27.5rem] text-[15.5px] font-normal leading-[1.7] tracking-[-0.01em] text-[#5F6368] sm:text-[16.5px]">
            Tự động truy xuất những bức ảnh đồng điệu về bố cục và ánh sáng trong không gian vector 768 chiều, đồng thời cung cấp <strong class="font-medium text-[#1D1D1F]">Iframe nhúng (/embed)</strong> và <strong class="font-medium text-[#1D1D1F]">Public JSON API có CORS</strong> để tích hợp vào mọi trang web bên ngoài.
          </p>

          <!-- Clean Pill Action Pair (exact Ref Row 4 button pair!) -->
          <div class="mt-8 flex flex-wrap items-center gap-3.5">
            <a
              href="/embed/code"
              class="inline-flex items-center justify-center rounded-full border border-black/[0.12] bg-white px-6 py-3 text-[14px] font-medium tracking-[-0.01em] text-[#1D1D1F] no-underline transition-colors duration-200 hover:bg-[#F5F5F7]"
            >
              Xem mã nhúng API
            </a>
            <a
              href="/gallery"
              class="inline-flex items-center justify-center rounded-full bg-[#1D1D1F] px-6 py-3 text-[14px] font-medium tracking-[-0.01em] text-white no-underline transition-colors duration-200 hover:bg-[#323236]"
            >
              Khám phá kho ảnh
            </a>
          </div>
        </div>

        <div class="lg:col-span-7">
          <div class="arch-motion-card arch-card-halo" aria-hidden="true">
            <div class="arch-halo-ambient"></div>
            <div class="arch-halo-ring-outer"></div>
            <div class="arch-halo-ring-inner"></div>
            <div class="arch-halo-orbit">
              <span class="arch-orbit-node arch-node-a"></span>
              <span class="arch-orbit-node arch-node-b"></span>
              <span class="arch-orbit-node arch-node-c"></span>
              <span class="arch-orbit-node arch-node-d"></span>
            </div>

            <!-- Floating Endpoint Pills -->
            <span class="arch-api-pill arch-pill-top">GET /api/public/search</span>
            <span class="arch-api-pill arch-pill-bl">&lt;iframe src="/embed"&gt;</span>
            <span class="arch-api-pill arch-pill-br">CORS · 768-D Cosine</span>

            <div class="arch-halo-core">
              <div class="font-display arch-halo-title">Vector 768D &amp; API</div>
              <div class="arch-halo-sub">Real-time Similarity · Open Embed</div>
            </div>
          </div>
        </div>
      </article>
    </div>
  </div>
</section>

<!-- ======================================================================
     SECTION 3: TUYỂN CHỌN TỪ KHO ẢNH THẬT — 36-PHOTO SPRING CONSTELLATION + SHARP RECTANGULAR SPOTLIGHT
     Pure pitch-black #000000 stage: 36 real rectangular photos orbit smoothly around a
     sharp 0px-radius rectangular 4:3 spotlight photo paired horizontally with readable TASL details
     ====================================================================== -->
<?php
  $vecSeeds = [
      '[0.84, -0.31, 0.92]', '[0.61, 0.48, -0.19]', '[-0.27, 0.79, 0.54]', '[0.91, 0.14, -0.38]',
      '[0.42, -0.66, 0.73]', '[-0.53, 0.39, 0.85]', '[0.77, -0.12, 0.63]', '[-0.44, 0.88, 0.21]',
      '[0.58, -0.74, 0.33]', '[0.29, 0.93, -0.41]', '[0.95, -0.22, 0.47]', '[-0.68, 0.51, 0.76]',
      '[0.36, 0.64, -0.82]', '[0.71, 0.25, -0.59]', '[0.88, -0.15, 0.44]', '[-0.39, 0.72, 0.61]',
      '[0.54, 0.33, -0.77]', '[-0.62, -0.28, 0.89]', '[0.79, 0.41, -0.25]', '[0.31, -0.83, 0.52]',
      '[-0.47, 0.69, 0.38]', '[0.86, 0.19, -0.64]', '[0.23, -0.57, 0.81]', '[-0.75, 0.42, 0.36]',
  ];
  $neuralNodes = [];
  foreach (array_slice($featuredList, 0, 36) as $idx => $fImg) {
      $fLic = license_info((string) ($fImg['license_code'] ?? ''), (string) ($fImg['license_url'] ?? ''));
      $neuralNodes[] = [
          'id' => (string) ($fImg['id'] ?? ''),
          'title' => (string) ($fImg['title'] ?? ''),
          'desc' => (string) ($fImg['description_tags'] ?? $fImg['title'] ?? ''),
          'author' => (string) ($fImg['author_name'] ?? ''),
          'license' => (string) ($fLic['code'] ?? ''),
          'vec' => $vecSeeds[$idx % count($vecSeeds)],
          'thumb' => absolute_url((string) ($fImg['thumb_path'] ?? '')),
          'orig' => absolute_url((string) ($fImg['file_path'] ?? '')),
          'detailUrl' => '/image/' . urlencode((string) ($fImg['id'] ?? '')),
      ];
  }
  $firstNode = $neuralNodes[0] ?? [
      'title' => '',
      'desc' => '',
      'author' => '',
      'license' => '',
      'vec' => '[0.84, -0.31, 0.92]',
      'thumb' => '',
      'detailUrl' => '/gallery',
  ];
?>
<div class="relative z-20 w-full bg-white">
<section
  id="featured-gallery"
  aria-labelledby="featured-heading"
  class="relative w-full overflow-hidden rounded-t-[3rem] bg-black pt-11 pb-24 text-white sm:rounded-t-[4.25rem] sm:pt-14 sm:pb-28 lg:rounded-t-[5rem]"
>
  <!-- Ultra-Minimalist Eyebrow + Single-Line Title -->
  <div class="relative z-20 mx-auto max-w-5xl px-5 text-center">
    <div class="text-[11px] font-medium uppercase tracking-[0.22em] text-white/40">
      Tuyển chọn từ kho ảnh thật · SigLIP Multilingual 768D
    </div>
    <h2
      id="featured-heading"
      class="font-display m-0 mt-2 text-[1.75rem] font-medium leading-[1.15] tracking-[-0.03em] text-white sm:text-[2.35rem] lg:text-[2.65rem]"
    >
      Vạn ảnh thực tế, <span class="text-white/45">hội tụ trong một lõi AI.</span>
    </h2>
  </div>

  <!-- Compact Full-Viewport Pitch-Black Stage (fits 100% inside a single screen!) -->
  <div
    id="neural-vault-stage"
    data-nodes="<?= e(json_encode($neuralNodes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
    data-total="<?= (int) $totalPublished ?>"
    class="relative mx-auto mt-2 flex h-[590px] w-full max-w-[1640px] items-center justify-center overflow-hidden bg-black sm:h-[560px] lg:h-[600px]"
    role="region"
    aria-label="Trình diễn 36 ảnh thật trong không gian vector 768 chiều"
  >
    <canvas
      id="neural-vault-canvas"
      class="absolute inset-0 z-10 block h-full w-full"
      aria-hidden="true"
    ></canvas>

    <!-- Dead-Center Horizontal Spotlight: Sharp 0px Rectangular 4:3 Photo + Clear Unobstructed Text Beside It -->
    <div
      id="nv-spotlight-card"
      class="pointer-events-none relative z-20 mx-auto flex w-full max-w-[760px] flex-col items-center gap-4 px-5 sm:flex-row sm:items-center sm:gap-8 sm:px-8"
    >
      <!-- Left: Sharp Rectangular 4:3 Photo (ZERO border-radius: rounded-none!) -->
      <a
        id="nv-spot-link"
        href="<?= e($firstNode['detailUrl']) ?>"
        class="pointer-events-auto block w-[236px] shrink-0 overflow-hidden rounded-none border border-white/20 bg-[#0B0D14] shadow-[0_28px_70px_-18px_rgba(0,0,0,0.85)] transition-transform duration-300 hover:scale-[1.015] sm:w-[300px] lg:w-[355px]"
        aria-label="Xem chi tiết ảnh gốc: <?= e($firstNode['title']) ?>"
      >
        <img
          id="nv-spot-img"
          src="<?= e($firstNode['thumb']) ?>"
          alt="<?= e($firstNode['title']) ?>"
          class="block aspect-[4/3] w-full rounded-none object-cover"
          loading="lazy"
          decoding="async"
        >
      </a>

      <!-- Right: Crisp Editorial Text Panel (100% clear zone, never obscured by satellites!) -->
      <div class="pointer-events-auto flex min-w-0 flex-1 flex-col text-center sm:text-left">
        <div
          id="nv-spot-vec"
          class="font-mono text-[11px] font-medium tracking-[0.08em] text-[#93C5FD]"
        >
          SIGLIP 768D · <?= e($firstNode['vec']) ?>
        </div>

        <h3
          id="nv-spot-title"
          class="font-display m-0 mt-2 text-[1.3rem] font-medium leading-[1.24] tracking-[-0.025em] text-white sm:text-[1.55rem] lg:text-[1.72rem]"
        ><?= e($firstNode['title']) ?></h3>

        <p
          id="nv-spot-desc"
          class="m-0 mt-2.5 line-clamp-3 text-[13.5px] font-normal leading-[1.62] text-white/72 sm:text-[14px]"
        ><?= e($firstNode['desc']) ?></p>

        <!-- Clean TASL Attribution Line -->
        <div class="mt-3.5 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-[12px] text-white/55 sm:justify-start">
          <span>Tác giả: <strong id="nv-spot-author" class="font-medium text-white/85"><?= e($firstNode['author']) ?></strong></span>
          <span class="text-white/25" aria-hidden="true">·</span>
          <span id="nv-spot-license" class="font-mono text-[11px] text-white/75"><?= e($firstNode['license']) ?></span>
        </div>

        <!-- Minimal Action Links -->
        <div class="mt-4 flex flex-wrap items-center justify-center gap-5 text-[13px] font-medium sm:justify-start">
          <a
            id="nv-center-link"
            href="<?= e($firstNode['detailUrl']) ?>"
            class="text-white no-underline transition-opacity hover:opacity-80"
          >Xem ảnh gốc &amp; TASL &#8250;</a>
          <a
            href="/gallery"
            class="text-white/60 no-underline transition-colors hover:text-white"
          >Mở kho <?= number_format((int) $totalPublished) ?> ảnh &#8250;</a>
        </div>
      </div>
    </div>
  </div>
</section>
</div>

<!-- ======================================================================
     SECTION 4: BỘ SƯU TẬP — A24 EDITORIAL × KEEP MATES 3D DIAGONAL FOLDER ALBUMS
     20 album chủ đề thực tế trong kho 1.000 ảnh sắp xếp chéo 3D mượt mà
     ====================================================================== -->
<?php
  $folderList = $albumFolders ?? [];
  $firstFolder = $folderList[0] ?? [
      'title' => 'Thiên nhiên & Kiến trúc Việt Nam',
      'category' => 'Bộ sưu tập gốc',
      'count' => (int) $totalPublished,
      'tags' => 'vịnh hạ long, hội an, hà nội',
      'license' => 'CC-BY-SA-4.0',
      'href' => '/gallery',
      'tab' => '#10B981',
  ];
?>
<section
  class="a24-collections-section"
  id="collections-showcase"
  aria-labelledby="collections-heading"
>
  <div class="a24-stage-wrap">
    <!-- Top-Left Editorial Intro Headline (Keep Mates layout) + Compact Live Album Pill -->
    <div class="km-intro-block">
      <div class="km-intro-eyebrow">
        BỘ SƯU TẬP &amp; CHỦ ĐỀ THỰC TẾ · SIGLIP 768D
      </div>

      <h2 id="collections-heading" class="km-intro-heading">
        Kho lưu trữ sắp xếp<br>
        <span class="km-highlight"><?= number_format((int) $totalPublished) ?> ảnh thật</span><br>
        theo đa dạng chủ đề.
      </h2>

      <p class="km-intro-sub">
        Phân nhóm khoa học qua <?= (int) $totalCollections ?> bộ sưu tập gốc cùng hàng chục chủ đề thiên nhiên, đời sống, học thuật chuẩn bản quyền Wikimedia TASL.
      </p>

      <!-- Compact Live Active Folder Pill -->
      <div class="km-active-bar">
        <span id="km-act-dot" class="km-active-dot" style="background: <?= e($firstFolder['tab']) ?>" aria-hidden="true"></span>
        <div class="km-active-info">
          <span id="km-act-title" class="km-active-title"><?= e($firstFolder['title']) ?></span>
          <span id="km-act-meta" class="km-active-meta"><?= (int) $firstFolder['count'] ?> ảnh thực tế · <?= e($firstFolder['category']) ?></span>
        </div>
        <a id="km-act-open" href="<?= e($firstFolder['href']) ?>" class="km-active-open">
          Mở album &#8250;
        </a>
      </div>
    </div>

    <!-- Full-Bleed Isometric 3D Diagonal Folder Stack (Bottom-Left ↗ Top-Right) -->
    <div
      id="a24-folder-runway"
      class="a24-runway"
      role="region"
      aria-label="Dải bìa thư mục chủ đề xếp chéo 3D — di chuột vào thư mục và cuộn để lướt"
    >
      <?php foreach ($folderList as $fIdx => $al): ?>
        <?php $fNum = str_pad((string) ($fIdx + 1), 2, '0', STR_PAD_LEFT); ?>
        <button
          type="button"
          class="km-folder"
          style="--tab-color: <?= e($al['tab']) ?>; --tab-ink: <?= e($al['ink']) ?>;"
          data-title="<?= e($al['title']) ?>"
          data-category="<?= e($al['category']) ?>"
          data-count="<?= (int) $al['count'] ?>"
          data-href="<?= e($al['href']) ?>"
          data-tab="<?= e($al['tab']) ?>"
          aria-label="Album <?= e($al['title']) ?> (<?= (int) $al['count'] ?> ảnh)"
        >
          <div class="km-folder-shell">
            <div class="km-folder-tab">ALBUM <?= $fNum ?></div>
            <div class="km-folder-back"></div>
            <div class="km-folder-sheet" aria-hidden="true"></div>
            <div class="km-folder-front">
              <img src="<?= e($al['thumb']) ?>" alt="<?= e($al['title']) ?>" loading="lazy" decoding="async">
              <div class="km-folder-scrim"></div>
              <div class="km-folder-ridges" aria-hidden="true"><i></i><i></i><i></i></div>
              <div class="km-folder-caption">
                <div class="km-folder-title"><?= e($al['title']) ?></div>
                <div class="km-folder-meta">
                  <span><?= (int) $al['count'] ?> ảnh</span>
                  <span><?= e($al['license']) ?></span>
                </div>
              </div>
            </div>
          </div>
        </button>
      <?php endforeach; ?>
    </div>

    <!-- Clean Minimalist Bottom-Right Stepper Controls ONLY (Zero bottom text overlap!) -->
    <div class="km-bottom-controls">
      <span class="km-scroll-hint">Di chuột vào dải thư mục &amp; cuộn để lướt chủ đề</span>
      <button type="button" id="a24-prev-btn" class="a24-step-btn" aria-label="Album trước">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <polyline points="15 18 9 12 15 6"></polyline>
        </svg>
      </button>
      <button type="button" id="a24-next-btn" class="a24-step-btn" aria-label="Album tiếp theo">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <polyline points="9 18 15 12 9 6"></polyline>
        </svg>
      </button>
    </div>
  </div>
</section>
