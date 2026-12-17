/* UI helper untuk portal dan halaman staf.
 *  1. Dialog konfirmasi: <form data-confirm="Pesan" [data-confirm-title] [data-confirm-label] [data-confirm-tone="danger"]>
 *  2. State loading tombol submit (tanpa `disabled`, agar name/value tombol tetap terkirim; hormati `data-no-loading`)
 *  3. Drawer mobile (.menu-toggle/.drawer-close) & sidebar collapse desktop ([data-sidebar-collapse] + localStorage)
 *  4. Dropdown profil topbar ([data-dropdown-toggle])
 *  5. Toggle visibilitas password ([data-pw-toggle])
 *  6. Scroll reveal ringan (.reveal via IntersectionObserver)
 *  7. Auth split-screen slider ([data-auth-slider] + history.pushState)
 *  8. Subtle 3D tilt/parallax ringan pada ilustrasi staf ([data-tilt-zone]) */
const PortalFeedback = (function () {
  const reduced = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

  function dismiss(element, done) {
    if (element.classList.contains('is-dismissing')) return;
    if (reduced()) { done(); return; }
    element.classList.add('is-dismissing');
    setTimeout(() => {
      done();
      element.classList.remove('is-dismissing');
    }, 180);
  }

  function swipe(element, close) {
    let start, moved = false;
    element.addEventListener('pointerdown', event => {
      if (event.pointerType !== 'touch' || event.target.closest('a,button,input')) return;
      start = { x: event.clientX, y: event.clientY, id: event.pointerId };
      moved = false;
      element.setPointerCapture(event.pointerId);
    });
    element.addEventListener('pointermove', event => {
      if (start?.id !== event.pointerId) return;
      const dx = event.clientX - start.x;
      const dy = event.clientY - start.y;
      moved ||= Math.abs(dx) > 12 && Math.abs(dx) > Math.abs(dy);
      if (moved && !reduced()) element.style.setProperty('--notify-drag', dx + 'px');
    });
    function end(event) {
      if (start?.id !== event.pointerId) return;
      if (event.type === 'pointerup' && moved && Math.abs(event.clientX - start.x) > 64) close();
      start = null;
      element.style.removeProperty('--notify-drag');
    }
    element.addEventListener('pointerup', end);
    element.addEventListener('pointercancel', end);
  }

  function toast(event) {
    let box = document.getElementById('portalToastBox');
    if (!box) {
      box = document.createElement('section');
      box.id = 'portalToastBox';
      box.setAttribute('aria-label', 'Pemberitahuan');
      box.setAttribute('aria-live', 'polite');
      document.body.appendChild(box);
    }
    const el = document.createElement('article');
    el.className = 'portal-toast';
    el.dataset.tone = event.level === 'warn' ? 'warn' : 'info';
    el.innerHTML = '<span class="portal-notify-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 7 3 9H3c0-2 3-2 3-9m4 12a2 2 0 0 0 4 0"/></svg></span><div class="portal-notify-copy"><strong></strong><p></p></div><a class="portal-toast-action" hidden>Lihat</a><button class="portal-toast-close" type="button" aria-label="Tutup pemberitahuan"><svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button><span class="portal-toast-progress" aria-hidden="true"></span>';
    el.querySelector('strong').textContent = event.title;
    el.querySelector('p').textContent = event.body || '';
    if (event.url) {
      const target = new URL(event.url, location.href);
      if (target.origin === location.origin && target.href !== location.href) {
        const action = el.querySelector('a');
        action.href = target.href;
        action.hidden = false;
        action.setAttribute('aria-label', 'Lihat: ' + event.title);
      }
    }
    const previousFocus = document.activeElement;
    const duration = event.level === 'warn' ? 10000 : 7500;
    let remaining = duration, timer, since, hovered = false, focused = false;
    el.style.setProperty('--notify-duration', duration + 'ms');
    function close() {
      clearTimeout(timer);
      const hadFocus = el.contains(document.activeElement);
      dismiss(el, () => {
        el.remove();
        if (hadFocus && document.activeElement === document.body && previousFocus?.isConnected) previousFocus.focus({ preventScroll: true });
      });
    }
    function updateTimer() {
      if (hovered || focused) {
        if (timer) remaining = Math.max(0, remaining - (performance.now() - since));
        clearTimeout(timer);
        timer = null;
      } else if (!timer) {
        since = performance.now();
        timer = setTimeout(close, remaining);
      }
      el.classList.toggle('is-paused', hovered || focused);
    }
    el.querySelector('button').addEventListener('click', close);
    el.addEventListener('pointerenter', event => { if (event.pointerType !== 'touch') { hovered = true; updateTimer(); } });
    el.addEventListener('pointerleave', () => { hovered = false; updateTimer(); });
    el.addEventListener('focusin', () => { focused = true; updateTimer(); });
    el.addEventListener('focusout', event => { focused = el.contains(event.relatedTarget); updateTimer(); });
    swipe(el, close);
    box.appendChild(el);
    if (box.children.length > 3) Array.from(box.children).find(item => !item.contains(document.activeElement))?.querySelector('button').click();
    updateTimer();
  }

  return { toast, swipe, dismiss };
})();

