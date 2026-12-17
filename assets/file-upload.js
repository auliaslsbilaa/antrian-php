(() => {
  if (typeof DataTransfer !== 'function') return;

  for (const picker of document.querySelectorAll('[data-upload-picker]')) {
    const input = picker.querySelector('input[type=file]');
    if (picker.dataset.ready) continue;
    try {
      const test = document.createElement('input');
      test.type = 'file';
      test.files = new DataTransfer().files;
    } catch { continue; }

    picker.dataset.ready = '1';
    const zone = picker.querySelector('.upload-zone');
    const choose = zone.querySelector('button');
    const queue = picker.querySelector('.upload-queue');
    const list = queue.querySelector('ul');
    const errors = picker.querySelector('.upload-errors');
    const submit = picker.querySelector('[type=submit]');
    const extensions = input.accept.replaceAll('.', '').split(',');
    const entries = new Map();
    const limit = Number(picker.dataset.maxMb);
    const maxFiles = Number(picker.dataset.maxFiles);
    const form = input.form;
    let depth = 0;
    input.hidden = true;
    zone.hidden = false;

    function sync() {
      const transfer = new DataTransfer();
      for (const entry of entries.values()) transfer.items.add(entry.file);
      input.files = transfer.files;
      queue.hidden = !entries.size;
      submit.disabled = !entries.size;
      submit.querySelector('span').textContent = entries.size ? 'Unggah ' + entries.size + ' Dokumen' : 'Unggah Dokumen';
    }

    function remove(key) {
      const entry = entries.get(key);
      if (entry.url) URL.revokeObjectURL(entry.url);
      entries.delete(key);
      entry.row.remove();
    }

    function report(messages) {
      errors.textContent = messages.join('\n');
      zone.classList.toggle('has-error', messages.length > 0);
    }

    function append(files) {
      const rejected = [];
      for (const file of files) {
        const key = JSON.stringify([file.name, file.size, file.lastModified]);
        const ext = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
        let reason;
        if (!extensions.includes(ext)) reason = 'Format tidak didukung';
        else if (!file.size) reason = 'Berkas kosong';
        else if (file.size > limit * 1048576) reason = 'Melebihi ' + limit + ' MB';
        else if (entries.has(key)) reason = 'Sudah dipilih';
        else if (maxFiles && entries.size >= maxFiles) reason = 'Maksimal ' + maxFiles + ' berkas per kiriman';
        if (reason) {
          rejected.push(file.name + ' — ' + reason);
          continue;
        }

        const row = picker.querySelector('template').content.firstElementChild.cloneNode(true);
        const entry = {file, row};
        entries.set(key, entry);
        const kind = row.querySelector('.upload-kind');
        kind.textContent = ext.toUpperCase();
        if (['jpg', 'jpeg', 'png'].includes(ext)) {
          const image = new Image();
          image.alt = '';
          image.onerror = () => image.remove();
          entry.url = URL.createObjectURL(file);
          image.src = entry.url;
          kind.append(image);
        }
        const name = row.querySelector('strong');
        name.textContent = file.name;
        name.title = file.name;
        const size = file.size >= 1048576
          ? (file.size / 1048576).toLocaleString('id-ID', {maximumFractionDigits: 1}) + ' MB'
          : Math.max(1, Math.round(file.size / 1024)) + ' KB';
        row.querySelector('small').textContent = size + ' · Siap diunggah';
        const button = row.querySelector('button');
        button.setAttribute('aria-label', 'Keluarkan ' + file.name + ' dari pilihan');
        button.onclick = () => {
          const neighbor = row.nextElementSibling || row.previousElementSibling;
          remove(key);
          if (neighbor && neighbor.animate && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
            neighbor.animate([{opacity: .6, transform: 'translateY(4px)'}, {opacity: 1, transform: 'none'}], 150);
          }
          sync();
          report([]);
          (neighbor?.querySelector('button') || choose).focus({preventScroll: true});
        };
        list.append(row);
      }
      sync();
      report(rejected);
    }

    zone.onclick = () => input.click();
    picker.querySelector('[data-add]').onclick = () => input.click();
    picker.querySelector('[data-clear]').onclick = () => {
      for (const key of entries.keys()) remove(key);
      sync();
      report([]);
      choose.focus();
    };
    input.onchange = () => append(input.files);
    input.oncancel = sync;
    zone.ondragenter = event => {
      event.preventDefault();
      if (++depth === 1) zone.classList.add('is-over');
    };
    zone.ondragleave = () => {
      if (--depth <= 0) resetDrag();
    };
    function resetDrag() {
      depth = 0;
      zone.classList.remove('is-over');
    }
    document.addEventListener('dragover', event => {
      if (event.dataTransfer.types.includes('Files')) event.preventDefault();
    });
    document.addEventListener('drop', event => {
      if (!event.dataTransfer.types.includes('Files')) return;
      event.preventDefault();
      resetDrag();
      if (zone.contains(event.target)) append(event.dataTransfer.files);
    });

    form.addEventListener('submit', event => {
      if (submit.disabled || !input.files.length) {
        event.preventDefault();
        return;
      }
      submit.disabled = true;
      submit.setAttribute('aria-busy', 'true');
      submit.querySelector('span').textContent = 'Mengunggah dokumen…';
    });
    window.addEventListener('pagehide', () => {
      for (const key of entries.keys()) remove(key);
    });
    window.addEventListener('pageshow', event => {
      if (!event.persisted) return;
      submit.removeAttribute('aria-busy');
      append(input.files);
    });
    append(input.files);
  }
})();
