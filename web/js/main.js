/**
 * OptikAnaliz Tanıtım Web Sitesi — İnteraktif Modüller
 * Klasik script (IIFE) olarak yazılmıştır: hem file:// (çift tıkla aç)
 * hem de http:// / https:// sunucularda CORS hatası olmadan çalışır.
 */
(function () {
  'use strict';

  var isLocalPreview =
    window.location.protocol === 'file:' ||
    /^(localhost|127\.0\.0\.1|192\.168\.)/i.test(window.location.hostname || '');

  var SITE_CONFIG = {
    // Kendi YouTube tanıtım videonuzun ID'sini buraya yazın (Örn: https://youtu.be/VIDEO_ID)
    youtubeVideoId: 'dQw4w9WgXcQ',
    // Yerelde localhost:5173, sunucuda otomatik https://<alanadi>/app/login olarak çalışır
    demoAppUrl: isLocalPreview
      ? 'http://localhost:5173/login'
      : window.location.origin + '/app/login',
    // Yerelde 127.0.0.1:8000, sunucuda otomatik https://<alanadi>/api/v1/public/pricing olarak çalışır
    pricingApiUrl: isLocalPreview
      ? 'http://127.0.0.1:8000/api/v1/public/pricing'
      : window.location.origin + '/api/v1/public/pricing',
    // Varsayılan (çevrimdışı / file://) yıllık 100 öğrenci ücreti (TL)
    pricePer100Yearly: 2000,
    // İletişim & WhatsApp numarası
    contactPhone: '0 850 303 86 34',
    whatsappNumber: '908503038634',
    contactEmail: 'info@optikanaliz.com',
  };

  var SCREENSHOTS = [
    {
      num: '01',
      src: 'assets/screenshots/01-dashboard.svg',
      title: 'Yönetim Paneli & Kurumsal Özet',
      tag: 'DASHBOARD · 50 ÖĞRENCİ / 4 ŞUBE',
      description:
        'Kurum genelindeki tüm öğrenci, öğretmen ve deneme sınavı gelişim eğrilerini tek ekrandan takip edin.',
    },
    {
      num: '02',
      src: 'assets/screenshots/02-omr-tarama.svg',
      title: 'Tarayıcı İçi OMR Optik Okuma Sihirbazı',
      tag: 'OPENCV WASM · %99,4 DOĞRULUK',
      description:
        '4 köşe projektif homografi ile toplu PDF veya kamera üzerinden saniyeler içinde optik form okuyun, şüpheli şıkları tek tıkla düzeltin.',
    },
    {
      num: '03',
      src: 'assets/screenshots/03-sinif-psikometri.svg',
      title: 'Sınıf & Psikometrik Analiz (KR-20 / SEM)',
      tag: 'PSİKOMETRİ · HİSTOGRAM',
      description:
        'Kuder-Richardson 20 güvenirlik katsayısı, standart ölçme hatası (SEM), 10 dilimli puan histogramı ve şube karşılaştırma tablosu.',
    },
    {
      num: '04',
      src: 'assets/screenshots/04-soru-analizi.svg',
      title: 'Soru & Madde Analizi (p, D, r_pb)',
      tag: 'MADDE ANALİZİ · ÇELDİRİCİ',
      description:
        'Her soru için madde güçlüğü (p), ayırt edicilik (D / r_pb), A-E şık dağılımı, MEB/ÖSYM kazanım eşleştirmesi ve hatalı anahtar tespiti.',
    },
    {
      num: '05',
      src: 'assets/screenshots/05-ogrenci-karne.svg',
      title: 'Öğrenci Gelişim Karnesi & Veli Portalı',
      tag: 'KARNE · QR PDF · HEDEF TAKİBİ',
      description:
        'Denemeler arası net yükseliş grafiği, güçlü ve geliştirilmesi gereken kazanım listesi, hedef puan takibi ve QR doğrulamalı PDF karne.',
    },
    {
      num: '06',
      src: 'assets/screenshots/06-sablon-sms.svg',
      title: 'Optik Form Şablonları & KVKK SMS Merkezi',
      tag: 'LGS · TYT · AYT · KPSS · SMS',
      description:
        'Resmi sınavlara uyumlu kişiselleştirilmiş optik baskı şablonları ve Netgsm, İleti Merkezi, VatanSMS, Verimor ile KVKK uyumlu kısa linkli SMS.',
    },
  ];

  var pricingState = {
    unitPrice: SITE_CONFIG.pricePer100Yearly,
    whatsappPhone: SITE_CONFIG.contactPhone,
    whatsappNumber: SITE_CONFIG.whatsappNumber,
    selectedStudents: 300,
  };

  function safeStorageGet(key) {
    try {
      return window.localStorage.getItem(key);
    } catch (e) {
      return null;
    }
  }

  function safeStorageSet(key, value) {
    try {
      window.localStorage.setItem(key, value);
    } catch (e) {
      // file:// gizlilik modunda sessizce devam et
    }
  }

  function formatTL(amount) {
    try {
      return new Intl.NumberFormat('tr-TR', {
        minimumFractionDigits: amount % 1 === 0 ? 0 : 2,
        maximumFractionDigits: 2,
      }).format(amount);
    } catch (e) {
      return String(amount);
    }
  }

  function buildWhatsappUrl(message) {
    return (
      'https://wa.me/' +
      encodeURIComponent(pricingState.whatsappNumber) +
      '?text=' +
      encodeURIComponent(message)
    );
  }

  function buildPackageWhatsappMessage(students) {
    var units = Math.max(1, Math.round(students / 100));
    var total = units * pricingState.unitPrice;
    return (
      'Merhaba, OptikAnaliz yıllık ' +
      formatTL(students) +
      ' öğrenci (' +
      units +
      ' × 100 öğrencilik paket · Toplam ' +
      formatTL(total) +
      ' TL/Yıl) paketini satın almak ve bilgi almak istiyorum.'
    );
  }

  /* ------------------------------------------------------------------------
     1. Açık / Koyu Tema Geçişi (file:// ve http:// tam uyumlu)
     ------------------------------------------------------------------------ */
  function initTheme() {
    var root = document.documentElement;
    var toggleBtn = document.getElementById('theme-toggle');
    var saved = safeStorageGet('oa_site_theme');
    var initial = saved === 'dark' || saved === 'light' ? saved : 'light';

    function applyTheme(theme) {
      root.setAttribute('data-theme', theme);
      if (!toggleBtn) return;
      var isDark = theme === 'dark';
      var sun = toggleBtn.querySelector('.icon-sun');
      var moon = toggleBtn.querySelector('.icon-moon');
      var label = toggleBtn.querySelector('.theme-label');

      if (sun) sun.hidden = !isDark;
      if (moon) moon.hidden = isDark;
      if (label) label.textContent = isDark ? 'Açık Tema' : 'Koyu Tema';
      toggleBtn.setAttribute('aria-pressed', String(isDark));
      toggleBtn.setAttribute('aria-label', isDark ? 'Açık temaya geç' : 'Koyu temaya geç');
      toggleBtn.setAttribute('title', isDark ? 'Açık temaya geç' : 'Koyu temaya geç');
    }

    applyTheme(initial);

    if (toggleBtn) {
      toggleBtn.addEventListener('click', function () {
        var current = root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
        var next = current === 'dark' ? 'light' : 'dark';
        safeStorageSet('oa_site_theme', next);
        applyTheme(next);
      });
    }
  }

  /* ------------------------------------------------------------------------
     2. Mobil Menü Çekmecesi
     ------------------------------------------------------------------------ */
  function initMobileNav() {
    var btn = document.getElementById('mobile-menu-btn');
    var drawer = document.getElementById('mobile-drawer');
    if (!btn || !drawer) return;

    function setOpen(open) {
      drawer.classList.toggle('is-open', open);
      btn.setAttribute('aria-expanded', String(open));
    }

    btn.addEventListener('click', function () {
      setOpen(!drawer.classList.contains('is-open'));
    });

    drawer.querySelectorAll('a').forEach(function (a) {
      a.addEventListener('click', function () {
        setOpen(false);
      });
    });
  }

  /* ------------------------------------------------------------------------
     3. Linkler ve WhatsApp Numarası Senkronizasyonu
     ------------------------------------------------------------------------ */
  function hydrateLinks() {
    document.querySelectorAll('[data-demo-link]').forEach(function (el) {
      el.setAttribute('href', SITE_CONFIG.demoAppUrl);
    });

    var generalWa = buildWhatsappUrl(
      'Merhaba, OptikAnaliz yıllık 100 öğrencilik paketler hakkında bilgi almak istiyorum.'
    );
    document.querySelectorAll('[data-whatsapp-link]').forEach(function (el) {
      el.setAttribute('href', generalWa);
    });

    document.querySelectorAll('[data-phone-display]').forEach(function (el) {
      el.textContent = pricingState.whatsappPhone;
    });
  }

  /* ------------------------------------------------------------------------
     4. Yıllık 100 Öğrencilik Paket Hesaplayıcı + Hazır Kartlar + Canlı API Sync
     ------------------------------------------------------------------------ */
  function renderAllPricing() {
    var unit = pricingState.unitPrice;
    var students = pricingState.selectedStudents;
    var units = Math.max(1, Math.round(students / 100));
    var total = units * unit;

    // Unit rate tags across page
    document.querySelectorAll('[data-unit-rate]').forEach(function (el) {
      el.textContent = formatTL(unit) + ' TL';
    });

    // Calculator readout
    var studentsEl = document.getElementById('calc-students-val');
    var unitsEl = document.getElementById('calc-units-val');
    var totalEl = document.getElementById('calc-total-price');
    var breakdownEl = document.getElementById('calc-breakdown');
    var sliderEl = document.getElementById('calc-slider');
    var minusBtn = document.getElementById('calc-minus');
    var plusBtn = document.getElementById('calc-plus');
    var calcWaBtn = document.getElementById('calc-whatsapp-btn');

    if (studentsEl) studentsEl.textContent = formatTL(students) + ' Öğrenci';
    if (unitsEl) unitsEl.textContent = units + " × 100'lük Paket";
    if (totalEl) totalEl.textContent = '₺' + formatTL(total);
    if (breakdownEl) {
      breakdownEl.textContent =
        units + ' paket × ' + formatTL(unit) + ' TL = ' + formatTL(total) + ' TL / Yıllık Kullanım';
    }
    if (sliderEl) sliderEl.value = String(students);
    if (minusBtn) minusBtn.disabled = students <= 100;
    if (plusBtn) plusBtn.disabled = students >= 2000;
    if (calcWaBtn) {
      calcWaBtn.setAttribute('href', buildWhatsappUrl(buildPackageWhatsappMessage(students)));
    }

    // Fixed annual 100-student package cards
    document.querySelectorAll('[data-package-students]').forEach(function (card) {
      var pkgStudents = Number(card.getAttribute('data-package-students')) || 100;
      var pkgUnits = Math.max(1, Math.round(pkgStudents / 100));
      var pkgTotal = pkgUnits * unit;

      var valEl = card.querySelector('[data-package-price]');
      var noteEl = card.querySelector('[data-package-note]');
      var waEl = card.querySelector('[data-package-wa]');

      if (valEl) valEl.textContent = '₺' + formatTL(pkgTotal);
      if (noteEl) {
        noteEl.textContent = pkgUnits + " × 100 öğrenci (" + formatTL(unit) + ' TL / 100 öğr.) · Yıllık';
      }
      if (waEl) {
        waEl.setAttribute('href', buildWhatsappUrl(buildPackageWhatsappMessage(pkgStudents)));
      }
    });

    hydrateLinks();
  }

  function initPricingCalculator() {
    var slider = document.getElementById('calc-slider');
    var minusBtn = document.getElementById('calc-minus');
    var plusBtn = document.getElementById('calc-plus');

    function setStudents(val) {
      var clamped = Math.max(100, Math.min(2000, Math.round(val / 100) * 100));
      pricingState.selectedStudents = clamped;
      renderAllPricing();
    }

    if (slider) {
      slider.addEventListener('input', function () {
        setStudents(Number(slider.value) || 100);
      });
    }
    if (minusBtn) {
      minusBtn.addEventListener('click', function () {
        setStudents(pricingState.selectedStudents - 100);
      });
    }
    if (plusBtn) {
      plusBtn.addEventListener('click', function () {
        setStudents(pricingState.selectedStudents + 100);
      });
    }

    renderAllPricing();

    // Live sync with Super Admin pricing setting (fails silently if offline or file://)
    if (typeof window.fetch === 'function' && SITE_CONFIG.pricingApiUrl) {
      try {
        window
          .fetch(SITE_CONFIG.pricingApiUrl, { mode: 'cors' })
          .then(function (res) {
            if (!res.ok) return null;
            return res.json();
          })
          .then(function (json) {
            if (!json || !json.success || !json.data) return;
            var d = json.data;
            if (typeof d.price_per_100_students_yearly === 'number' && d.price_per_100_students_yearly >= 100) {
              pricingState.unitPrice = d.price_per_100_students_yearly;
            }
            if (d.whatsapp_phone) pricingState.whatsappPhone = String(d.whatsapp_phone);
            if (d.whatsapp_number) pricingState.whatsappNumber = String(d.whatsapp_number);
            renderAllPricing();
          })
          .catch(function () {
            // Fallback default 2000 TL / 0 850 303 86 34 stays active
          });
      } catch (e) {
        // ignore
      }
    }
  }

  /* ------------------------------------------------------------------------
     5. Hero İnteraktif Mini Optik Baloncuk Önizlemesi
     ------------------------------------------------------------------------ */
  function initHeroOpticalToy() {
    var strip = document.getElementById('hero-bubble-strip');
    var readout = document.getElementById('hero-bubble-readout');
    if (!strip || !readout) return;

    var buttons = Array.prototype.slice.call(strip.querySelectorAll('.bubble-opt'));
    buttons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        buttons.forEach(function (b) {
          b.classList.remove('is-marked');
          b.setAttribute('aria-pressed', 'false');
        });
        btn.classList.add('is-marked');
        btn.setAttribute('aria-pressed', 'true');
        var opt = btn.getAttribute('data-opt') || 'C';
        readout.textContent =
          opt === 'C'
            ? 'Soru 24 → C okundu (%99,4 güven · Doğru)'
            : 'Soru 24 → ' + opt + ' okundu (%98,9 güven · Çeldirici)';
      });
    });
  }

  /* ------------------------------------------------------------------------
     6. Kullanıcı Rol Sekmeleri
     ------------------------------------------------------------------------ */
  function initRoleTabs() {
    var tabs = Array.prototype.slice.call(document.querySelectorAll('[role="tab"][data-role-tab]'));
    var panels = Array.prototype.slice.call(document.querySelectorAll('[role="tabpanel"][data-role-panel]'));
    if (!tabs.length) return;

    function activate(key) {
      tabs.forEach(function (t) {
        t.setAttribute('aria-selected', String(t.getAttribute('data-role-tab') === key));
      });
      panels.forEach(function (p) {
        p.hidden = p.getAttribute('data-role-panel') !== key;
      });
    }

    tabs.forEach(function (t) {
      t.addEventListener('click', function () {
        activate(t.getAttribute('data-role-tab'));
      });
    });
  }

  /* ------------------------------------------------------------------------
     7. Etkileşimli Ekran Görüntüsü Sahnesi & Native <dialog> Lightbox
     ------------------------------------------------------------------------ */
  function initScreenshotStage() {
    var stageItems = Array.prototype.slice.call(document.querySelectorAll('[data-stage-index]'));
    var stageImg = document.getElementById('stage-img');
    var stageMeta = document.getElementById('stage-meta');
    var stageCaption = document.getElementById('stage-caption');
    var stageOpenBtn = document.getElementById('stage-open-lightbox');
    var stageZoomBtn = document.getElementById('stage-zoom-btn');

    var lightbox = document.getElementById('lightbox-dialog');
    var lbTitle = document.getElementById('lightbox-title');
    var lbImg = document.getElementById('lightbox-img');
    var lbCaption = document.getElementById('lightbox-caption');
    var lbCounter = document.getElementById('lightbox-counter');
    var lbPrev = document.getElementById('lightbox-prev');
    var lbNext = document.getElementById('lightbox-next');

    var activeIdx = 0;

    function renderStage(idx) {
      activeIdx = (idx + SCREENSHOTS.length) % SCREENSHOTS.length;
      var item = SCREENSHOTS[activeIdx];
      stageItems.forEach(function (btn, i) {
        btn.classList.toggle('is-active', i === activeIdx);
        btn.setAttribute('aria-current', i === activeIdx ? 'true' : 'false');
      });
      if (stageImg) {
        stageImg.src = item.src;
        stageImg.alt = item.title;
      }
      if (stageMeta) stageMeta.textContent = item.num + ' / ' + item.tag;
      if (stageCaption) stageCaption.textContent = item.description;
    }

    function renderLightbox(idx) {
      activeIdx = (idx + SCREENSHOTS.length) % SCREENSHOTS.length;
      var item = SCREENSHOTS[activeIdx];
      if (lbTitle) lbTitle.textContent = item.num + ' — ' + item.title;
      if (lbImg) {
        lbImg.src = item.src;
        lbImg.alt = item.title;
      }
      if (lbCaption) lbCaption.textContent = item.description;
      if (lbCounter) lbCounter.textContent = activeIdx + 1 + ' / ' + SCREENSHOTS.length;
    }

    function openLightboxAt(idx) {
      if (!lightbox) return;
      renderLightbox(idx);
      lightbox.showModal();
    }

    stageItems.forEach(function (btn) {
      btn.addEventListener('click', function () {
        renderStage(Number(btn.getAttribute('data-stage-index')) || 0);
      });
    });

    if (stageOpenBtn) stageOpenBtn.addEventListener('click', function () { openLightboxAt(activeIdx); });
    if (stageZoomBtn) stageZoomBtn.addEventListener('click', function () { openLightboxAt(activeIdx); });

    document.querySelectorAll('[data-open-shot]').forEach(function (el) {
      el.addEventListener('click', function () {
        openLightboxAt(Number(el.getAttribute('data-open-shot')) || 0);
      });
    });

    if (lbPrev) lbPrev.addEventListener('click', function () { renderLightbox(activeIdx - 1); });
    if (lbNext) lbNext.addEventListener('click', function () { renderLightbox(activeIdx + 1); });

    if (lightbox) {
      lightbox.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowLeft') renderLightbox(activeIdx - 1);
        if (e.key === 'ArrowRight') renderLightbox(activeIdx + 1);
      });
      lightbox.addEventListener('close', function () {
        lightbox.returnValue = '';
      });
    }

    renderStage(0);
  }

  /* ------------------------------------------------------------------------
     8. YouTube Tanıtım Videosu
     ------------------------------------------------------------------------ */
  function initVideoPlayer() {
    var stage = document.getElementById('video-stage');
    var playBtn = document.getElementById('video-play-btn');
    var chapterBtns = Array.prototype.slice.call(document.querySelectorAll('[data-video-start]'));
    if (!stage || !playBtn) return;

    function loadYouTube(startSeconds) {
      var iframe = document.createElement('iframe');
      iframe.src =
        'https://www.youtube-nocookie.com/embed/' +
        encodeURIComponent(SITE_CONFIG.youtubeVideoId) +
        '?autoplay=1&rel=0&modestbranding=1&hl=tr&start=' +
        encodeURIComponent(String(startSeconds || 0));
      iframe.title = 'OptikAnaliz Ürün Tanıtım Videosu';
      iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
      iframe.allowFullscreen = true;
      stage.innerHTML = '';
      stage.appendChild(iframe);
    }

    playBtn.addEventListener('click', function () { loadYouTube(0); });

    chapterBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        chapterBtns.forEach(function (b) { b.classList.remove('is-active'); });
        btn.classList.add('is-active');
        loadYouTube(Number(btn.getAttribute('data-video-start')) || 0);
        stage.scrollIntoView({ behavior: 'smooth', block: 'center' });
      });
    });
  }

  /* ------------------------------------------------------------------------
     9. İletişim Formu (WhatsApp'a Yönlendirmeli)
     ------------------------------------------------------------------------ */
  function initContactForm() {
    var contactForm = document.getElementById('contact-form');
    var contactFeedback = document.getElementById('contact-feedback');
    if (!contactForm) return;

    contactForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var name = (document.getElementById('c-name') || {}).value || '';
      var school = (document.getElementById('c-school') || {}).value || '';
      var pkg = Number((document.getElementById('c-students') || {}).value) || 100;
      var note = (document.getElementById('c-message') || {}).value || '';

      var units = Math.max(1, Math.round(pkg / 100));
      var total = units * pricingState.unitPrice;
      var msg =
        'Merhaba, ben ' +
        name +
        ' (' +
        school +
        '). OptikAnaliz yıllık ' +
        formatTL(pkg) +
        ' öğrenci paketi (' +
        formatTL(total) +
        ' TL/Yıl) hakkında bilgi almak istiyorum.' +
        (note.trim() ? ' Not: ' + note.trim() : '');

      var waUrl = buildWhatsappUrl(msg);
      if (contactFeedback) {
        contactFeedback.hidden = false;
        contactFeedback.textContent =
          'WhatsApp mesajınız hazırlandı (' + pricingState.whatsappPhone + '). Yeni sekmede açılıyor...';
      }
      window.open(waUrl, '_blank', 'noopener');
    });
  }

  /* ------------------------------------------------------------------------
     10. Safari için <dialog closedby="any"> Light-Dismiss Desteği
     ------------------------------------------------------------------------ */
  function initDialogLightDismissFallback() {
    if (typeof HTMLDialogElement === 'undefined' || 'closedBy' in HTMLDialogElement.prototype) return;

    function isOutside(e, dialog) {
      var r = dialog.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    }

    document.querySelectorAll('dialog[closedby="any"]').forEach(function (dialog) {
      var pressedOutside = false;
      dialog.addEventListener('pointerdown', function (e) {
        pressedOutside = isOutside(e, dialog);
      });
      dialog.addEventListener('pointerup', function (e) {
        if (pressedOutside && isOutside(e, dialog)) dialog.close();
      });
    });
  }

  function boot() {
    initTheme();
    initMobileNav();
    initPricingCalculator();
    initHeroOpticalToy();
    initRoleTabs();
    initScreenshotStage();
    initVideoPlayer();
    initContactForm();
    initDialogLightDismissFallback();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