(function () {
  'use strict';

  document.documentElement.classList.add('js');

  const tips = document.querySelectorAll('[data-form-tip]');
  if (tips.length) {
    const channels = document.querySelectorAll('input[name="channel"]');
    function syncTips() {
      const selected = document.querySelector('input[name="channel"]:checked');
      tips.forEach(tip => { tip.hidden = tip.dataset.formTip !== selected?.value; });
    }
    channels.forEach(radio => radio.addEventListener('change', syncTips));
    window.addEventListener('pageshow', syncTips);
    syncTips();
  }

  document.querySelectorAll('[data-download-template]').forEach(link => {
    const label = link.querySelector('span');
    const original = label.textContent;
    label.setAttribute('aria-live', 'polite');
    let timer;
    link.addEventListener('click', () => {
      clearTimeout(timer);
      link.classList.add('download-started');
      label.textContent = 'Unduhan dimulai';
      timer = setTimeout(() => {
        link.classList.remove('download-started');
        label.textContent = original;
      }, 2500);
    });
  });

  const dock = document.querySelector('[data-portal-dock]');
  if (dock && window.matchMedia) {
    const tabs = Array.from(dock.querySelectorAll('[data-dock-tab]'));
    const currentIndex = tabs.findIndex(tab => tab.getAttribute('aria-current') === 'page');
    const compactLayout = window.matchMedia('(max-width: 1023.98px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const historyKey = 'antrian:portal-tab';
    let displayedIndex = currentIndex;
    let glideFrame = 0;

    function showTab(index, animate = false) {
      if (index < 0) return;
      dock.setAttribute('data-dock-enhanced', '');
      dock.style.setProperty('--dock-index', index);
      tabs.forEach((tab, i) => {
        tab.toggleAttribute('data-dock-selected', i === index);
        tab.toggleAttribute('data-dock-bounce', animate && i === index && i !== displayedIndex);
      });
      displayedIndex = index;
    }

    function restoreTab(animate) {
      let previous = -1;
      try {
        previous = tabs.findIndex(tab => tab.dataset.dockTab === sessionStorage.getItem(historyKey));
        if (currentIndex >= 0) sessionStorage.setItem(historyKey, tabs[currentIndex].dataset.dockTab);
      } catch (e) {}
      cancelAnimationFrame(glideFrame);
      dock.removeAttribute('data-dock-ready');
      if (currentIndex < 0) return;

      if (animate && compactLayout.matches && !reducedMotion.matches && previous >= 0 && previous !== currentIndex) {
        showTab(previous);
        glideFrame = requestAnimationFrame(() => {
          glideFrame = requestAnimationFrame(() => {
            dock.setAttribute('data-dock-ready', '');
            showTab(currentIndex, true);
          });
        });
      } else {
        showTab(currentIndex);
        dock.setAttribute('data-dock-ready', '');
      }
    }

    restoreTab(true);
    dock.addEventListener('click', function (event) {
      const index = tabs.indexOf(event.target.closest('[data-dock-tab]'));
      if (index < 0 || !compactLayout.matches || event.defaultPrevented || event.button !== 0 ||
          event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      cancelAnimationFrame(glideFrame);
      dock.setAttribute('data-dock-ready', '');
      showTab(index, !reducedMotion.matches);
    });
    window.addEventListener('pageshow', event => { if (event.persisted) restoreTab(false); });

    const viewport = window.visualViewport;
    const editable = 'textarea, [contenteditable="true"], input:not([type]), input:is([type="text"], [type="search"], [type="email"], [type="url"], [type="tel"], [type="number"], [type="password"])';
    let lastY = window.scrollY;
    let scrollFrame = 0;
    let idleTimer = 0;
    let keyboardOffset = 0;

    function expandDock() {
      clearTimeout(idleTimer);
      dock.classList.remove('is-compact');
    }

    function syncKeyboard() {
      const focused = document.activeElement;
      const editing = focused?.matches(editable);
      if (editing) expandDock();
      const viewportBottom = viewport ? viewport.height + viewport.offsetTop : window.innerHeight;
      const overlap = (editing || keyboardOffset > 0) && compactLayout.matches && viewport?.scale === 1
        ? Math.round(document.documentElement.clientHeight - viewportBottom) : 0;
      const nextOffset = overlap > 100 ? overlap : 0;
      if (nextOffset !== keyboardOffset) {
        keyboardOffset = nextOffset;
        document.documentElement.style.setProperty('--dock-keyboard-offset', keyboardOffset + 'px');
      }
      if (editing && compactLayout.matches && (!viewport || viewport.scale === 1)) {
        const input = focused.getBoundingClientRect();
        const covered = input.bottom - dock.getBoundingClientRect().top;
        if (covered > 0) window.scrollBy({ top: covered + 12, behavior: 'instant' });
      }
    }

    window.addEventListener('scroll', function () {
      if (scrollFrame) return;
      scrollFrame = requestAnimationFrame(() => {
        scrollFrame = 0;
        const y = Math.max(0, window.scrollY);
        const change = y - lastY;
        lastY = y;
        if (!compactLayout.matches || reducedMotion.matches || document.activeElement?.matches(editable) || y < 24 || change < -2) {
          expandDock();
        } else if (change > 2) {
          dock.classList.add('is-compact');
          clearTimeout(idleTimer);
          idleTimer = setTimeout(expandDock, 280);
        }
      });
    }, { passive: true });
    dock.addEventListener('focusin', expandDock);
    document.addEventListener('focusin', syncKeyboard);
    document.addEventListener('focusout', () => requestAnimationFrame(syncKeyboard));
    viewport?.addEventListener('resize', syncKeyboard, { passive: true });
    compactLayout.addEventListener?.('change', syncKeyboard);
  }

  // ---------- 1. Dialog konfirmasi ----------
  let dlg = null;
  function buildDialog() {
    dlg = document.createElement('dialog');
    dlg.className = 'modal';
    dlg.setAttribute('aria-labelledby', 'modalTitle');
    dlg.innerHTML =
      '<form method="dialog" class="modal-body">' +
        '<h2 id="modalTitle" class="modal-title"></h2>' +
        '<p class="modal-text"></p>' +
        '<div class="modal-actions">' +
          '<button type="submit" value="cancel" class="btn btn-ghost" autofocus>Batal</button>' +
          '<button type="submit" value="ok" class="btn btn-primary" data-ok></button>' +
        '</div>' +
      '</form>';
    document.body.appendChild(dlg);
  }

  function ask(opts) {
    if (!dlg) buildDialog();
    dlg.querySelector('.modal-title').textContent = opts.title;
    dlg.querySelector('.modal-text').textContent = opts.message;
    const ok = dlg.querySelector('[data-ok]');
    ok.textContent = opts.label;
    ok.className = 'btn ' + (opts.tone === 'danger' ? 'btn-danger' : 'btn-primary');
    return new Promise(function (resolve) {
      dlg.addEventListener('close', function onClose() {
        dlg.removeEventListener('close', onClose);
        resolve(dlg.returnValue === 'ok');
      });
      dlg.returnValue = 'cancel';
      dlg.showModal();
    });
  }

  // Fase capture: berjalan sebelum handler lain, dan bisa membatalkan submit sampai pengguna setuju.
  document.addEventListener('submit', function (e) {
    const form = e.target;
    const message = form.dataset && form.dataset.confirm;
    if (!message || form.dataset.confirmed === '1') return;

    if (typeof HTMLDialogElement === 'undefined') { // browser lama: tetap aman, pakai konfirmasi bawaan
      if (!window.confirm(message)) e.preventDefault();
      return;
    }
    e.preventDefault();
    const submitter = e.submitter || null;
    ask({
      title: form.dataset.confirmTitle || 'Konfirmasi',
      message: message,
      label: form.dataset.confirmLabel || 'Ya, lanjutkan',
      tone: form.dataset.confirmTone || 'primary',
    }).then(function (yes) {
      if (!yes) return;
      form.dataset.confirmed = '1';
      if (form.requestSubmit) form.requestSubmit(submitter); // membawa name/value tombol yang ditekan
      else form.submit();
    });
  }, true);

  // ---------- 2. State loading tombol ----------
  document.addEventListener('submit', function (e) {
    const b = e.submitter;
    if (e.defaultPrevented || !b || b.hasAttribute('data-no-loading')) return; // dibatalkan / unduh file -> tidak loading
    b.classList.add('is-loading');
    b.setAttribute('aria-busy', 'true');
  });
  window.addEventListener('pageshow', function (ev) { // kembali via tombol Back: bersihkan state
    if (!ev.persisted) return;
    document.querySelectorAll('.is-loading').forEach(function (b) { b.classList.remove('is-loading'); b.removeAttribute('aria-busy'); });
    document.querySelectorAll('form[data-confirmed]').forEach(function (f) { delete f.dataset.confirmed; });
  });

  // ---------- 3. Drawer mobile & sidebar collapse desktop ----------
  const menuToggle = document.querySelector('.menu-toggle');
  function syncDrawerAria() {
    if (menuToggle) menuToggle.setAttribute('aria-expanded', document.body.classList.contains('nav-open') ? 'true' : 'false');
  }
  if (menuToggle) {
    syncDrawerAria();
    new MutationObserver(syncDrawerAria).observe(document.body, { attributes: true, attributeFilter: ['class'] });
  }

  function closeDrawer(returnFocus) {
    if (!document.body.classList.contains('nav-open')) return;
    document.body.classList.remove('nav-open');
    if (returnFocus && menuToggle) menuToggle.focus();
  }

  const collapseBtn = document.querySelector('[data-sidebar-collapse]');
  function syncCollapseAria() {
    if (!collapseBtn) return;
    const collapsed = document.documentElement.classList.contains('sidebar-collapsed');
    collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    collapseBtn.setAttribute('aria-label', collapsed ? 'Perluas sidebar' : 'Ciutkan sidebar');
    collapseBtn.setAttribute('title', collapsed ? 'Perluas sidebar' : 'Ciutkan sidebar');
  }
  syncCollapseAria();

  // ---------- 4. Dropdown profil topbar ----------
  function closeDropdowns(except) {
    document.querySelectorAll('.dropdown-menu.is-open').forEach(function (menu) {
      if (except && menu === except) return;
      menu.classList.remove('is-open');
      const wrap = menu.closest('.dropdown');
      const btn = wrap && wrap.querySelector('[data-dropdown-toggle]');
      if (btn) btn.setAttribute('aria-expanded', 'false');
    });
  }

  // Delegasi klik terpusat untuk kontrol UI
  document.addEventListener('click', function (e) {
    // Tutup drawer mobile via tombol X
    if (e.target.closest('.drawer-close')) {
      closeDrawer(true);
      return;
    }

    // Collapse/expand sidebar desktop + simpan state aman
    const cBtn = e.target.closest('[data-sidebar-collapse]');
    if (cBtn) {
      const collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
      try { localStorage.setItem('antrian:sidebar', collapsed ? 'collapsed' : 'expanded'); } catch (err) {}
      syncCollapseAria();
      return;
    }

    // Toggle dropdown menu
    const ddBtn = e.target.closest('[data-dropdown-toggle]');
    if (ddBtn) {
      const wrap = ddBtn.closest('.dropdown');
      const menu = wrap && wrap.querySelector('.dropdown-menu');
      if (!menu) return;
      const willOpen = !menu.classList.contains('is-open');
      closeDropdowns(menu);
      menu.classList.toggle('is-open', willOpen);
      ddBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      return;
    }
    if (!e.target.closest('.dropdown')) closeDropdowns();

    // ---------- 5. Toggle visibilitas password ----------
    const pwBtn = e.target.closest('[data-pw-toggle]');
    if (pwBtn) {
      const wrap = pwBtn.closest('.input-wrap');
      const input = wrap && wrap.querySelector('input');
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      pwBtn.classList.toggle('is-shown', show);
      pwBtn.setAttribute('aria-pressed', show ? 'true' : 'false');
      pwBtn.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
    }
  });

  // Escape menutup dropdown atau drawer mobile
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    const openMenu = document.querySelector('.dropdown-menu.is-open');
    if (openMenu) {
      const trigger = openMenu.closest('.dropdown') && openMenu.closest('.dropdown').querySelector('[data-dropdown-toggle]');
      closeDropdowns();
      if (trigger) trigger.focus();
      return;
    }
    closeDrawer(true);
  });

  // ---------- 6. Scroll reveal ringan ----------
  const reveals = document.querySelectorAll('.reveal');
  if (reveals.length) {
    const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced || !('IntersectionObserver' in window)) {
      reveals.forEach(function (el) { el.classList.add('is-visible'); });
    } else {
      const io = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (!entry.isIntersecting) return;
          entry.target.classList.add('is-visible');
          io.unobserve(entry.target);
        });
      }, { threshold: 0.12 });
      reveals.forEach(function (el) { io.observe(el); });
    }
  }

  // ---------- 7. Auth split-screen slider (Login <-> Register + URL sync) ----------
  const authSlider = document.querySelector('[data-auth-slider]');
  if (authSlider) {
    const panes = {
      login: authSlider.querySelector('[data-auth-pane="login"]'),
      register: authSlider.querySelector('[data-auth-pane="register"]'),
    };
    const copySlots = {
      login: authSlider.querySelector('.auth-copy-slot--login'),
      register: authSlider.querySelector('.auth-copy-slot--register'),
    };
    const modeTabs = authSlider.querySelectorAll('.auth-mode-tab[data-auth-switch]');
    const originalType = authSlider.dataset.type;
    function authUrl(mode) {
      return mode + '.php' + (authSlider.dataset.type === 'pegawai' ? '?type=pegawai' : '');
    }

    function setAccountType(type) {
      authSlider.dataset.type = type;
      authSlider.querySelectorAll('[data-auth-type]').forEach(link => {
        if (link.dataset.authType === type) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
      });
      authSlider.querySelectorAll('form[data-account]').forEach(form => {
        form.hidden = form.dataset.account !== type;
      });
      authSlider.querySelectorAll('[data-employee-note]').forEach(note => note.hidden = type !== 'pegawai');
      authSlider.querySelectorAll('.auth-alert').forEach(alert => alert.hidden = type !== originalType);
      authSlider.querySelectorAll('[data-auth-switch]').forEach(link => link.href = authUrl(link.dataset.authSwitch));
    }

    function formatNpwp(input) {
      const raw = input.value;
      const digits = raw.replace(/\D/g, '');
      if (/[^0-9.\s-]/.test(raw) || digits.length > 16) return;
      const before = raw.slice(0, input.selectionStart).replace(/\D/g, '').length;
      const separators = digits.length === 16 ? {4: ' ', 8: ' ', 12: ' '}
        : {2: '.', 5: '.', 8: '.', 9: '-', 12: '.'};
      const formatted = digits.replace(/\d/g, (digit, index) => (separators[index] || '') + digit);
      if (formatted === raw) return;
      input.value = formatted;
      let cursor = 0, count = 0;
      while (cursor < formatted.length && count < before) {
        if (/\d/.test(formatted[cursor++])) count++;
      }
      input.setSelectionRange(cursor, cursor);
    }

    authSlider.querySelectorAll('.employee-form [name="npwp"]').forEach(input => {
      formatNpwp(input);
      input.addEventListener('input', event => {
        if (!event.isComposing) formatNpwp(input);
      });
    });
    const reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let pullTimer = null;

    function triggerLiquidPull(toRegister) {
      if (reducedMotion) return;
      if (pullTimer) {
        window.clearTimeout(pullTimer);
        pullTimer = null;
      }
      authSlider.classList.remove('is-pulling-right', 'is-pulling-left');
      // Reflow singkat agar animasi liquid suction bisa langsung diulang saat klik cepat beruntun
      void authSlider.offsetWidth;
      authSlider.classList.add(toRegister ? 'is-pulling-right' : 'is-pulling-left');
      pullTimer = window.setTimeout(function () {
        authSlider.classList.remove('is-pulling-right', 'is-pulling-left');
        pullTimer = null;
      }, 780);
    }

    function setAuthMode(mode, opts) {
      const target = mode === 'register' ? 'register' : 'login';
      const isReg = target === 'register';
      const current = authSlider.dataset.mode;
      const changed = current !== target;
      const push = opts && opts.push;
      const focusInput = opts && opts.focus;

      if (changed) triggerLiquidPull(isReg);

      authSlider.dataset.mode = target;
      authSlider.classList.toggle('is-register', isReg);
      document.title = (isReg ? 'Daftar' : 'Masuk') + ' - Pelayanan Pajak';

      ['login', 'register'].forEach(function (key) {
        const active = key === target;
        const pane = panes[key];
        if (pane) {
          pane.classList.toggle('is-active', active);
          pane.setAttribute('aria-hidden', active ? 'false' : 'true');
          if (active) pane.removeAttribute('inert');
          else pane.setAttribute('inert', '');
        }
        const slot = copySlots[key];
        if (slot) {
          slot.setAttribute('aria-hidden', active ? 'false' : 'true');
          slot.querySelectorAll('a, button').forEach(function (el) {
            if (active) el.removeAttribute('tabindex');
            else el.setAttribute('tabindex', '-1');
          });
        }
      });

      modeTabs.forEach(function (tab) {
        const active = tab.dataset.authSwitch === target;
        tab.classList.toggle('is-active', active);
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
      });

      if (push && changed && window.history && window.history.pushState) {
        const nextUrl = authUrl(target);
        window.history.pushState({ authMode: target }, '', nextUrl);
      }

      if (focusInput && panes[target]) {
        const firstField = panes[target].querySelector('form:not([hidden]) input:not([type="hidden"]):not([hidden])');
        if (firstField) {
          window.setTimeout(function () {
            if (!firstField.form.hidden && panes[target].classList.contains('is-active')) firstField.focus({ preventScroll: true });
          }, reducedMotion ? 0 : 420);
        }
      }
    }

    // Pastikan state history awal tercatat agar tombol Back browser berjalan mulus
    if (window.history && window.history.replaceState) {
      const initMode = authSlider.classList.contains('is-register') ? 'register' : 'login';
      window.history.replaceState({ authMode: initMode }, '', window.location.href);
    }

    authSlider.addEventListener('click', function (e) {
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
      const typeLink = e.target.closest('[data-auth-type]');
      if (typeLink) {
        e.preventDefault();
        if (typeLink.dataset.authType !== authSlider.dataset.type) {
          setAccountType(typeLink.dataset.authType);
          const mode = authSlider.dataset.mode;
          window.history.pushState({ authMode: mode }, '', authUrl(mode));
        }
        return;
      }
      const trigger = e.target.closest('[data-auth-switch]');
      if (!trigger) return;
      e.preventDefault();
      setAuthMode(trigger.dataset.authSwitch, { push: true, focus: true });
    });

    window.addEventListener('popstate', function (e) {
      setAccountType(new URLSearchParams(location.search).get('type') === 'pegawai' ? 'pegawai' : 'perorangan');
      const stateMode = e.state && e.state.authMode;
      const pathMode = /register\.php$/i.test(window.location.pathname) ? 'register' : 'login';
      setAuthMode(stateMode || pathMode, { push: false, focus: false });
    });
  }

  // ---------- 8. Subtle 3D tilt/parallax pada gambar 3D halaman staf ----------
  const tiltZones = document.querySelectorAll('[data-tilt-zone]');
  if (tiltZones.length) {
    const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!reduced) {
      tiltZones.forEach(function (zone) {
        const target = zone.querySelector('[data-tilt-target]');
        if (!target) return;
        let rafId = null;
        let nextX = 0;
        let nextY = 0;

        function applyTilt() {
          rafId = null;
          const rotY = nextX * 5;
          const rotX = -nextY * 4.5;
          const moveX = nextX * 8;
          const moveY = nextY * 6;
          target.style.transform =
            'perspective(900px) rotateX(' + rotX.toFixed(2) + 'deg) rotateY(' + rotY.toFixed(2) + 'deg) translate3d(' + moveX.toFixed(1) + 'px, ' + moveY.toFixed(1) + 'px, 0)';
        }

        zone.addEventListener('pointermove', function (e) {
          if (e.pointerType && e.pointerType !== 'mouse') return;
          const rect = zone.getBoundingClientRect();
          if (!rect.width || !rect.height) return;
          nextX = Math.max(-1, Math.min(1, ((e.clientX - rect.left) / rect.width) * 2 - 1));
          nextY = Math.max(-1, Math.min(1, ((e.clientY - rect.top) / rect.height) * 2 - 1));
          target.classList.add('is-tilting');
          if (!rafId) rafId = window.requestAnimationFrame(applyTilt);
        }, { passive: true });

        function resetTilt() {
          if (rafId) { window.cancelAnimationFrame(rafId); rafId = null; }
          target.classList.remove('is-tilting');
          target.style.transform = '';
        }

        zone.addEventListener('pointerleave', resetTilt, { passive: true });
        window.addEventListener('pagehide', resetTilt, { once: true });
      });
    }
  }
})();
