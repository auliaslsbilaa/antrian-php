/* Modular Vanilla JS DataTable untuk antrian-php (presentasi saja; tanpa jQuery).
 * Aktif otomatis pada <table data-table="true"> dengan fitur:
 *  - Sorting cerdas ASC/DESC (teks, angka/nominal, nomor antrian, tanggal/waktu, durasi)
 *  - Entries per page: 5, 10, 25, 50, 100 (default 10)
 *  - Quick search non-destruktif (tidak bentrok dengan form filter PHP)
 *  - Pagination modern (First, Prev, angka + elipsis, Next, Last) + info rentang
 *  - Jump to Page (input angka + Go / Enter + auto-clamp)
 *  - Aman untuk form aksi di dalam sel (DOM <tr> asli dipertahankan) & live updates (MutationObserver) */
(function () {
  'use strict';

  const PER_PAGE_OPTIONS = [5, 10, 25, 50, 100];
  const MONTH_MAP = {
    jan: 0, januari: 0, january: 0,
    feb: 1, februari: 1, february: 1,
    mar: 2, maret: 2, march: 2,
    apr: 3, april: 3,
    mei: 4, may: 4,
    jun: 5, juni: 5, june: 5,
    jul: 6, juli: 6, july: 6,
    agu: 7, agt: 7, agustus: 7, aug: 7, august: 7,
    sep: 8, sept: 8, september: 8,
    okt: 9, oktober: 9, oct: 9, october: 9,
    nov: 10, november: 10,
    des: 11, desember: 11, dec: 11, december: 11,
  };

  const textCollator = typeof Intl !== 'undefined' && Intl.Collator
    ? new Intl.Collator('id', { numeric: true, sensitivity: 'base' })
    : null;

  const ICONS = {
    search: '<svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>',
    clear: '<svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>',
    sort: '<svg class="dt-sort-ic" width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path class="dt-arrow-up" d="M8 2.75 4.75 6.5h6.5L8 2.75Z" fill="currentColor"/><path class="dt-arrow-down" d="M8 13.25 11.25 9.5h-6.5L8 13.25Z" fill="currentColor"/></svg>',
    first: '<svg class="icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m11 17-5-5 5-5"/><path d="m18 17-5-5 5-5"/></svg>',
    prev: '<svg class="icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>',
    next: '<svg class="icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>',
    last: '<svg class="icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 17 5-5-5-5"/><path d="m13 17 5-5-5-5"/></svg>',
    expand: '<svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    inbox: '<svg class="icon" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg>',
  };

  function isBlankValue(raw) {
    const s = String(raw || '').trim();
    return s === '' || s === '-' || s === '--' || s === 'N/A';
  }

  function parseDateValue(str) {
    const s = str.trim();
    // ISO: YYYY-MM-DD atau YYYY-MM-DD HH:MM(:SS)
    let m = s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T\s](\d{2}):(\d{2})(?::(\d{2}))?)?$/);
    if (m) {
      return new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0), +(m[6] || 0)).getTime();
    }
    // Format: 24 Nov 2026 atau 24 Nov 2026, 14:30 atau 24 Nov 2026 · 14:30 WIB
    m = s.match(/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})(?:[,.\s\u00B7-]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?/);
    if (m) {
      const mon = MONTH_MAP[m[2].toLowerCase()];
      if (mon !== undefined) {
        return new Date(+m[3], mon, +m[1], +(m[4] || 0), +(m[5] || 0), +(m[6] || 0)).getTime();
      }
    }
    // Format DD/MM/YYYY (opsional jam)
    m = s.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\s+(\d{1,2}):(\d{2}))?$/);
    if (m) {
      return new Date(+m[3], +m[2] - 1, +m[1], +(m[4] || 0), +(m[5] || 0)).getTime();
    }
    // Jam saja: HH:MM atau HH:MM:SS (mis. 08:30, 14:15)
    m = s.match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?(?:\s*WIB)?$/i);
    if (m) {
      return (+m[1]) * 3600 + (+m[2]) * 60 + (+(m[3] || 0));
    }
    return null;
  }

  function parseDurationValue(str) {
    // Format durasi: "5m 20d", "12 mnt", "0m 45d"
    const m = str.trim().match(/^(\d+)\s*m(?:nt)?(?:\s+(\d+)\s*d(?:tk)?)?$/i);
    if (m) return (+m[1]) * 60 + (+(m[2] || 0));
    return null;
  }

  function parseNumericValue(str) {
    let s = str.trim();
    // Hapus prefix mata uang (Rp, IDR) atau suffix umum (x, %, mnt)
    s = s.replace(/^(?:Rp\.?|IDR)\s*/i, '').replace(/\s*(?:x|%|mnt|menit|data|layanan|petugas|jadwal)$/i, '').trim();
    if (!/^[-+]?[\d.,]+$/.test(s)) return null;
    // Deteksi format ribuan Indonesia (1.250.000 atau 1.250,50) vs desimal standar (12.5)
    if (/^\d{1,3}(\.\d{3})+(,\d+)?$/.test(s)) {
      s = s.replace(/\./g, '').replace(',', '.');
    } else if (/^\d+,\d+$/.test(s)) {
      s = s.replace(',', '.');
    } else if ((s.match(/\./g) || []).length > 1) {
      s = s.replace(/\./g, '');
    } else {
      s = s.replace(/,/g, '');
    }
    const n = Number(s);
    return Number.isFinite(n) ? n : null;
  }

  function parseQueueCode(str) {
    // Contoh: A-001, ON-012, OFF-004, B12
    const m = str.trim().match(/^([A-Za-z]+)[-\s]?(\d+)$/);
    if (!m) return null;
    return { prefix: m[1].toUpperCase(), num: parseInt(m[2], 10) };
  }

  function extractCellRaw(row, colIndex) {
    const cell = row.cells[colIndex];
    if (!cell) return '';
    if (cell.hasAttribute('data-sort')) return cell.getAttribute('data-sort') || '';
    return cellText(cell).replace(/\s+/g, ' ').trim();
  }

  function cellText(cell) {
    return Array.from(cell.querySelector('.dt-expand-content')?.childNodes || cell.childNodes)
      .filter(node => !node.matches?.('.dt-card-label, [data-dt-toggle]'))
      .map(node => node.textContent).join('');
  }

  function detectColumnType(rows, colIndex, hint) {
    if (hint && hint !== 'auto') return hint;
    let nonEmpty = 0;
    let dateHits = 0;
    let durHits = 0;
    let numHits = 0;
    let queueHits = 0;

    for (let i = 0; i < rows.length; i++) {
      const raw = extractCellRaw(rows[i], colIndex);
      if (isBlankValue(raw)) continue;
      nonEmpty++;
      if (parseDateValue(raw) !== null) dateHits++;
      if (parseDurationValue(raw) !== null) durHits++;
      if (parseNumericValue(raw) !== null) numHits++;
      if (parseQueueCode(raw) !== null) queueHits++;
    }
    if (nonEmpty === 0) return 'text';
    if (dateHits === nonEmpty) return 'date';
    if (durHits === nonEmpty) return 'duration';
    if (numHits === nonEmpty) return 'number';
    if (queueHits === nonEmpty) return 'queue';
    return 'text';
  }

  function compareValues(aRaw, bRaw, type, dir) {
    const aBlank = isBlankValue(aRaw);
    const bBlank = isBlankValue(bRaw);
    if (aBlank && bBlank) return 0;
    if (aBlank) return 1; // nilai kosong selalu di bawah
    if (bBlank) return -1;

    const factor = dir === 'desc' ? -1 : 1;

    if (type === 'date') {
      const da = parseDateValue(aRaw);
      const db = parseDateValue(bRaw);
      if (da !== null && db !== null && da !== db) return (da - db) * factor;
    } else if (type === 'duration') {
      const da = parseDurationValue(aRaw);
      const db = parseDurationValue(bRaw);
      if (da !== null && db !== null && da !== db) return (da - db) * factor;
    } else if (type === 'number') {
      const na = parseNumericValue(aRaw);
      const nb = parseNumericValue(bRaw);
      if (na !== null && nb !== null && na !== nb) return (na - nb) * factor;
    } else if (type === 'queue') {
      const qa = parseQueueCode(aRaw);
      const qb = parseQueueCode(bRaw);
      if (qa && qb) {
        if (qa.prefix !== qb.prefix) return (qa.prefix < qb.prefix ? -1 : 1) * factor;
        if (qa.num !== qb.num) return (qa.num - qb.num) * factor;
      }
    }

    const cmp = textCollator
      ? textCollator.compare(aRaw, bRaw)
      : String(aRaw).localeCompare(String(bRaw), undefined, { numeric: true, sensitivity: 'base' });
    return cmp * factor;
  }

  function buildPageRange(current, total) {
    if (total <= 7) {
      const arr = [];
      for (let i = 1; i <= total; i++) arr.push(i);
      return arr;
    }
    const pages = [1];
    const start = Math.max(2, current - 1);
    const end = Math.min(total - 1, current + 1);
    if (start > 2) pages.push('...');
    for (let i = start; i <= end; i++) pages.push(i);
    if (end < total - 1) pages.push('...');
    pages.push(total);
    return pages;
  }

  function isEmptyPlaceholderRow(tr, colCount) {
    if (!tr || tr.cells.length !== 1) return false;
    const td = tr.cells[0];
    return td.classList.contains('empty-row') || (td.colSpan && td.colSpan >= Math.max(2, colCount));
  }

  const mobileCards = window.matchMedia?.('(max-width: 767.98px)');

  function expansionKeys(id) {
    const storageKey = 'dt:open:' + location.pathname + ':' + id;
    let keys = [];
    try { keys = JSON.parse(sessionStorage.getItem(storageKey)) || []; } catch (e) {}
    const open = new Set(Array.isArray(keys) ? keys : []);
    return {
      has: key => open.has(key),
      set(key, value) { if (value) open.add(key); else open.delete(key); },
      save() { try { sessionStorage.setItem(storageKey, JSON.stringify([...open].slice(-200))); } catch (e) {} },
    };
  }

  function setDisclosure(host, trigger, open) {
    host.toggleAttribute('data-expanded', open);
    trigger.setAttribute('aria-expanded', String(open));
    trigger.querySelector('span').textContent = open ? 'Tutup detail' : 'Detail';
  }

  class DataTableInstance {
    constructor(table) {
      this.table = table;
      this.tbody = table.tBodies[0];
      this.thead = table.tHead;
      if (!this.tbody || !this.thead || !this.thead.rows[0]) return;

      this.headers = Array.from(this.thead.rows[0].cells);
      this.colCount = this.headers.length;
      const layout = table.dataset.mobileLayout;
      this.expandLayout = layout === 'expand';
      this.stickyLayout = layout === 'sticky-scroll';
      this.scrollColumns = this.stickyLayout || table.dataset.scrollColumns === 'true';
      this.cardLayout = layout === 'card' || this.expandLayout;
      this.staffResponsive = table.closest('.staff-body') && (this.cardLayout || this.stickyLayout);
      this.paginate = table.dataset.pagination !== 'false';
      this.filterCol = this.headers.findIndex(th => this.cardLayout && th.dataset.quickFilter);
      if (table.hasAttribute('data-filter-col')) {
        const index = Number(table.dataset.filterCol);
        if (Number.isInteger(index) && this.headers[index]?.dataset.quickFilter) this.filterCol = index;
      }
      this.panelId = table.id || 'dt-' + Math.random().toString(36).slice(2);
      this.rowId = 0;
      if (this.expandLayout) this.expansion = expansionKeys(this.panelId);
      if (this.cardLayout) {
        table.setAttribute('role', 'table');
        for (const group of [this.thead, this.tbody]) group.setAttribute('role', 'rowgroup');
        this.thead.rows[0].setAttribute('role', 'row');
        this.headers.forEach(th => th.setAttribute('role', 'columnheader'));
      }
      this.defaultPerPage = PER_PAGE_OPTIONS.includes(Number(table.dataset.perPage))
        ? Number(table.dataset.perPage)
        : 10;
      this.enableSearch = table.dataset.search !== 'false';
      this.searchPlaceholder = table.dataset.searchPlaceholder || 'Cari di tabel…';
      this.initialEmptyText = table.dataset.emptyText || 'Tidak ada data.';

      this.state = {
        page: 1,
        perPage: this.defaultPerPage,
        sortCol: -1,
        sortDir: 'asc',
        query: '',
        filter: '',
      };

      this.allRows = [];
      this.isRendering = false;
      this.observer = null;
      this.mutationTimer = null;
      this.searchTimer = null;

      this.captureRows();
      this.buildShell();
      this.bindHeaders();
      if (this.cardLayout) this.syncHeaderIndicators();
      this.render(false);
      this.watchMutations();
      if (this.scrollColumns) this.watchScroll();

      table._dtInstance = this;
      table.dataset.dtInitialized = '1';
    }

    captureRows() {
      const rawRows = Array.from(this.tbody.rows);
      const kept = [];
      for (let i = 0; i < rawRows.length; i++) {
        const tr = rawRows[i];
        if (tr.classList.contains('dt-empty-tr')) continue;
        if (isEmptyPlaceholderRow(tr, this.colCount)) {
          const txt = (tr.textContent || '').trim();
          if (txt) this.initialEmptyText = txt;
          continue;
        }
        kept.push({
          el: tr,
          index: kept.length,
          searchText: this.rowText(tr),
        });
      }
      this.allRows = kept;
    }

    rowText(tr) {
      return Array.from(tr.cells, cellText).join(' ').replace(/\s+/g, ' ').trim().toLowerCase();
    }

    updateValues() {
      this.allRows.forEach(item => { item.searchText = this.rowText(item.el); });
      if (this.state.query || this.state.filter || this.state.sortCol >= 0) this.render(false);
    }

    buildShell() {
      let scrollWrap = this.table.closest('.table-wrap');
      if (this.scrollColumns && !scrollWrap) {
        scrollWrap = document.createElement('div');
        scrollWrap.className = 'table-wrap';
        this.table.before(scrollWrap);
        scrollWrap.appendChild(this.table);
      }
      const host = scrollWrap || this.table;
      const parent = host.parentNode;

      const root = document.createElement('div');
      root.className = 'dt-root' + (this.cardLayout ? ' dt-root--cards' : '');
      if (this.staffResponsive) root.classList.add('dt-root--staff-responsive');

      // Top toolbar: Entries per page + Quick search
      const toolbar = document.createElement('div');
      toolbar.className = 'dt-toolbar';

      const lenWrap = document.createElement('label');
      lenWrap.className = 'dt-length';
      const selectId = 'dt-len-' + Math.random().toString(36).slice(2, 8);
      lenWrap.setAttribute('for', selectId);
      lenWrap.innerHTML = '<span>Tampilkan</span>';
      const sel = document.createElement('select');
      sel.id = selectId;
      sel.className = 'dt-select';
      sel.setAttribute('aria-label', 'Jumlah baris per halaman');
      PER_PAGE_OPTIONS.forEach((n) => {
        const opt = document.createElement('option');
        opt.value = String(n);
        opt.textContent = this.cardLayout || this.staffResponsive ? n + ' data' : String(n);
        if (n === this.state.perPage) opt.selected = true;
        sel.appendChild(opt);
      });
      lenWrap.appendChild(sel);
      const lenSuffix = document.createElement('span');
      lenSuffix.textContent = 'data';
      if (!this.cardLayout && !this.staffResponsive) lenWrap.appendChild(lenSuffix);
      if (this.paginate) toolbar.appendChild(lenWrap);

      let searchInput = null;
      let clearBtn = null;
      if (this.enableSearch) {
        const searchBox = document.createElement('div');
        searchBox.className = 'dt-search';
        searchBox.innerHTML = ICONS.search;
        searchInput = document.createElement('input');
        searchInput.type = 'search';
        searchInput.className = 'dt-search-input';
        searchInput.placeholder = this.searchPlaceholder;
        searchInput.setAttribute('aria-label', this.searchPlaceholder);
        searchInput.autocomplete = 'off';
        clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'dt-search-clear';
        clearBtn.setAttribute('aria-label', 'Bersihkan pencarian');
        clearBtn.hidden = true;
        clearBtn.innerHTML = ICONS.clear;
        searchBox.appendChild(searchInput);
        searchBox.appendChild(clearBtn);
        toolbar.appendChild(searchBox);
      }

      let sortSelect = null;
      if (this.cardLayout) {
        const sortWrap = document.createElement('label');
        sortWrap.className = 'dt-mobile-sort';
        sortWrap.innerHTML = '<span>Urutkan</span>';
        sortSelect = document.createElement('select');
        sortSelect.className = 'dt-select';
        sortSelect.setAttribute('aria-label', 'Urutkan');
        sortSelect.appendChild(new Option('Urutan awal', '-1:asc'));
        sortWrap.appendChild(sortSelect);
        toolbar.appendChild(sortWrap);
        if (this.paginate) toolbar.appendChild(lenWrap);
        sortSelect.addEventListener('change', () => {
          const [column, direction] = sortSelect.value.split(':');
          this.sortBy(Number(column), direction);
        });
      } else if (this.staffResponsive && this.paginate) {
        toolbar.appendChild(lenWrap);
      }

      let filters = null;
      if (this.filterCol >= 0) {
        const filterHeader = this.headers[this.filterCol];
        filters = document.createElement('div');
        filters.className = 'dt-card-filters';
        filters.setAttribute('role', 'group');
        filters.setAttribute('aria-label', 'Filter ' + filterHeader.textContent.trim());
        const values = filterHeader.dataset.quickFilter.split('|').map(value => value.trim()).filter(Boolean);
        for (const value of ['', ...values]) {
          const button = document.createElement('button');
          button.type = 'button';
          button.dataset.dtFilter = value;
          button.textContent = value || 'Semua';
          button.setAttribute('aria-pressed', String(!value));
          filters.appendChild(button);
        }
      }

      // Footer: Range info + Pagination + Jump to Page
      const footer = document.createElement('div');
      footer.className = 'dt-footer';

      const info = document.createElement('div');
      info.className = 'dt-info';
      info.setAttribute('aria-live', 'polite');

      const controls = document.createElement('div');
      controls.className = 'dt-controls';

      const nav = document.createElement('nav');
      nav.className = 'dt-pagination';
      nav.setAttribute('aria-label', 'Navigasi halaman tabel');

      const jump = document.createElement('div');
      jump.className = 'dt-jump';
      const jumpLabel = document.createElement('span');
      jumpLabel.className = 'dt-jump-label';
      jumpLabel.textContent = 'Ke hal.';
      const jumpInput = document.createElement('input');
      jumpInput.type = 'number';
      jumpInput.min = '1';
      jumpInput.max = '1';
      jumpInput.inputMode = 'numeric';
      jumpInput.className = 'dt-jump-input';
      jumpInput.setAttribute('aria-label', 'Lompat ke nomor halaman');
      jumpInput.placeholder = '1';
      const jumpBtn = document.createElement('button');
      jumpBtn.type = 'button';
      jumpBtn.className = 'dt-jump-btn';
      jumpBtn.textContent = 'Go';
      jump.appendChild(jumpLabel);
      jump.appendChild(jumpInput);
      jump.appendChild(jumpBtn);

      controls.appendChild(nav);
      controls.appendChild(jump);
      footer.appendChild(info);
      footer.appendChild(controls);

      // Wrap host cleanly inside root
      parent.insertBefore(root, host);
      root.appendChild(toolbar);
      if (filters) root.appendChild(filters);
      if (this.expandLayout) {
        const group = document.createElement('div');
        group.className = 'dt-disclosure-tools';
        group.innerHTML = '<button type="button" data-dt-open="true" aria-label="Buka semua detail di halaman ini">Buka semua</button><button type="button" data-dt-open="false" aria-label="Tutup semua detail di halaman ini">Tutup semua</button>';
        toolbar.appendChild(group);
      }
      let scrollFrame = null;
      if (this.stickyLayout) {
        const hint = document.createElement('p');
        hint.className = 'dt-scroll-hint';
        hint.textContent = 'Geser untuk melihat kolom lainnya →';
        hint.setAttribute('aria-hidden', 'true');
        scrollFrame = document.createElement('div');
        scrollFrame.className = 'dt-sticky-frame';
        root.appendChild(hint);
        root.appendChild(scrollFrame);
        scrollFrame.appendChild(host);
        host.setAttribute('role', 'region');
        host.setAttribute('aria-label', 'Kolom laporan yang dapat digulir');
      } else if (this.scrollColumns) {
        scrollFrame = document.createElement('div');
        scrollFrame.className = 'dt-column-frame';
        root.appendChild(scrollFrame);
        scrollFrame.appendChild(host);
        host.setAttribute('role', 'region');
        host.setAttribute('aria-label', 'Kolom riwayat pelayanan');
      } else root.appendChild(host);
      if (this.paginate) root.appendChild(footer);

      this.els = { root, toolbar, sel, searchInput, clearBtn, sortSelect, filters, footer, info, nav, jump, jumpInput, jumpBtn, host, scrollFrame };

      // Events
      sel.addEventListener('change', () => {
        const val = Number(sel.value);
        if (PER_PAGE_OPTIONS.includes(val)) {
          this.state.perPage = val;
          this.state.page = 1;
          this.render(true);
        }
      });

      if (searchInput) {
        searchInput.addEventListener('input', () => {
          const val = searchInput.value;
          clearBtn.hidden = val.length === 0;
          if (this.searchTimer) window.clearTimeout(this.searchTimer);
          this.searchTimer = window.setTimeout(() => {
            this.searchTimer = null;
            const nextQuery = val.trim().toLowerCase();
            if (nextQuery === this.state.query) return;
            this.state.query = nextQuery;
            this.state.page = 1;
            this.render(this.cardLayout);
          }, this.cardLayout || this.staffResponsive ? 150 : 100);
        });
        clearBtn.addEventListener('click', () => {
          this.clearSearch();
          this.render(this.cardLayout);
          if (this.cardLayout) searchInput.focus({ preventScroll: true });
          else searchInput.focus();
        });
      }

      const handleJump = () => {
        const totalPages = Math.max(1, this.lastTotalPages || 1);
        const raw = parseInt(jumpInput.value, 10);
        if (Number.isNaN(raw)) {
          jumpInput.value = String(this.state.page);
          return;
        }
        const clamped = Math.min(totalPages, Math.max(1, raw));
        jumpInput.value = String(clamped);
        if (clamped !== this.state.page) {
          this.state.page = clamped;
          this.render(true);
        }
      };

      jumpBtn.addEventListener('click', handleJump);
      jumpInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          handleJump();
        }
      });

      // Delegasi event terpusat pada container induk (mencegah duplikasi listener pada pagination, sort, & reset)
      root.addEventListener('click', (e) => {
        if (this.expandLayout) {
          const expansion = e.target.closest('[data-dt-toggle], [data-dt-open]');
          if (expansion && root.contains(expansion)) {
            e.stopPropagation();
            if (expansion.hasAttribute('data-dt-toggle')) {
              const row = expansion.closest('tr');
              this.toggleRow(row, !this.expansion.has(row.dataset.rowKey));
            } else {
              for (const row of this.tbody.rows) {
                if (row.dataset.rowKey) this.toggleRow(row, expansion.dataset.dtOpen === 'true');
              }
            }
            this.expansion.save();
            return;
          }
        }
        const pageBtn = e.target.closest('.dt-pagination button[data-page]');
        if (pageBtn && !pageBtn.disabled) {
          const next = Number(pageBtn.dataset.page);
          if (Number.isFinite(next) && next !== this.state.page) {
            const focused = (this.cardLayout || this.staffResponsive) && document.activeElement === pageBtn;
            this.state.page = next;
            this.render(true);
            if (focused) nav.querySelector('[aria-current="page"]')?.focus({ preventScroll: true });
          }
          return;
        }

        const sortBtn = e.target.closest('button.dt-sort-btn[data-col]');
        if (sortBtn && this.thead.contains(sortBtn)) {
          const idx = Number(sortBtn.dataset.col);
          if (!Number.isFinite(idx)) return;
          this.sortBy(idx, this.state.sortCol === idx && this.state.sortDir === 'asc' ? 'desc' : 'asc');
          return;
        }

        const filterBtn = e.target.closest('button[data-dt-filter]');
        if (filterBtn && filters?.contains(filterBtn) && filterBtn.dataset.dtFilter !== this.state.filter) {
          this.state.filter = filterBtn.dataset.dtFilter;
          this.state.page = 1;
          this.render(true);
          return;
        }

        const resetBtn = e.target.closest('button[data-dt-reset]');
        if (resetBtn) {
          this.clearSearch();
          this.state.filter = '';
          this.render(this.cardLayout);
          if (this.cardLayout || this.staffResponsive) (searchInput || filters?.firstElementChild)?.focus({ preventScroll: true });
        }
      });
    }

    prepareResponsiveRow(row) {
      if (row.hasAttribute('data-dt-prepared')) return;
      row.dataset.dtPrepared = '1';
      if (this.expandLayout) row.dataset.rowKey ||= 'row-' + (++this.rowId);
      row.setAttribute('role', 'row');
      const details = [];
      for (const [index, cell] of Array.from(row.cells).entries()) {
        cell.setAttribute('role', 'cell');
        let content = cell;
        if (this.expandLayout && cell.dataset.cardRole === 'detail') {
          const outer = document.createElement('div');
          outer.className = 'dt-expand-track';
          content = document.createElement('div');
          content.className = 'dt-expand-content';
          cell.id = this.panelId + '-' + row.dataset.rowKey + '-' + index;
          details.push(cell.id);
          content.append(...cell.childNodes);
          outer.appendChild(content);
          cell.appendChild(outer);
        }
        if (cell.dataset.label) {
          const label = document.createElement('span');
          label.className = 'dt-card-label';
          label.setAttribute('aria-hidden', 'true');
          label.textContent = cell.dataset.label;
          content.prepend(label);
        }
      }
      if (!details.length) return;
      const trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'dt-disclosure';
      trigger.dataset.dtToggle = '';
      trigger.setAttribute('aria-controls', details.join(' '));
      trigger.innerHTML = '<span></span>' + ICONS.expand;
      row.querySelector('[data-expand-anchor]')?.appendChild(trigger);
      setDisclosure(row, trigger, this.expansion.has(row.dataset.rowKey));
    }

    toggleRow(row, open) {
      const trigger = row.querySelector('[data-dt-toggle]');
      if (!trigger) return;
      if (!open && document.activeElement?.closest('[data-card-role="detail"]')?.closest('tr') === row) trigger.focus();
      this.expansion.set(row.dataset.rowKey, open);
      setDisclosure(row, trigger, open);
    }

    watchScroll() {
      const { host, scrollFrame, root } = this.els;
      let frame = 0;
      const schedule = () => {
        if (frame) return;
        frame = requestAnimationFrame(() => {
          frame = 0;
          const max = Math.max(0, host.scrollWidth - host.clientWidth);
          const left = host.scrollLeft > 1;
          const right = host.scrollLeft < max - 1;
          for (const target of [host, scrollFrame, root]) {
            target.toggleAttribute('data-can-scroll-left', left);
            target.toggleAttribute('data-can-scroll-right', right);
          }
          host.tabIndex = max > 1 ? 0 : -1;
        });
      };
      this.updateScroll = schedule;
      host.addEventListener('scroll', schedule, { passive: true });
      if (typeof ResizeObserver !== 'undefined') {
        const observer = new ResizeObserver(schedule);
        observer.observe(host);
        observer.observe(this.table);
      } else window.addEventListener('resize', schedule, { passive: true });
      schedule();
      if (!this.stickyLayout) return;
      window.addEventListener('beforeprint', () => this.showPrintRows());
      window.addEventListener('afterprint', () => {
        this.render(false);
        host.scrollLeft = this.printScroll || 0;
        this.printScroll = null;
        schedule();
      });
    }

    showPrintRows() {
      if (!this.allRows.length) return;
      this.printScroll ??= this.els.host.scrollLeft;
      this.observer?.disconnect();
      this.tbody.replaceChildren(...this.allRows.map(item => item.el));
    }

    clearSearch() {
      window.clearTimeout(this.searchTimer);
      this.searchTimer = null;
      if (this.els.searchInput) this.els.searchInput.value = '';
      if (this.els.clearBtn) this.els.clearBtn.hidden = true;
      this.state.query = '';
      this.state.page = 1;
    }

    sortBy(column, direction) {
      this.state.sortCol = column;
      this.state.sortDir = direction;
      this.state.page = 1;
      this.syncHeaderIndicators();
      this.render(true);
    }

    bindHeaders() {
      this.headers.forEach((th, idx) => {
        const label = (th.textContent || '').trim();
        const isAction = th.dataset.sortable === 'false'
          || th.classList.contains('actions')
          || label === ''
          || /^(aksi|action)$/i.test(label);

        if (isAction) {
          th.classList.add('dt-nosort');
          return;
        }

        th.classList.add('dt-sortable');
        if (this.cardLayout) {
          th.setAttribute('aria-label', label);
          const alphabetical = !['date', 'number', 'duration'].includes(th.dataset.sortType);
          const asc = th.dataset.sortAscLabel || label + (alphabetical ? ' (A–Z)' : ' (naik)');
          const desc = th.dataset.sortDescLabel || label + (alphabetical ? ' (Z–A)' : ' (turun)');
          this.els.sortSelect.append(new Option(asc, idx + ':asc'), new Option(desc, idx + ':desc'));
          if (th.dataset.sortDefault === 'asc' || th.dataset.sortDefault === 'desc') {
            this.state.sortCol = idx;
            this.state.sortDir = th.dataset.sortDefault;
          }
        }
        th.setAttribute('aria-sort', 'none');
        const isRight = th.classList.contains('num');

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'dt-sort-btn' + (isRight ? ' dt-sort-btn--num' : '');
        btn.dataset.col = String(idx);
        btn.innerHTML = '<span></span>' + ICONS.sort;
        btn.querySelector('span').textContent = label;
        btn.setAttribute('aria-label', 'Urutkan berdasarkan ' + label);

        th.textContent = '';
        th.appendChild(btn);
      });
    }

    syncHeaderIndicators() {
      if (this.els.sortSelect) {
        this.els.sortSelect.value = this.state.sortCol + ':' + this.state.sortDir;
        window.AntrianControls?.syncSelect(this.els.sortSelect);
      }
      this.headers.forEach((th, idx) => {
        if (!th.classList.contains('dt-sortable')) return;
        th.classList.remove('dt-sort-asc', 'dt-sort-desc');
        if (idx === this.state.sortCol) {
          th.classList.add(this.state.sortDir === 'asc' ? 'dt-sort-asc' : 'dt-sort-desc');
          th.setAttribute('aria-sort', this.state.sortDir === 'asc' ? 'ascending' : 'descending');
        } else if (this.cardLayout) {
          th.removeAttribute('aria-sort');
        } else {
          th.setAttribute('aria-sort', 'none');
        }
      });
    }

    getProcessedRows() {
      let list = this.allRows;
      if (this.state.query) {
        const q = this.state.query;
        list = list.filter((item) => item.searchText.indexOf(q) !== -1);
      } else {
        list = list.slice();
      }
      if (this.state.filter) {
        list = list.filter(item => {
          const cell = item.el.cells[this.filterCol];
          return (cell?.dataset.filterValue ?? extractCellRaw(item.el, this.filterCol)) === this.state.filter;
        });
      }

      if (this.state.sortCol >= 0) {
        const col = this.state.sortCol;
        const dir = this.state.sortDir;
        const hint = this.headers[col] ? this.headers[col].dataset.sortType : 'auto';
        const colType = detectColumnType(list.map((r) => r.el), col, hint);
        list.sort((a, b) => {
          const cmp = compareValues(extractCellRaw(a.el, col), extractCellRaw(b.el, col), colType, dir);
          return cmp !== 0 ? cmp : (a.index - b.index);
        });
      }
      return list;
    }

    render(animate) {
      if (this.isRendering) return;
      this.isRendering = true;
      // Putuskan observer sementara agar mutasi DOM internal tidak pernah memicu infinite loop microtask
      if (this.observer) {
        this.observer.disconnect();
        this.observer.takeRecords();
      }
      try {
        const filtered = this.getProcessedRows();
        const totalAll = this.allRows.length;
        const total = filtered.length;
        const perPage = this.paginate ? this.state.perPage : Math.max(1, total);
        const totalPages = Math.max(1, Math.ceil(total / perPage));
        this.lastTotalPages = totalPages;

        if (this.state.page > totalPages) this.state.page = totalPages;
        if (this.state.page < 1) this.state.page = 1;

        const startIdx = (this.state.page - 1) * perPage;
        const endIdx = Math.min(startIdx + perPage, total);
        const pageItems = filtered.slice(startIdx, endIdx);
        const hasFilter = !!(this.state.query || this.state.filter);
        if (this.els.filters) {
          for (const button of this.els.filters.children) {
            button.setAttribute('aria-pressed', String(button.dataset.dtFilter === this.state.filter));
          }
        }

        const frag = document.createDocumentFragment();
        const scrollLeft = this.scrollColumns ? this.els.host.scrollLeft : 0;
        const focused = this.staffResponsive && this.tbody.contains(document.activeElement) ? document.activeElement : null;
        this.els.root.toggleAttribute('data-few-pages', totalPages <= 3);
        if (pageItems.length === 0) {
          const tr = document.createElement('tr');
          tr.className = 'dt-empty-tr';
          const td = document.createElement('td');
          td.colSpan = this.colCount;
          td.className = 'empty-row dt-empty-cell';
          if (hasFilter && totalAll > 0) {
            const box = document.createElement('div');
            box.className = 'dt-empty-box';
            box.innerHTML = this.table.dataset.noResultsText ? ICONS.search : ICONS.inbox;
            const msg = document.createElement('p');
            msg.textContent = this.table.dataset.noResultsText || (this.staffResponsive ? 'Tidak ada hasil. Coba kata kunci atau filter lain.'
              : this.cardLayout ? 'Tidak ada riwayat yang cocok. Coba kata kunci atau metode lain.'
              : 'Tidak ada data yang cocok dengan "' + (this.els.searchInput ? this.els.searchInput.value.trim() : this.state.query) + '".');
            const resetBtn = document.createElement('button');
            resetBtn.type = 'button';
            resetBtn.className = 'btn btn-outline btn-sm';
            resetBtn.setAttribute('data-dt-reset', '1');
            resetBtn.textContent = this.cardLayout || this.staffResponsive ? 'Reset Filter' : 'Reset pencarian';
            box.appendChild(msg);
            box.appendChild(resetBtn);
            td.appendChild(box);
          } else {
            const box = document.createElement('div');
            box.className = 'dt-empty-box';
            box.innerHTML = ICONS.inbox;
            const msg = document.createElement('p');
            msg.textContent = this.initialEmptyText;
            box.appendChild(msg);
            td.appendChild(box);
          }
          tr.appendChild(td);
          frag.appendChild(tr);
        } else {
          pageItems.forEach((item) => {
            if (this.cardLayout) this.prepareResponsiveRow(item.el);
            frag.appendChild(item.el);
          });
        }

        while (this.tbody.firstChild) this.tbody.removeChild(this.tbody.firstChild);
        this.tbody.appendChild(frag);
        if (focused && this.tbody.contains(focused) && document.activeElement !== focused) focused.focus({ preventScroll: true });
        if (this.scrollColumns) {
          this.els.host.scrollLeft = scrollLeft;
          this.updateScroll?.();
        }

        // Update info rentang
        if (total === 0) {
          this.els.info.textContent = hasFilter && totalAll > 0
            ? 'Menampilkan 0 data (disaring dari ' + totalAll + ' data)'
            : 'Menampilkan 0 data';
        } else {
          let txt = 'Menampilkan ' + (startIdx + 1) + '-' + endIdx + ' dari ' + total + ' data';
          if (hasFilter && total !== totalAll) {
            txt += ' (disaring dari ' + totalAll + ' data)';
          }
          this.els.info.textContent = txt;
        }

        // Update Jump to Page
        this.els.jumpInput.max = String(totalPages);
        this.els.jumpInput.value = String(this.state.page);
        this.els.jumpInput.disabled = totalPages <= 1;
        this.els.jumpBtn.disabled = totalPages <= 1;
        if (this.cardLayout) this.els.jump.hidden = totalPages <= 1;

        // Render pagination buttons
        this.renderPagination(this.state.page, totalPages);
        if (this.cardAnimation) {
          this.cardAnimation.cancel();
          this.cardAnimation = null;
        }
        if (this.cardLayout && animate && window.matchMedia?.('(max-width: 767.98px)').matches &&
            !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
          this.cardAnimation = this.tbody.animate?.([{ opacity: .78, transform: 'translateY(3px)' }, { opacity: 1, transform: 'none' }],
            { duration: 150, easing: 'ease-out' });
        }
      } finally {
        this.isRendering = false;
        if (this.observer) {
          this.observer.takeRecords();
          this.observer.observe(this.tbody, { childList: true });
        }
      }
    }

    renderPagination(current, totalPages) {
      const nav = this.els.nav;
      nav.innerHTML = '';

      const addBtn = (label, page, opts) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'dt-page-btn' + (opts && opts.cls ? ' ' + opts.cls : '');
        if (opts && opts.html) btn.innerHTML = opts.html;
        else btn.textContent = label;
        if (opts && opts.aria) btn.setAttribute('aria-label', opts.aria);
        if (opts && opts.title) btn.title = opts.title;
        if (opts && opts.active) {
          btn.classList.add('is-active');
          btn.setAttribute('aria-current', 'page');
        }
        if (opts && opts.disabled) {
          btn.disabled = true;
        } else {
          btn.dataset.page = String(page);
        }
        nav.appendChild(btn);
      };

      const isFirst = current <= 1;
      const isLast = current >= totalPages;
      const outer = this.cardLayout || this.staffResponsive ? 'dt-page-btn--icon dt-page-extreme' : 'dt-page-btn--icon';

      addBtn('', 1, { html: ICONS.first, cls: outer, aria: 'Halaman pertama', title: 'Pertama', disabled: isFirst });
      addBtn('', current - 1, { html: ICONS.prev, cls: 'dt-page-btn--icon', aria: 'Halaman sebelumnya', title: 'Sebelumnya', disabled: isFirst });

      const range = buildPageRange(current, totalPages);
      range.forEach((p) => {
        if (p === '...') {
          const span = document.createElement('span');
          span.className = 'dt-ellipsis';
          span.setAttribute('aria-hidden', 'true');
          span.textContent = '...';
          nav.appendChild(span);
        } else {
          addBtn(String(p), p, { active: p === current, aria: 'Halaman ' + p });
        }
      });

      addBtn('', current + 1, { html: ICONS.next, cls: 'dt-page-btn--icon', aria: 'Halaman berikutnya', title: 'Berikutnya', disabled: isLast });
      addBtn('', totalPages, { html: ICONS.last, cls: outer, aria: 'Halaman terakhir', title: 'Terakhir', disabled: isLast });
    }

    refresh() {
      if (this.isRendering) return;
      this.captureRows();
      this.syncHeaderIndicators();
      this.render(false);
    }

    watchMutations() {
      if (typeof MutationObserver === 'undefined') return;
      let pendingRemovals = false;
      const pendingAdded = [];

      const flush = () => {
        this.mutationTimer = null;
        if (this.isRendering) return;
        const hadRemovals = pendingRemovals;
        const added = pendingAdded.splice(0, pendingAdded.length);
        pendingRemovals = false;

        if (!hadRemovals && added.length && this.allRows.length > 0) {
          const existing = new Set(this.allRows.map((r) => r.el));
          let changed = false;
          added.forEach((tr) => {
            if (existing.has(tr) || isEmptyPlaceholderRow(tr, this.colCount)) return;
            this.allRows.push({
              el: tr,
              index: this.allRows.length,
              searchText: this.rowText(tr),
            });
            changed = true;
          });
          if (changed) {
            this.syncHeaderIndicators();
            this.render(false);
          }
          return;
        }
        this.refresh();
      };

      this.observer = new MutationObserver((records) => {
        if (this.isRendering) return;
        records.forEach((rec) => {
          if (rec.removedNodes && rec.removedNodes.length) pendingRemovals = true;
          rec.addedNodes.forEach((node) => {
            if (node.nodeName === 'TR' && !node.classList.contains('dt-empty-tr')) pendingAdded.push(node);
          });
        });
        if (!pendingRemovals && pendingAdded.length === 0) return;
        if (this.mutationTimer) window.clearTimeout(this.mutationTimer);
        this.mutationTimer = window.setTimeout(flush, 60);
      });
      this.observer.observe(this.tbody, { childList: true });
    }
  }

  function init(table) {
    if (!table || table.nodeName !== 'TABLE') return null;
    if (table._dtInstance) return table._dtInstance;
    return new DataTableInstance(table);
  }

  function refresh(table) {
    if (!table) return;
    if (table._dtInstance) table._dtInstance.refresh();
    else init(table);
  }

  function initAll(root) {
    const scope = root || document;
    scope.querySelectorAll('table[data-table="true"]').forEach(init);
    scope.querySelectorAll('[data-staff-disclosure]').forEach(panel => {
      if (panel.dataset.disclosureReady) return;
      panel.dataset.disclosureReady = '1';
      const trigger = panel.querySelector('.dt-disclosure');
      const key = panel.dataset.rowKey;
      const state = expansionKeys('staff-ticket');
      setDisclosure(panel, trigger, state.has(key));
      trigger.addEventListener('click', event => {
        event.stopPropagation();
        const open = !state.has(key);
        setDisclosure(panel, trigger, open);
        state.set(key, open);
        state.save();
      });
    });
  }

  window.AntrianDataTable = { init, refresh, initAll };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initAll(document));
  } else {
    initAll(document);
  }
})();
