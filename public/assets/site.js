/* Optional: every page works without it. TEXTS, written before this file by the server, has the
   texts in the language of the page.
   1. Suggestions of the search in a dialog (⌘K, Ctrl+K or /), and recent searches, only in this browser.
   2. Relative times, the song that plays now and one radio station at a time.
   3. Help on hover, and menus that close with Escape or a click outside. */
(() => {
  'use strict';
  const BASE = document.currentScript.dataset.base;
  const SEARCH = `${BASE}search/`;
  const all = (selector, root = document) => [...root.querySelectorAll(selector)];
  const fill = (text, q) => text.replace('{q}', q);

  function element(tag, properties = {}, ...children) {
    const node = Object.assign(document.createElement(tag), properties);
    node.append(...children);
    return node;
  }

  /* ---- 1. Search ---- */
  const RECENT = 'ml-recent-searches';

  function recent() {
    try { return JSON.parse(localStorage.getItem(RECENT)) || []; } catch { return []; }
  }

  function remember(text) {
    const q = text.trim();
    if (!q) return;
    try { localStorage.setItem(RECENT, JSON.stringify([q, ...recent().filter((r) => r !== q)].slice(0, 5))); } catch { /* No storage */ }
  }

  function forget() {
    try { localStorage.removeItem(RECENT); } catch { /* No storage */ }
  }

  const address = (q) => `${SEARCH}?q=${encodeURIComponent(q)}`;
  const pageField = document.getElementById('sq');
  if (pageField) remember(pageField.defaultValue);
  const card = document.querySelector('[data-recent]');
  if (card && recent().length) {
    card.querySelector('ul').append(...recent().map((q) => element('li', {},
      element('a', { href: address(q), title: fill(TEXTS.again, q), textContent: q }))));
    card.querySelector('button').addEventListener('click', () => { forget(); card.hidden = true; });
    card.hidden = false;
  }

  function palette() {
    const input = element('input', { id: 'palette-q', name: 'q', type: 'search', autocomplete: 'off', maxLength: 100, placeholder: TEXTS.placeholder });
    const list = element('div', { id: 'palette-list', role: 'listbox', ariaLabel: TEXTS.results });
    const extra = element('div', { className: 'palette-extra' });
    const status = element('p', { className: 'vh', role: 'status' });
    const key = (name) => element('kbd', { textContent: name });
    const form = element('form', { className: 'palette-form', role: 'search', action: SEARCH },
      element('label', { className: 'vh', htmlFor: 'palette-q', textContent: TEXTS.label }), input, key('Esc'));
    const dialog = element('dialog', { className: 'palette', ariaLabel: TEXTS.title }, form,
      element('div', { className: 'palette-body' }, list, extra), status,
      element('p', { className: 'palette-keys' },
        element('span', {}, key('↑'), ' ', key('↓'), ` ${TEXTS.move}`),
        element('span', {}, key('Enter'), ` ${TEXTS.open}`),
        element('span', {}, key('⌘K'), ` ${TEXTS.or} `, key('/'), ` ${TEXTS.open_search}`),
        element('span', { textContent: TEXTS.privacy })));
    const attributes = { role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': 'palette-list' };
    Object.entries(attributes).forEach(([name, value]) => input.setAttribute(name, value));
    document.body.append(dialog);

    const known = new Map();
    let options = [];
    let active = -1;
    let timer;
    let request;

    function select(i) {
      active = i;
      options.forEach((option, j) => option.setAttribute('aria-selected', String(j === i)));
      if (i < 0) {
        input.removeAttribute('aria-activedescendant');
        return;
      }
      input.setAttribute('aria-activedescendant', options[i].id);
      options[i].scrollIntoView({ block: 'nearest' });
    }

    function show(found, more = [], summary = '') {
      list.replaceChildren(...found);
      extra.replaceChildren(...more);
      options = all('[role=option]', list);
      input.setAttribute('aria-expanded', String(options.length > 0));
      status.textContent = summary;
      select(options.length ? 0 : -1);
    }

    function showRecent() {
      const buttons = recent().map((q) => {
        const button = element('button', { type: 'button', title: fill(TEXTS.again, q), textContent: q });
        button.addEventListener('click', () => { input.value = q; update(); input.focus(); });
        return element('li', {}, button);
      });
      if (!buttons.length) {
        show([]);
        return;
      }
      const clear = element('button', { type: 'button', className: 'linkbtn', title: TEXTS.clear_title, textContent: TEXTS.clear });
      clear.addEventListener('click', () => { forget(); showRecent(); input.focus(); });
      show([], [element('h2', { className: 'overline', textContent: TEXTS.recent }), element('ul', {}, ...buttons), clear]);
    }

    function render(q, data) {
      let count = 0;
      const groups = data.groups.map((group) => element('div', { className: 'palette-group', role: 'group', ariaLabel: group.name },
        element('span', { className: 'overline', ariaHidden: 'true', textContent: group.name }),
        ...group.items.map(([name, detail, url]) => {
          const option = element('div', { id: `option-${count++}`, role: 'option' },
            element('span', { textContent: name }), element('span', { className: 'm', textContent: detail }));
          option.dataset.url = url;
          option.addEventListener('click', () => go(option));
          return option;
        })));
      const more = [];
      if (!count) {
        more.push(element('div', { className: 'empty' }, element('p', {}, element('strong', { textContent: fill(TEXTS.none, q) })), element('p', { textContent: TEXTS.none_hint })));
      } else if (data.more) {
        const link = element('a', { className: 'allres', href: address(q), title: TEXTS.all_title, textContent: fill(TEXTS.all, q) });
        link.addEventListener('click', () => remember(q));
        more.push(link);
      }
      show(groups, more, data.summary);
    }

    async function search(q) {
      request?.abort();
      request = new AbortController();
      try {
        const answer = await fetch(`${address(q)}&format=json`, { signal: request.signal });
        if (!answer.ok) throw new Error(answer.status);
        known.set(q, await answer.json());
        if (input.value.trim() === q) render(q, known.get(q));
      } catch (error) {
        if (error.name !== 'AbortError') show([], [element('p', { className: 'empty', textContent: TEXTS.error })], TEXTS.error);
      }
    }

    function update() {
      const q = input.value.trim();
      clearTimeout(timer);
      if (!q) showRecent();
      else if (known.has(q)) render(q, known.get(q));
      else timer = setTimeout(search, 120, q);
    }

    function go(option) {
      remember(input.value);
      location.href = option.dataset.url;
    }

    function open(text = '') {
      if (dialog.open) return;
      input.value = text;
      dialog.showModal();
      input.focus();
      update();
    }

    input.addEventListener('input', update);
    input.addEventListener('keydown', (event) => {
      const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
      if (step && options.length) {
        event.preventDefault();
        select((active + step + options.length) % options.length);
      } else if (event.key === 'Enter' && active >= 0) {
        event.preventDefault();
        go(options[active]);
      }
    });
    form.addEventListener('submit', () => remember(input.value));
    dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });

    document.addEventListener('keydown', (event) => {
      const typing = event.target.closest?.('input, textarea, select, [contenteditable]');
      const command = event.metaKey || event.ctrlKey;
      if ((command && event.key.toLowerCase() === 'k') || (event.key === '/' && !typing && !command && !event.altKey)) {
        event.preventDefault();
        open();
      }
    });
    document.querySelector('.search-link').addEventListener('click', (event) => { event.preventDefault(); open(); });
    const top = document.getElementById('top-q');
    top.addEventListener('click', () => open(top.value));
    top.addEventListener('keydown', (event) => {
      if (event.key.length === 1 && !event.metaKey && !event.ctrlKey && !event.altKey) {
        event.preventDefault();
        open(top.value + event.key);
      }
    });
  }
  palette();

  /* ---- 2. What plays, and when ---- */
  const relative = new Intl.RelativeTimeFormat(document.documentElement.lang, { numeric: 'auto' });

  function times() {
    all('time[data-ago]').forEach((time) => {
      const seconds = (Date.parse(time.dateTime) - Date.now()) / 1000;
      if (Math.abs(seconds) >= 86400 * 30) return;
      const [size, unit] = [[86400, 'day'], [3600, 'hour'], [60, 'minute']]
        .find(([least]) => Math.abs(seconds) >= least) || [Infinity, 'second'];
      time.title ||= time.textContent;
      time.textContent = relative.format(Math.round(seconds / size), unit);
    });
  }

  const equalizer = () => element('span', { className: 'eq', ariaHidden: 'true' }, element('i'), element('i'), element('i'));

  function mark(place, before) {
    place.classList.add('np-on');
    before.before(equalizer());
  }

  function unmark(place) {
    place.classList.remove('np-on');
    place.querySelector('.eq')?.remove();
  }

  /* The rows and the page of the song that plays */
  let playing = null;
  function markSong(path) {
    if (path === playing) return;
    playing = path;
    all('.np-on:not([data-station])').forEach(unmark);
    if (!path) return;
    all('.rows li, .tracks li, tbody tr').forEach((row) => {
      const link = all('a[href*="/song/"]', row).find((a) => a.pathname === path);
      if (link) mark(row, link);
    });
    const header = document.querySelector('[data-song]');
    if (header && location.pathname === path) {
      header.classList.add('np-on');
      header.querySelector('h1').prepend(equalizer());
    }
  }

  const isOwner = () => {
    try { return localStorage.getItem('own') !== null; } catch { return false; }
  };

  async function refresh() {
    if (document.hidden) return;
    try {
      // The analytics only count the visitors who ask for this, and not the owner (docs/analytics.md).
      const answer = await fetch(`${BASE}nowplaying${isOwner() ? '?own' : ''}`);
      if (!answer.ok) return;
      const now = new DOMParser().parseFromString(await answer.text(), 'text/html').querySelector('[data-nowplaying]');
      document.querySelector('[data-nowplaying]')?.replaceWith(now);
      markSong(now.dataset.nowplaying === 'live' ? now.querySelector('a.t')?.pathname : null);
      times();
    } catch { /* Without connection, the page stays as it is */ }
  }
  times();
  setInterval(times, 60000);
  refresh();
  document.addEventListener('visibilitychange', refresh);
  if (document.querySelector('[data-nowplaying], [data-song], a[href*="/song/"]')) setInterval(refresh, 60000);

  const players = all('[data-station] audio');
  players.forEach((player) => {
    const station = player.closest('[data-station]');
    player.addEventListener('play', () => {
      players.filter((other) => other !== player).forEach((other) => other.pause());
      if (!station.classList.contains('np-on')) mark(station, station.querySelector('.t'));
    });
    ['pause', 'ended', 'error'].forEach((event) => player.addEventListener(event, () => unmark(station)));
  });

  /* ---- 3. Help and menus ---- */
  if (matchMedia('(hover: hover)').matches) {
    all('button[popovertarget]').forEach((button) => {
      const help = document.getElementById(button.getAttribute('popovertarget'));
      if (!help.showPopover) return;
      let timer;
      const show = () => { clearTimeout(timer); if (!help.matches(':popover-open')) help.showPopover(); };
      const hide = () => { timer = setTimeout(() => { if (help.matches(':popover-open')) help.hidePopover(); }, 250); };
      [button, help].forEach((node) => {
        node.addEventListener('mouseenter', show);
        node.addEventListener('mouseleave', hide);
      });
    });
  }

  const closeMenus = (except) => all('.mainnav details[open]').forEach((menu) => { menu.open = menu === except; });
  document.addEventListener('click', (event) => closeMenus(event.target.closest('.mainnav details')));
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    document.activeElement.closest('.mainnav details[open]')?.querySelector('summary').focus();
    closeMenus(null);
  });
})();
