(() => {
  'use strict';
  for (const group of document.querySelectorAll('[data-regions]')) {
    const selects = [...group.querySelectorAll('select')];
    const defaults = selects.map(s => s.options[0].text);
    const manual = group.querySelector('.manual-grid');
    const status = group.querySelector('.region-status');
    const retry = group.querySelector('[data-retry]');
    const fallback = group.querySelector('[data-manual]');
    const flag = group.querySelector('[name=manual_region]');
    const initialValues = selects.map(select => select.dataset.value);
    const initialManual = flag.value === '1';
    let controller;
    let failedAt = 0;

    function switchMode(useManual) {
      controller?.abort();
      group.removeAttribute('aria-busy');
      flag.value = useManual ? '1' : '0';
      group.querySelector('.region-grid').hidden = useManual;
      manual.hidden = !useManual;
      selects.forEach((s,i) => {
        delete s.dataset.loading;
        const input = manual.querySelectorAll('input')[i];
        if (useManual && s.value) input.value = s.selectedOptions[0].text;
        input.disabled = !useManual;
        s.disabled = useManual || i > 0;
      });
      retry.hidden = !useManual;
      fallback.hidden = true;
      status.textContent = useManual ? 'Periksa nama wilayah atau muat ulang daftar untuk memilih dari provinsi.' : '';
    }

    async function load(start, restore) {
      controller?.abort();
      controller = new AbortController();
      const {signal} = controller;
      retry.hidden = true;
      fallback.hidden = false;
      for (let i=start; i<selects.length; i++) {
        delete selects[i].dataset.loading;
        selects[i].disabled = true;
        if (!restore) {
          selects[i].removeAttribute('aria-invalid');
          const error = selects[i].closest('.field')?.querySelector('.employee-error');
          if (error) error.textContent = '';
          selects[i].dataset.value = '';
          manual.querySelectorAll('input')[i].value = '';
        }
        selects[i].replaceChildren(new Option(defaults[i], ''));
      }
      group.setAttribute('aria-busy','true');
      try {
        for (let i=start; i<selects.length; i++) {
          const s = selects[i];
          const parent = i ? selects[i-1].value : '';
          if (i && !parent) break;
          failedAt = i;
          s.options[0].text = 'Memuat…';
          s.dataset.loading = 'true';
          status.textContent = 'Memuat daftar wilayah…';
          const query = new URLSearchParams({level:s.dataset.level,parent});
          const request = new AbortController();
          const cancel = () => request.abort();
          signal.addEventListener('abort', cancel, {once:true});
          const timer = setTimeout(cancel, 25000);
          let items;
          try {
            const response = await fetch('api/wilayah.php?' + query, {signal:request.signal});
            if (!response.ok) throw Error();
            items = await response.json();
          } finally {
            clearTimeout(timer);
            signal.removeEventListener('abort', cancel);
          }
          if (signal.aborted) return;
          if (!Array.isArray(items) || !items.length || items.some(item =>
            typeof item?.id !== 'string' || typeof item.name !== 'string')) throw Error();
          delete s.dataset.loading;
          s.replaceChildren(new Option(s.dataset.placeholder, ''),
            ...items.map(item => new Option(item.name, item.id)));
          s.disabled = false;
          if (restore && s.dataset.value) {
            s.value = s.dataset.value;
            if (!s.value) {
              s.selectedIndex = 0;
              status.textContent = 'Kode lama tidak tersedia. Pilih ulang wilayah atau isi manual.';
              return;
            }
          }
          if (!s.value) break;
        }
        status.textContent = '';
        fallback.hidden = false;
      } catch {
        if (signal.aborted) return;
        selects[failedAt].options[0].text = 'Daftar belum tersedia';
        status.textContent = 'Wilayah gagal dimuat. Coba lagi atau isi secara manual.';
        retry.hidden = fallback.hidden = false;
      } finally {
        if (!signal.aborted) {
          group.removeAttribute('aria-busy');
          selects.forEach(s => {
            delete s.dataset.loading;
            window.AntrianControls?.syncSelect(s);
          });
          group.dispatchEvent(new Event('regions-ready'));
        }
      }
    }
    selects.forEach((s,i) => s.addEventListener('change', () => {
      s.dataset.value = s.value;
      if (i < 3) load(i+1,false);
    }));
    retry.addEventListener('click', () => {
      if (flag.value === '1') { switchMode(false); load(0,true); }
      else load(failedAt,true);
    });
    fallback.addEventListener('click', () => switchMode(true));
    const form = group.closest('form');
    form.addEventListener('submit', event => {
      if (event.defaultPrevented || flag.value === '1' || !selects.some(select => select.disabled)) return;
      event.preventDefault();
      status.scrollIntoView({block:'center'});
    });
    form.addEventListener('reset', event => queueMicrotask(() => {
      if (event.defaultPrevented) return;
      selects.forEach((select,i) => {
        select.dataset.value = initialValues[i];
        select.selectedIndex = 0;
      });
      switchMode(initialManual);
      if (!initialManual) load(0,true);
    }));
    if (flag.value === '1') switchMode(true);
    else load(0,true);
  }
})();
