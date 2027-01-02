/* Optional: every page works without it. TEXTS, written before this file by the server, has the
   texts in the language of the page.
   1. Suggestions of the search in a dialog (⌘K, Ctrl+K or /), and recent searches, only in this browser.
   2. Relative times, the song that plays now and one radio station at a time.
   3. Help on hover, and menus that close with Escape or a click outside.
   4. Lists that change their order, and combinations, without loading the whole page.
   5. Comments and votes, without leaving the page.
   6. A player that stays in its corner while other pages are opened.
   7. What the owner plays, which counts as what Music plays. */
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
  function searches() {
    const pageField = document.getElementById('sq');
    if (pageField) remember(pageField.defaultValue);
    const card = document.querySelector('[data-recent]');
    if (!card || !recent().length) return;
    card.querySelector('ul').append(...recent().map((q) => element('li', {},
      element('a', { href: address(q), title: fill(TEXTS.again, q), textContent: q }))));
    card.querySelector('button').addEventListener('click', () => { forget(); card.hidden = true; });
    card.hidden = false;
  }
  searches();

  function palette() {
    const input = element('input', { id: 'palette-q', name: 'q', type: 'search', autocomplete: 'off', maxLength: 100, placeholder: TEXTS.placeholder });
    const list = element('div', { id: 'palette-list', role: 'listbox', ariaLabel: TEXTS.results });
    const extra = element('div', { className: 'palette-extra' });
    const status = element('p', { className: 'spoken', role: 'status' });
    const key = (name) => element('kbd', { textContent: name });
    const form = element('form', { className: 'palette-form', action: SEARCH },
      element('label', { htmlFor: 'palette-q', textContent: TEXTS.title }), input, key('Esc'));
    const dialog = element('dialog', { className: 'palette', ariaLabel: TEXTS.title }, element('search', {}, form),
      element('div', { className: 'palette-body' }, list, extra), status,
      element('p', { className: 'palette-keys' },
        element('span', {}, key('Enter'), ` ${TEXTS.enter}`),
        element('span', {}, key('↑'), ' ', key('↓'), ` ${TEXTS.move}`),
        element('span', {}, key('↑↓'), ' + ', key('Enter'), ` ${TEXTS.open}`),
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
      // Enter opens the page with all the results, unless the arrows have marked one.
      select(-1);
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
            element('span', { textContent: name }), element('span', { className: 'note', textContent: detail }));
          option.dataset.url = url;
          option.addEventListener('click', () => go(option));
          return option;
        })));
      const more = [];
      if (!count) {
        more.push(element('div', { className: 'empty' }, element('p', {}, element('strong', { textContent: fill(TEXTS.none, q) })), element('p', { textContent: TEXTS.none_hint })));
      }
      const link = element('a', { className: 'allres', href: address(q), title: TEXTS.all_title, textContent: fill(TEXTS.all, q) });
      link.addEventListener('click', () => remember(q));
      more.push(link);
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
      open(option.dataset.url);
    }

    function ask(text = '') {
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
        select(active < 0 ? (step > 0 ? 0 : options.length - 1) : (active + step + options.length) % options.length);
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
        ask();
      }
    });
    document.querySelector('.search-link').addEventListener('click', (event) => { event.preventDefault(); ask(); });
    const top = document.getElementById('top-q');
    top.addEventListener('click', () => ask(top.value));
    top.addEventListener('keydown', (event) => {
      if (event.key.length === 1 && !event.metaKey && !event.ctrlKey && !event.altKey) {
        event.preventDefault();
        ask(top.value + event.key);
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

  const note = () => element('span', { className: 'playing', ariaHidden: 'true', textContent: '♪' });

  function mark(place, before) {
    place.classList.add('np-on');
    before.before(note());
  }

  function unmark(place) {
    place.classList.remove('np-on');
    place.querySelector('.playing')?.remove();
  }

  /* The rows and the page of the song that plays */
  let playing = null;
  function markSong(path) {
    if (path === playing) return;
    playing = path;
    all('.np-on:not([data-station])').forEach(unmark);
    if (!path) return;
    all('.rows li, .tracks li, tbody tr').forEach((row) => {
      const link = all('a[href*="/song/"]:not(.play)', row).find((a) => a.pathname === path);
      if (link) mark(row, link);
    });
    const header = document.querySelector('[data-song]');
    if (header && location.pathname === path) {
      header.classList.add('np-on');
      header.querySelector('h1').prepend(note());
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
      markSong(now.dataset.nowplaying === 'live' ? now.querySelector('a.title')?.pathname : null);
      times();
    } catch { /* Without connection, the page stays as it is */ }
  }
  times();
  setInterval(times, 60000);
  refresh();
  document.addEventListener('visibilitychange', refresh);
  setInterval(() => { if (document.querySelector('[data-nowplaying], [data-song], a[href*="/song/"]')) refresh(); }, 60000);

  /* Only one thing plays at a time. */
  document.addEventListener('play', ({ target: player }) => {
    all('audio').filter((other) => other !== player).forEach((other) => other.pause());
    if (!player.closest('.docked')) close();
    const station = player.closest('[data-station]');
    if (station && !station.classList.contains('np-on')) mark(station, station.querySelector('.title'));
  }, true);
  ['pause', 'ended', 'error'].forEach((name) => document.addEventListener(name, ({ target }) => {
    const station = target.closest?.('[data-station]');
    if (station && target.nodeName === 'AUDIO') unmark(station);
  }, true));

  // A station that does not answer
  const about = (target, text) => {
    const status = target.nodeName === 'AUDIO' && target.closest('.player')?.querySelector('[role=status]');
    if (status) status.textContent = text;
  };
  document.addEventListener('error', ({ target }) => about(target, TEXTS.no_station), true);
  document.addEventListener('playing', ({ target }) => about(target, ''), true);

  // Songs of the Mac. The first one can take some seconds, because the Mac has to send it.
  const reasons = { away: TEXTS.away, full: TEXTS.full, late: TEXTS.late, file: TEXTS.no_file, access: TEXTS.no_access };
  const inQueue = (target) => (target.nodeName === 'AUDIO' ? target.closest('.queue') : null);
  const tell = (queue, text) => { queue.querySelector('[role=status]').textContent = text; };
  // With one byte asked for, the song gets ready on the server.
  const prepare = (address) => fetch(address, { headers: { Range: 'bytes=0-0' } });

  /* Gives the song of a queue to an element that the browser already lets play without being pressed again. */
  function hand(player, queue) {
    const next = queue.querySelector('audio');
    ['src', 'aria-label', 'data-next', 'data-heard'].forEach((name) => {
      if (next.hasAttribute(name)) player.setAttribute(name, next.getAttribute(name));
      else player.removeAttribute(name);
    });
    next.replaceWith(player);
  }

  async function playNext(queue, address) {
    try {
      const page = new DOMParser().parseFromString(await (await fetch(address)).text(), 'text/html');
      const part = document.adoptNode(page.querySelector('.queue'));
      const old = queue.querySelector('audio');
      hand(old, part);
      queue.replaceWith(part);
      await old.play();
    } catch (error) {
      if (!['AbortError', 'NotAllowedError', 'NotSupportedError'].includes(error.name)) location.href = address;
    }
  }
  const listen = (event, act) => document.addEventListener(event, ({ target }) => {
    const queue = inQueue(target);
    if (queue) act(queue, target);
  }, true);
  listen('play', (queue, player) => { if (player.readyState < 2) tell(queue, TEXTS.asking); });
  listen('playing', (queue) => tell(queue, ''));
  listen('ended', (queue) => { const next = queue.querySelector('[rel=next]'); if (next) playNext(queue, next.href); });
  listen('timeupdate', (queue, player) => {
    if (player.dataset.next && player.duration - player.currentTime < 40) {
      prepare(player.dataset.next).catch(() => {});
      delete player.dataset.next;
    }
  });
  listen('error', async (queue, player) => {
    try {
      const answer = await prepare(player.src);
      tell(queue, answer.ok ? TEXTS.no_file : reasons[(await answer.json()).error] ?? TEXTS.no_file);
    } catch { tell(queue, TEXTS.late); }
  });
  document.addEventListener('click', (event) => {
    const link = event.target.closest('.queue .pills a');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    playNext(link.closest('.queue'), link.href);
  });

  /* ---- 3. Help and menus ---- */
  function helps(root) {
    // Beside its button, in the browsers whose styles cannot do it.
    all(CSS.supports('position-area', 'top') ? 'none' : '.pop', root).forEach((help) => help.addEventListener('toggle', () => {
      const box = document.querySelector(`[popovertarget=${help.id}]`).getBoundingClientRect();
      const top = box.top - help.offsetHeight - 8;
      help.style.cssText = `inset:auto;margin:0;top:${top < 8 ? box.bottom + 8 : top}px;left:${Math.max(8, box.right - help.offsetWidth)}px`;
    }));
    if (!matchMedia('(hover: hover)').matches) return;
    all('button[popovertarget]', root).forEach((button) => {
      const help = document.getElementById(button.getAttribute('popovertarget'));
      if (!help.showPopover) return;
      let timer;
      const show = () => { clearTimeout(timer); if (!help.matches(':popover-open')) help.showPopover({ source: button }); };
      const hide = () => { timer = setTimeout(() => { if (help.matches(':popover-open')) help.hidePopover(); }, 250); };
      [button, help].forEach((node) => {
        node.addEventListener('mouseenter', show);
        node.addEventListener('mouseleave', hide);
      });
    });
  }

  helps(document);

  const closeMenus = (except) => all('.mainnav details[open]').forEach((menu) => { menu.open = menu === except; });
  document.addEventListener('click', (event) => closeMenus(event.target.closest('.mainnav details')));
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    document.activeElement.closest('.mainnav details[open]')?.querySelector('summary').focus();
    closeMenus(null);
  });

  /* ---- 4. Lists and combinations ---- */
  let loading;

  /* Changes the part of the page that the selector says for the one of another address. */
  async function change(selector, address) {
    loading?.abort();
    loading = new AbortController();
    document.querySelector(selector).setAttribute('aria-busy', 'true');
    try {
      const answer = await fetch(address, { signal: loading.signal });
      if (!answer.ok) throw new Error(answer.status);
      const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
      const part = document.adoptNode(page.querySelector(selector));
      document.querySelector(selector).replaceWith(part);
      helps(part);
      times();
      const path = playing;
      playing = null;
      markSong(path);
      return { part, page, address: answer.url };
    } catch (error) {
      if (error.name !== 'AbortError') location.href = address;
      return null;
    }
  }

  const target = (form, button) => {
    const address = new URL(form.action);
    address.search = new URLSearchParams(new FormData(form, button));
    return address;
  };

  async function combine(address, field, isNew = true) {
    const result = await change('#main', address);
    if (!result) return;
    if (isNew) history.pushState({ combine: true }, '', result.address);
    document.title = result.page.title;
    // The choice of language goes back to this combination.
    const choices = result.page.querySelector('.prefs');
    if (choices) document.querySelector('.prefs')?.replaceWith(document.adoptNode(choices));
    document.querySelector(`#combine [name=${field}]`)?.focus({ preventScroll: !isNew });
  }

  /* The box of the genres stays in its page, and each field only offers what has songs with the others. */
  async function narrow(field) {
    const address = target(field.form);
    address.pathname = location.pathname;
    const result = await change('#mix', address);
    result?.part.querySelector(`[name=${field.name}]`)?.focus({ preventScroll: true });
  }

  document.addEventListener('submit', async (event) => {
    const { target: form, submitter } = event;
    if (form.id === 'combine') {
      event.preventDefault();
      combine(target(form, submitter), submitter?.name === 'add' ? submitter.value.split(':')[0] : 'genre');
    } else if (form.matches('.list') && submitter) {
      event.preventDefault();
      const place = all('[name$=sort]', form).indexOf(submitter);
      const result = await change(`#${form.id}`, target(form, submitter));
      if (result) all('[name$=sort]', result.part)[place]?.focus({ preventScroll: true });
    }
  });
  document.addEventListener('change', (event) => {
    const { target: field } = event;
    if (field.matches('#combine select')) combine(target(field.form), field.name);
    if (field.matches('#mix select')) narrow(field);
  });
  document.addEventListener('click', async (event) => {
    // The other pages of a list in an order that is not in the address. The rest have their own address.
    // And the parts of the map.
    const link = event.target.closest('.list .pager a[href*="?"], .map .seg a');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const result = await change(`#${link.closest('.list, .map').id}`, link.href);
    if (!result) return;
    if (link.closest('.map')) {
      result.part.querySelector('.seg [aria-current]')?.focus({ preventScroll: true });
      return;
    }
    if (link.closest('.sort')) {
      result.part.querySelector('.sort a')?.focus({ preventScroll: true });
      return;
    }
    result.part.scrollIntoView();
    result.part.querySelector('.pager [aria-current]')?.focus({ preventScroll: true });
  });
  const combining = () => { if (document.getElementById('combine')) history.replaceState({ ...history.state, combine: true }, ''); };
  combining();
  addEventListener('popstate', ({ state }) => {
    if (state?.combine && document.getElementById('combine')) combine(location.href, 'genre', false);
    else if (state) swap(location.href, state.top ?? 0);
  });

  /* ---- 5. Comments and votes ---- */
  const load = async (address, options) => new DOMParser().parseFromString(await (await fetch(address, options)).text(), 'text/html');

  /* The form of a comment, or what the server says about it, as a part of this page. */
  function embed(page) {
    const part = document.adoptNode(page.getElementById('write'));
    const heading = part.querySelector('h1');
    part.className = 'inner';
    heading.replaceWith(element('h3', { id: heading.id, tabIndex: -1, textContent: heading.textContent }));
    part.querySelectorAll(':scope > p > a').forEach((link) => link.parentNode.remove());
    return part;
  }

  document.addEventListener('submit', async (event) => {
    const { target: form, submitter } = event;
    const isAsked = form.id === 'comment-on';
    const isSent = Boolean(form.closest('#comments #write'));
    if (!isAsked && !isSent) return;
    event.preventDefault();
    const address = isAsked ? target(form, submitter) : form.action;
    try {
      if (submitter) submitter.disabled = isSent;
      const page = await load(address, isAsked ? {} : { method: 'POST', body: new FormData(form) });
      if (!page.getElementById('write')) {
        // The owner's comments are published at once.
        location.reload();
        return;
      }
      const part = embed(page);
      const old = document.getElementById('write');
      if (isSent) old.replaceWith(part);
      else {
        old?.remove();
        submitter.parentNode.after(part);
      }
      (part.querySelector('[aria-invalid]') || part.querySelector(isAsked ? 'input:not([type=hidden])' : 'h3')).focus();
    } catch {
      if (isAsked) location.href = address;
      else form.submit();
    }
  });

  document.addEventListener('submit', async (event) => {
    const { target: form, submitter } = event;
    if (form.method !== 'post' || !form.action.endsWith('/votes/') || !submitter) return;
    event.preventDefault();
    // Read before, because a button that is off is not sent.
    const body = new FormData(form, submitter);
    submitter.disabled = true;
    try {
      const page = await load(form.action, { method: 'POST', body });
      form.querySelector('[role=status]').textContent = page.getElementById('voted').textContent;
      // With its new number of votes, when they are shown.
      const same = all('.ranked [name=song]', page).find((button) => button.value === submitter.value);
      if (same && form.querySelector('.ranked')) submitter.replaceChildren(...same.childNodes);
    } catch { location.href = form.action; }
  });

  /* ---- 6. The player that stays ---- */
  const dock = () => document.querySelector('.docked');
  const playingHere = () => all('main :is(.queue, .player) audio').find((audio) => !audio.paused);

  let pressed = null;
  let asking = null;
  function close() {
    asking?.abort();
    // What is taken away from the page does not say that it has stopped.
    if (on && dock()?.contains(on.player)) silent();
    dock()?.remove();
  }

  /* Puts a player over the foot, where no page takes it away: a frame that is moved starts again. */
  const place = (player) => document.querySelector('.foot').before(player);

  function playVideo(button) {
    close();
    all('audio').forEach((audio) => audio.pause());
    const player = document.importNode(button.parentNode.nextElementSibling.content.firstElementChild, true);
    const frame = player.querySelector('iframe');
    frame.src = button.value + (frame.dataset.heard ? '&enablejsapi=1' : '');
    frame.addEventListener('load', () => askVideo(frame));
    place(player);
  }

  const corner = (audio) => element('aside', { className: 'docked', ariaLabel: audio.getAttribute('aria-label') });

  /* Plays the song, album or station of an image, with the player of its page. */
  async function playImage(link) {
    pressed = link;
    asking?.abort();
    asking = new AbortController();
    // Safari only lets an element play later if it is loaded while the link is pressed.
    const audio = element('audio', { controls: true, preload: 'none' });
    audio.load();
    const address = new URL(link.href);
    address.searchParams.set('play', 1);
    try {
      const answer = await fetch(address, { signal: asking.signal });
      const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
      const queue = page.querySelector(':is(.queue, .player):has(audio)');
      const button = page.querySelector('.plays button');
      if (queue) {
        close();
        hand(audio, queue);
        const player = corner(audio);
        player.append(queue);
        place(player);
        await audio.play();
      } else if (button) playVideo(button);
      else open(link.href);
    } catch (error) {
      if (!['AbortError', 'NotAllowedError', 'NotSupportedError'].includes(error.name)) open(link.href);
    }
  }

  /* Takes what plays in the page to the corner. */
  function carry() {
    const audio = playingHere();
    if (!audio) return;
    close();
    const player = corner(audio);
    const queue = audio.closest('.queue, .player');
    place(player);
    if (player.moveBefore) player.moveBefore(queue, null);
    else player.append(queue);
    if (audio.paused) audio.play().catch(() => {});
  }

  /* Changes everything but the player for another page. */
  async function swap(address, top = null) {
    loading?.abort();
    loading = new AbortController();
    document.getElementById('main').setAttribute('aria-busy', 'true');
    try {
      const answer = await fetch(address, { signal: loading.signal });
      const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
      const kind = (root) => root.documentElement.lang + root.querySelector('link[rel=stylesheet]')?.getAttribute('href');
      if (kind(page) !== kind(document)) throw new Error(address);
      carry();
      const url = new URL(answer.url);
      url.hash = new URL(address).hash;
      if (top === null) {
        history.replaceState({ ...history.state, top: scrollY }, '');
        history.pushState({ top: 0 }, '', url);
      }
      document.querySelector('.subnav')?.remove();
      const subnav = page.querySelector('.subnav');
      if (subnav) document.querySelector('.top').after(subnav);
      ['.own-bar', '.mainnav', '#main', '.foot'].forEach((part) => {
        const next = page.querySelector(part);
        if (next) document.querySelector(part)?.replaceWith(next);
      });
      document.title = page.title;
      document.body.className = page.body.className;
      document.body.setAttribute('style', page.body.getAttribute('style') || '');
      document.getElementById('top-q').value = page.getElementById('top-q').value;
      all('dialog[open]').forEach((dialog) => dialog.close());
      searches();
      combining();
      helps(document.getElementById('main'));
      times();
      playing = null;
      refresh();
      document.dispatchEvent(new Event('page'));
      const heading = document.querySelector('#main h1') || document.getElementById('main');
      heading.tabIndex = -1;
      heading.focus({ preventScroll: true });
      const part = url.hash && document.getElementById(decodeURIComponent(url.hash.slice(1)));
      if (part) part.scrollIntoView();
      else scrollTo({ top: top ?? 0, behavior: 'instant' });
    } catch (error) {
      if (error.name !== 'AbortError') location.href = address;
    }
  }

  /* Whether a page can be opened around the player. The panel, the editor and the files cannot. */
  function canStay(address) {
    const { origin, pathname, searchParams } = new URL(address);
    return Boolean(dock() || playingHere()) && origin === location.origin && pathname.startsWith(BASE) && pathname.endsWith('/')
      && !pathname.startsWith(`${BASE}admin/`) && !searchParams.has('edit') && !searchParams.has('hl')
      && !new URLSearchParams(location.search).has('edit');
  }

  function open(address) {
    const { href } = new URL(address, location.href);
    if (canStay(href)) swap(href);
    else location.href = href;
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest('.plays button, .docked .close');
    if (button?.matches('.close')) {
      close();
      (pressed?.isConnected ? pressed : document.querySelector('.plays button'))?.focus({ preventScroll: true });
    } else if (button) {
      pressed = button;
      playVideo(button);
    }
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (link.matches('.play')) {
      event.preventDefault();
      playImage(link);
      return;
    }
    const isPart = link.hash && link.href.split('#')[0] === location.href.split('#')[0];
    if (isPart || !canStay(link.href)) return;
    event.preventDefault();
    swap(link.href);
  });
  document.addEventListener('submit', (event) => {
    const { target: form, submitter } = event;
    if (event.defaultPrevented || form.method !== 'get' || !canStay(form.action)) return;
    event.preventDefault();
    swap(target(form, submitter).href);
  });

  /* ---- 7. What the owner plays ---- */
  // Only the pages of the owner have data-heard, with what counts. The rules are those of the agent of the Mac (docs/agent.md).
  const LONGEST_PAUSE = 30 * 60000;
  let heard = null;

  /* A song is sent once. A station, while its time grows: the website keeps the longest one of each start. */
  async function send(isLast = false) {
    const play = heard;
    const seconds = Math.floor(play?.seconds ?? 0);
    if (!play || seconds < play.least || seconds <= play.sent || (play.isSong && play.sent)
      || (!isLast && Date.now() < play.next)) return;
    const before = play.sent;
    play.sent = seconds;
    play.next = Date.now() + 60000;
    const body = new URLSearchParams(play.what);
    body.set('at', play.at);
    body.set('seconds', seconds);
    try {
      const answer = await fetch(`${BASE}heard/`, { method: 'POST', body, keepalive: true });
      if (!answer.ok) throw new Error(answer.status);
      refresh();
    } catch { play.sent = before; }
  }

  /* Adds what has played since the last time: neither a jump nor a pause counts. Without a length, it is a station. */
  function hear(what, position, length, isStill = false) {
    const now = Date.now();
    const isSong = !new URLSearchParams(what).has('station');
    const isOver = heard && (heard.isOver || now - heard.seen > LONGEST_PAUSE || (isSong && length && heard.seconds >= length));
    if (!heard || heard.what !== what || isOver) {
      if (isStill) return;
      send(true);
      heard = { what, isSong, at: Math.floor(now / 1000), seconds: 0, sent: 0, next: 0 };
    } else if (!isStill) {
      heard.seconds += Math.max(0, Math.min(position - heard.position, (now - heard.seen) / 1000 + 0.5));
    }
    if (!isStill) heard.seen = now;
    heard.position = position;
    // A song, half of it or 4 minutes. A station, from 30 seconds on, which is when it counts as a play.
    heard.least = isSong ? Math.max(30, Math.min((length || 480) / 2, 240)) : 1;
    if (isSong || heard.seconds >= 30) send();
  }

  /* Only one plays, here or in Music: the last one that starts. The website is told while it plays here, and says whether to pause. */
  const BEAT = 15000;
  let on = null;

  async function report(play, state) {
    const body = new URLSearchParams(play.what);
    body.set('id', play.id);
    body.set('state', state);
    try {
      const answer = await fetch(`${BASE}playing/`, { method: 'POST', body, keepalive: true });
      if (!answer.ok) return;
      // Something else can have started while the answer came.
      if ((await answer.json()).pause && on === play) play.pause();
      if (state !== 'go') refresh();
    } catch { /* Without connection, it goes on */ }
  }

  function sound(what, player, pause) {
    const isStart = on?.player !== player;
    if (isStart) on = { player, pause, id: Math.random().toString(36).slice(2, 14).padEnd(12, '0') };
    if (!isStart && on.what === what && Date.now() < on.next) return;
    on.what = what;
    on.next = Date.now() + BEAT;
    report(on, isStart ? 'start' : 'go');
  }

  function silent(player = on?.player) {
    if (!on || on.player !== player) return;
    report(on, 'stop');
    on = null;
  }

  const follow = (event, act) => document.addEventListener(event, ({ target }) => {
    if (target.nodeName === 'AUDIO' && target.dataset.heard) act(target);
  }, true);
  const length = (player) => (Number.isFinite(player.duration) ? player.duration : 0);
  follow('timeupdate', (player) => {
    hear(player.dataset.heard, player.currentTime, length(player), player.paused || player.seeking);
    if (!player.paused && !player.seeking) sound(player.dataset.heard, player, () => player.pause());
  });
  // After a pause or a jump, it starts to count from there.
  ['seeking', 'playing'].forEach((name) => follow(name, (player) => {
    if (heard?.what === player.dataset.heard && Date.now() - heard.seen <= LONGEST_PAUSE) {
      heard.position = player.currentTime;
      if (name === 'playing') heard.seen = Date.now();
    }
  }));
  ['pause', 'error'].forEach((name) => follow(name, (player) => {
    send(true);
    // At its end, a song also pauses.
    if (!player.ended) silent(player);
  }));
  follow('ended', (player) => {
    send(true);
    if (!player.closest('.queue')?.querySelector('[rel=next]')) silent(player);
    if (heard) heard.isOver = true;
  });
  addEventListener('pagehide', () => { send(true); silent(); });

  /* The player of YouTube says how it goes to who asks for it, without any script of theirs. */
  const YOUTUBE = 'https://www.youtube-nocookie.com';
  function askVideo(frame) {
    if (frame.dataset.heard) frame.contentWindow.postMessage(JSON.stringify({ event: 'listening' }), YOUTUBE);
  }
  let video = {};
  addEventListener('message', ({ origin, source, data }) => {
    const frame = document.querySelector('.docked iframe[data-heard]');
    if (origin !== YOUTUBE || source !== frame?.contentWindow) return;
    let info;
    try { ({ info } = JSON.parse(data)); } catch { return; }
    if (!info || typeof info !== 'object') return;
    if (info.playerState === 2) silent(frame);
    if (video.frame !== frame) video = { frame };
    video = { ...video, ...info };
    const given = new URLSearchParams(frame.dataset.heard);
    const song = JSON.parse(given.get('videos'))[video.videoData?.video_id];
    if (!song || info.currentTime === undefined) return;
    const what = new URLSearchParams({ song, token: given.get('token') }).toString();
    hear(what, info.currentTime, video.duration, video.playerState !== 1);
    if (video.playerState === 1) {
      sound(what, frame, () => source.postMessage(JSON.stringify({ event: 'command', func: 'pauseVideo', args: [] }), YOUTUBE));
    }
  });
})();
