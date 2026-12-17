(() => {
  'use strict';
  const selector = 'select:not([multiple]):not([size]:not([size="1"])), input[type="date"]';
  const controls = new WeakMap();
  let sequence = 0;
  let opened;
  let closing;
  const months = Array.from({length:12}, (_, i) =>
    new Intl.DateTimeFormat('id', {month:'short', timeZone:'UTC'}).format(new Date(Date.UTC(2000,i,1))));
  const date = (y,m,d=1) => {
    const value = new Date(0);
    value.setUTCFullYear(y,m,d);
    return value;
  };
  const iso = value => value.toISOString().slice(0,10);
  const fromIso = value => new Date(value + 'T00:00:00Z');
  const today = () => {
    const now = new Date();
    return date(now.getFullYear(), now.getMonth(), now.getDate());
  };
  const display = value => value.split('-').reverse().join('/');
  const el = (tag, className, label) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (label) node.textContent = label;
    return node;
  };
  const button = (label, action, className) => {
    const node = el('button', className, label);
    node.type = 'button';
    node.addEventListener('click', action);
    return node;
  };
  const icon = (node, name) => {
    const paths = {down:'m5 8 5 5 5-5', calendar:'M5 3v4m10-4v4M3 9h14M3 5h14v12H3z', left:'m12 5-5 5 5 5', right:'m8 5 5 5-5 5'};
    const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
    svg.setAttribute('viewBox','0 0 20 20');
    svg.setAttribute('aria-hidden','true');
    const path = document.createElementNS(svg.namespaceURI,'path');
    path.setAttribute('d',paths[name]);
    svg.append(path);
    node.append(svg);
  };

  function position() {
    if (!opened) return;
    const {root, panel} = opened;
    if (!root.getClientRects().length || root.closest('[inert]')) return close();
    const rect = root.getBoundingClientRect();
    const vp = window.visualViewport;
    const x = vp?.offsetLeft || 0, y = vp?.offsetTop || 0;
    const width = vp?.width || innerWidth, height = vp?.height || innerHeight;
    const gutter = 8;
    const w = Math.min(width - 2*gutter, opened.calendar ? 336 : Math.max(235, rect.width));
    if (rect.bottom < y || rect.top > y + height) return close();
    const dock = document.querySelector('.portal-dock');
    const dockTop = dock?.getClientRects().length ? dock.getBoundingClientRect().top : Infinity;
    const lowerEdge = dockTop > rect.bottom ? Math.min(y+height,dockTop) : y+height;
    const below = lowerEdge - rect.bottom - 12, above = rect.top - y - 12;
    panel.style.width = w + 'px';
    const list = panel.querySelector('.ac-options');
    const desired = Math.min(360, panel.scrollHeight + (list ? list.scrollHeight-list.clientHeight : 0) + 2);
    const flip = below < desired && above > below;
    const room = Math.max(0, Math.min(360, flip ? above : below));
    panel.style.maxHeight = room + 'px';
    panel.style.left = Math.max(x+gutter, Math.min(rect.left, x+width-w-gutter)) + 'px';
    panel.style.top = (flip ? rect.top - panel.offsetHeight - 4 : rect.bottom + 4) + 'px';
    panel.dataset.side = flip ? 'above' : 'below';
  }
  function close(restore = false) {
    const state = opened;
    if (!state) return;
    opened = null;
    state.trigger.setAttribute('aria-expanded','false');
    state.focusNode.removeAttribute('aria-activedescendant');
    state.panel.querySelector('.ac-search')?.removeAttribute('aria-activedescendant');
    const panel = state.panel;
    const remove = () => {
      if (opened === state) return;
      if (panel.matches(':popover-open')) panel.hidePopover();
      panel.remove();
      if (closing === remove) closing = null;
    };
    if (restore && panel.animate && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
      panel.inert = true;
      state.exit = panel.animate([{opacity:1, transform:'none'}, {opacity:0, transform:'translateY(4px)'}],
        {duration:140,easing:'ease-out'});
      closing = remove;
      state.exit.finished.then(remove,() => {});
    } else remove();
    if (restore && state.root.isConnected) (state.calendar ? state.focusNode : state.trigger).focus({preventScroll:true});
  }
  function open(state) {
    if (opened === state) { close(true); return; }
    close();
    closing?.();
    opened = state;
    state.exit?.cancel();
    state.panel.inert = false;
    const modal = state.source.closest('dialog[open]');
    (modal || document.body).append(state.panel);
    if (state.panel.showPopover && !state.panel.matches(':popover-open')) state.panel.showPopover();
    state.trigger.setAttribute('aria-expanded','true');
    state.draw(true);
    position();
    state.focusPopup();
  }
  function commit(state, value) {
    const {source} = state;
    if (source.value !== value) {
      source.value = value;
      source.dispatchEvent(new Event('input',{bubbles:true}));
      source.dispatchEvent(new Event('change',{bubbles:true}));
    }
    state.sync();
  }
  function nameOf(source) {
    return source.getAttribute('aria-label') || Array.from(source.labels || [], label =>
      Array.from(label.childNodes).filter(n => n.nodeType === 3 || n.matches?.(':not(select,input,.ac-control,.employee-error)'))
        .map(n => n.textContent).join(' ').trim()).filter(Boolean).join(' ') || 'Pilihan';
  }
  function enhance(source) {
    if (controls.has(source)) return;
    const calendar = source.type === 'date';
    const root = el('span','ac-control');
    const trigger = button(null, () => open(state), 'ac-trigger');
    const panel = el('div','ac-panel');
    panel.id = 'ac-popup-' + ++sequence;
    if (panel.showPopover) panel.setAttribute('popover','manual');
    const name = nameOf(source);
    panel.setAttribute('aria-label',name);
    trigger.setAttribute('aria-expanded','false');
    trigger.setAttribute('aria-controls',panel.id);
    trigger.setAttribute('aria-haspopup',calendar ? 'dialog' : 'listbox');
    const input = calendar ? el('input','ac-date-text') : null;
    const focusNode = input || trigger;
    if (input) {
      input.type = 'text';
      input.inputMode = 'numeric';
      input.placeholder = source.dataset.placeholder || source.getAttribute('placeholder') || 'dd/mm/yyyy';
      input.autocomplete = 'off';
      input.setAttribute('aria-label',name + ' (dd/mm/yyyy)');
      trigger.setAttribute('aria-label','Buka kalender ' + name);
      root.append(input);
    }
    const valueLabel = calendar ? null : el('span','ac-value');
    if (valueLabel) trigger.append(valueLabel);
    icon(trigger,calendar ? 'calendar' : 'down');
    root.append(trigger);
    const error = el('small','ac-error');
    error.id = panel.id + '-error';
    error.hidden = true;
    root.append(error);
    const state = {source,root,panel,trigger,focusNode,calendar,input,name,valueLabel,error};
    controls.set(source,state);
    source.dataset.controlEnhanced = '1';
    source.tabIndex = -1;
    source.setAttribute('aria-hidden','true');
    source.after(root);
    if (calendar) calendarBehavior(state);
    else selectBehavior(state);
    const update = state.sync;
    state.sync = (force = false) => {
      const disabled = source.matches(':disabled') || source.readOnly;
      trigger.disabled = disabled;
      if (input) input.disabled = disabled;
      if (disabled && opened === state) close();
      const invalid = !disabled && (source.getAttribute('aria-invalid') === 'true'
        || source.classList.contains('is-invalid') || (state.checked && !source.validity.valid));
      root.classList.toggle('is-invalid',Boolean(invalid));
      focusNode.setAttribute('aria-invalid', String(Boolean(invalid)));
      const external = source.getAttribute('aria-describedby') || '';
      const hasError = invalid && !source.closest('form')?.noValidate && !source.validity.valid;
      error.hidden = !hasError;
      error.textContent = hasError ? source.validationMessage : '';
      const descriptions = [external, hasError ? error.id : ''].filter(Boolean).join(' ');
      if (descriptions) focusNode.setAttribute('aria-describedby',descriptions);
      else focusNode.removeAttribute('aria-describedby');
      focusNode.setAttribute('aria-required',String(source.required));
      update(force);
    };
    state.sync(true);
  }

  function selectBehavior(state) {
    const {source, trigger, panel, valueLabel, name} = state;
    trigger.setAttribute('role','combobox');
    const search = el('input','ac-search');
    search.type = 'search';
    const searchLabel = 'Cari ' + name.toLocaleLowerCase('id').replace(/\s*\/\s*/g, '/');
    search.placeholder = source.dataset.searchPlaceholder || searchLabel + '…';
    search.setAttribute('aria-label', searchLabel);
    const list = el('div','ac-options');
    list.id = panel.id + '-list';
    list.setAttribute('role','listbox');
    list.setAttribute('aria-label',name);
    search.setAttribute('role','combobox');
    search.setAttribute('aria-autocomplete','list');
    search.setAttribute('aria-expanded','true');
    search.setAttribute('aria-controls',list.id);
    trigger.setAttribute('aria-controls',list.id);
    panel.append(search,list);
    let entries = [], current = -1;
    const normalize = text => text.trim().replace(/\s+/g,' ').toLocaleLowerCase('id');
    function activate(index) {
      current = index;
      entries.forEach(({node}, i) => node.classList.toggle('is-active',i === index));
      const active = entries[index]?.node;
      const owner = search.hidden ? trigger : search;
      if (active) {
        owner.setAttribute('aria-activedescendant',active.id);
        if (active.offsetTop < list.scrollTop) list.scrollTop = active.offsetTop;
        if (active.offsetTop + active.offsetHeight > list.scrollTop + list.clientHeight)
          list.scrollTop = active.offsetTop + active.offsetHeight - list.clientHeight;
      } else owner.removeAttribute('aria-activedescendant');
    }
    state.draw = reset => {
      if (reset) search.value = '';
      search.hidden = !(source.options.length >= 6 || source.dataset.searchable === 'true' || source.hasAttribute('data-level'));
      const query = normalize(search.value);
      const words = query ? query.split(' ') : [];
      entries = [];
      const fragment = document.createDocumentFragment();
      let group, groupBox;
      for (const option of source.options) {
        if (option.hidden || option.closest('optgroup')?.hidden || (!option.value && source.required)) continue;
        const label = option.label || (option.value ? option.text : 'Hapus pilihan');
        if (!words.every(word => normalize(label).includes(word))) continue;
        const parent = option.closest('optgroup');
        if (parent !== group) {
          group = parent;
          groupBox = parent ? el('div','ac-group') : null;
          if (groupBox) {
            groupBox.setAttribute('role','group');
            groupBox.setAttribute('aria-label',parent.label);
            groupBox.append(el('div','ac-group-name',parent.label));
            fragment.append(groupBox);
          }
        }
        const row = button(null, () => { commit(state,option.value); close(true); }, 'ac-option');
        row.id = list.id + '-' + option.index;
        row.tabIndex = -1;
        row.setAttribute('role','option');
        row.setAttribute('aria-selected',String(option.selected));
        row.disabled = option.disabled || Boolean(parent?.disabled);
        const title = el('span');
        const pattern = words.map(word => word.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')).join('|');
        if (pattern) {
          const matched = new RegExp('(' + pattern + ')','giu');
          label.split(matched).forEach((part,i) => title.append(i%2 ? el('mark',null,part) : part));
        } else title.textContent = label;
        row.append(title,el('span','ac-tick',option.selected ? '✓' : ''));
        (groupBox || fragment).append(row);
        if (!row.disabled) entries.push({node:row,selected:option.selected});
      }
      if (!fragment.childNodes.length) fragment.append(el('p','ac-empty','Tidak ada pilihan yang cocok'));
      list.replaceChildren(fragment);
      activate(Math.max(0,entries.findIndex(option => option.selected)));
    };
    state.focusPopup = () => {
      if (!search.hidden && !matchMedia('(pointer: coarse)').matches) search.focus({preventScroll:true});
      else trigger.focus({preventScroll:true});
      activate(current);
    };
    state.sync = () => {
      const option = source.selectedOptions[0] || source.options[0];
      valueLabel.textContent = option?.label || source.dataset.placeholder || 'Pilih ' + name.toLocaleLowerCase('id');
      trigger.classList.toggle('ac-placeholder',!source.value);
      trigger.classList.toggle('ac-loading',source.dataset.loading === 'true');
      trigger.setAttribute('aria-label',name + ': ' + valueLabel.textContent);
      if (opened === state) { state.draw(false); position(); }
    };
    search.addEventListener('input', () => { state.draw(false); position(); });
    function keys(event) {
      if (event.isComposing) return;
      const key = event.key;
      if (opened !== state) {
        if (['ArrowDown','ArrowUp'].includes(key)) { event.preventDefault(); open(state); }
        return;
      }
      if (key === 'Tab') { close(document.activeElement !== trigger); return; }
      if (!['ArrowDown','ArrowUp','Home','End','Enter'].includes(key)) return;
      event.preventDefault();
      if (key === 'Enter') entries[current]?.node.click();
      else if (entries.length) activate(key === 'Home' ? 0 : key === 'End' ? entries.length-1
        : Math.min(entries.length-1,Math.max(0,current+(key === 'ArrowDown' ? 1 : -1))));
    }
    trigger.addEventListener('keydown',keys);
    panel.addEventListener('keydown',keys);
  }

  function calendarBehavior(state) {
    const {source,input,panel} = state;
    panel.setAttribute('role','dialog');
    let cursor, mode, lastValue;
    const min = () => source.min || '0001-01-01';
    const max = () => source.max || '9999-12-31';
    const allowed = value => value >= min() && value <= max();
    const clamp = value => fromIso(value < min() ? min() : value > max() ? max() : value);
    function choose(value) {
      if (value && !allowed(value)) return;
      source.setCustomValidity('');
      input.value = display(value);
      commit(state,value);
      close(true);
    }
    function manual() {
      const raw = input.value;
      const parts = raw.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
      const candidate = parts ? parts.slice(1).reverse().join('-') : '';
      const parsed = candidate ? fromIso(candidate) : null;
      const validDate = parsed && !isNaN(parsed) && iso(parsed) === candidate;
      const valid = validDate && allowed(candidate);
      source.setCustomValidity(!raw || valid ? '' : validDate ? 'Tanggal di luar rentang yang diizinkan.' : 'Isi tanggal dalam format dd/mm/yyyy.');
      commit(state,valid ? candidate : '');
    }
    input.addEventListener('input',event => {
      if (event.isComposing) return;
      const raw = input.value;
      const digits = raw.replace(/\D/g,'').slice(0,8);
      if (input.selectionStart === raw.length && event.inputType !== 'deleteContentBackward')
        input.value = [digits.slice(0,2),digits.slice(2,4),digits.slice(4)].filter(Boolean).join('/');
      manual();
    });
    input.addEventListener('blur',() => {
      if (input.value) { state.checked = true; state.sync(); }
    });
    state.sync = force => {
      if (force || source.value !== lastValue && !source.validity.customError) input.value = display(source.value);
      lastValue = source.value;
    };
    function shiftMonth(dir) {
      const year = cursor.getUTCFullYear(), month = cursor.getUTCMonth();
      const target = date(year,month+dir);
      const last = date(year,month+dir+1,0).getUTCDate();
      target.setUTCDate(Math.min(cursor.getUTCDate(),last));
      cursor = clamp(iso(target));
    }
    function render(focus = false) {
      const year = cursor.getUTCFullYear(), month = cursor.getUTCMonth();
      const selected = source.value;
      const header = el('div','ac-calendar-head');
      const yearBlock = Math.floor((year-1)/12)*12+1;
      const titles = el('div','ac-calendar-titles');
      const paging = dir => {
        if (mode === 'days') shiftMonth(dir);
        else cursor = clamp(iso(date(mode === 'years' ? yearBlock+dir*12 : year+dir, month)));
        render(true);
      };
      const prev = button(null,() => paging(-1),'ac-arrow');
      const next = button(null,() => paging(1),'ac-arrow');
      const unit = mode === 'days' ? 'bulan' : mode === 'months' ? 'tahun' : '12 tahun';
      prev.setAttribute('aria-label',unit + ' sebelumnya');
      next.setAttribute('aria-label',unit + ' berikutnya');
      icon(prev,'left'); icon(next,'right');
      const first = mode === 'days' ? date(year,month) : date(mode === 'years' ? yearBlock : year,0);
      const last = mode === 'days' ? date(year,month+1,0) : date(mode === 'years' ? yearBlock+11 : year,11,31);
      prev.disabled = iso(first) <= min();
      next.disabled = iso(last) >= max();
      if (mode === 'days') titles.append(button(months[month],() => { mode='months'; render(true); },'ac-heading'));
      titles.append(button(mode === 'years' ? yearBlock+'–'+Math.min(yearBlock+11,9999) : String(year),
        () => { mode = mode === 'years' ? 'months' : 'years'; render(true); },'ac-heading'));
      header.append(prev,titles,next);
      const grid = el('div',mode === 'days' ? 'ac-days' : 'ac-periods');
      const todayValue = iso(today());
      if (mode === 'days') {
        for (const day of ['Min','Sen','Sel','Rab','Kam','Jum','Sab']) grid.append(el('span','ac-weekday',day));
        const offset = first.getUTCDay();
        for (let index=0; index<42; index++) {
          const day = date(year,month,index-offset+1);
          const value = iso(day);
          const cell = button(String(day.getUTCDate()),() => choose(value),'ac-day');
          cell.disabled = !allowed(value);
          cell.dataset.day = value;
          cell.dataset.outside = String(day.getUTCMonth() !== month);
          cell.tabIndex = value === iso(cursor) ? 0 : -1;
          cell.setAttribute('aria-label',display(value));
          cell.setAttribute('aria-pressed',String(value === selected));
          if (value === todayValue) cell.setAttribute('aria-current','date');
          grid.append(cell);
        }
      } else {
        for (let index=0; index<12; index++) {
          const value = mode === 'years' ? yearBlock+index : index;
          const option = button(mode === 'years' ? String(value) : months[value],() => {
            cursor = clamp(iso(date(mode === 'years' ? value : year,mode === 'months' ? value : month)));
            mode = mode === 'years' ? 'months' : 'days';
            render(true);
          },'ac-day');
          const y = mode === 'years' ? value : year;
          const m = mode === 'months' ? value : 0;
          option.disabled = iso(date(y,m)) > max() || iso(date(y,mode === 'months' ? m+1 : 12,0)) < min();
          option.setAttribute('aria-pressed',String(value === (mode === 'years' ? year : month)));
          grid.append(option);
        }
      }
      const footer = el('div','ac-calendar-footer');
      if (mode === 'years') {
        const jump = el('input','ac-search');
        jump.type = 'text'; jump.inputMode = 'numeric'; jump.maxLength = 4;
        jump.placeholder = 'Contoh: 1995'; jump.setAttribute('aria-label','Lompat ke tahun');
        const jumpTo = () => {
          if (!/^\d{4}$/.test(jump.value)) { jump.focus(); return; }
          cursor = clamp(jump.value+'-01-01');
          mode = 'months';
          render(true);
        };
        jump.addEventListener('keydown', event => {
          if (event.key === 'Enter') { event.preventDefault(); jumpTo(); }
        });
        footer.append(jump,button('Lompat',jumpTo,'ac-heading'));
      } else {
        const clear = button('Hapus',() => choose(''),'ac-heading');
        clear.disabled = source.required || !input.value;
        const now = button('Hari ini',() => choose(todayValue),'ac-heading');
        now.disabled = !allowed(todayValue);
        footer.append(clear,now);
      }
      panel.replaceChildren(header,grid,footer);
      position();
      if (focus) (grid.querySelector('[tabindex="0"]') || grid.querySelector('[aria-pressed="true"]:not(:disabled)')
        || grid.querySelector('button:not(:disabled)'))?.focus({preventScroll:true});
    }
    state.draw = () => {
      mode = 'days';
      cursor = clamp(source.value || iso(today()));
      render();
    };
    state.focusPopup = () => panel.querySelector('[data-day][tabindex="0"]')?.focus({preventScroll:true});
    input.addEventListener('keydown', event => {
      if (event.key === 'ArrowDown' || event.key === 'F4') { event.preventDefault(); open(state); }
    });
    panel.addEventListener('keydown', event => {
      if (event.key === 'Tab') {
        const stops = [...panel.querySelectorAll('button:not(:disabled):not([tabindex="-1"]), input')];
        if ((event.shiftKey && event.target === stops[0]) || (!event.shiftKey && event.target === stops.at(-1))) {
          close();
          state.trigger.focus({preventScroll:true});
        }
        return;
      }
      if (!event.target.dataset.day) return;
      const offset = {ArrowLeft:-1, ArrowRight:1, ArrowUp:-7, ArrowDown:7}[event.key];
      if (!offset && !['PageUp','PageDown'].includes(event.key)) return;
      event.preventDefault();
      cursor = fromIso(event.target.dataset.day);
      if (offset) cursor = clamp(iso(date(cursor.getUTCFullYear(),cursor.getUTCMonth(),cursor.getUTCDate()+offset)));
      else shiftMonth(event.key === 'PageUp' ? -1 : 1);
      render(true);
    });
  }

  function scan(node) {
    if (node.nodeType !== Node.ELEMENT_NODE) return;
    if (node.matches(selector)) enhance(node);
    node.querySelectorAll(selector).forEach(enhance);
  }
  const sync = node => controls.get(node)?.sync();
  window.AntrianControls = {
    syncSelect:sync,
    focus(node) {
      sync(node);
      (controls.get(node)?.focusNode || node).focus();
    }
  };
  scan(document.body);
  new MutationObserver(records => {
    const changed = new Set();
    for (const record of records) {
      if (record.type === 'childList') record.addedNodes.forEach(scan);
      const node = record.target.nodeType === Node.ELEMENT_NODE ? record.target : record.target.parentElement;
      const source = node?.closest(selector);
      if (source && controls.has(source)) changed.add(source);
      if (node?.matches('fieldset') && record.attributeName === 'disabled') node.querySelectorAll(selector).forEach(item => changed.add(item));
    }
    changed.forEach(sync);
    if (opened && (!opened.root.isConnected || !opened.root.getClientRects().length || opened.root.closest('[inert]'))) close();
  }).observe(document.body,{subtree:true,childList:true,characterData:true,attributes:true,
    attributeFilter:['disabled','hidden','inert','readonly','required','aria-invalid','aria-describedby','class','selected','label','data-loading','min','max','value']});
  for (const event of ['change','input']) document.addEventListener(event,e => sync(e.target));
  document.addEventListener('reset',event => queueMicrotask(() => {
    if (event.defaultPrevented) return;
    event.target.querySelectorAll(selector).forEach(node => {
      const state = controls.get(node);
      if (!state) return;
      state.checked = false;
      node.removeAttribute('aria-invalid');
      if (state.calendar) node.setCustomValidity('');
      state.sync(true);
    });
    close();
  }));
  let firstInvalid = false;
  document.addEventListener('invalid',event => {
    const state = controls.get(event.target);
    if (state) {
      event.preventDefault();
      state.checked = true;
      state.sync();
    }
    if (!firstInvalid) {
      firstInvalid = true;
      setTimeout(() => {
        firstInvalid = false;
        if (state) {
          close();
          state.focusNode.focus();
        }
      },0);
    }
  },true);
  document.addEventListener('click',event => {
    if (!opened || opened.root.contains(event.target) || opened.panel.contains(event.target)) return;
    close();
  },true);
  document.addEventListener('click',event => {
    if (event.target.closest('button,input,select,textarea,a')) return;
    const state = controls.get(event.target.closest('label')?.control);
    if (state) { event.preventDefault(); state.focusNode.focus(); }
  });
  document.addEventListener('keydown',event => {
    if (event.key !== 'Escape' || !opened) return;
    event.preventDefault();
    event.stopPropagation();
    close(true);
  },true);
  document.addEventListener('focusin',event => {
    if (opened && !opened.root.contains(event.target) && !opened.panel.contains(event.target)) close();
  });
  document.addEventListener('scroll',event => {
    if (opened && !opened.panel.contains(event.target)) position();
  },{capture:true,passive:true});
  window.addEventListener('resize',position);
  window.visualViewport?.addEventListener('resize',position);
  window.visualViewport?.addEventListener('scroll',position);
})();

