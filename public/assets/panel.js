/* Control panel, after forms.js. Every form works without it.
   1. Forms with data-live: the page changes without being loaded again.
   2. Lists with data-column: the links of the menus are ordered by dragging them.
   3. What is suggested while a city or several genres are written.
   4. Passkeys.
   5. The visitors of this moment, once a minute. */
(() => {
  'use strict';
  const { all, element, say, later, message } = Forms;

  // Inside the panel there is only the owner, whose visits to the website do not count (docs/analytics.md).
  if (document.querySelector('form[action$="admin/logout"]')) {
    try { localStorage.setItem('own', '1'); } catch { /* No storage */ }
  }

  /* ---- 1. The page without loading it again ---- */
  async function show(answer, text) {
    const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
    const main = page.getElementById('main');
    if (!main || page.body.className !== document.body.className) return location.reload();
    if (answer.redirected && answer.url !== location.href) history.pushState({}, '', answer.url);
    // Another font or another colour is seen at once.
    const styles = document.querySelector('link[rel=stylesheet]');
    const others = page.querySelector('link[rel=stylesheet]');
    if (styles.getAttribute('href') !== others.getAttribute('href')) styles.href = others.getAttribute('href');
    const active = document.activeElement;
    const focus = active?.name ? [active.name, active.type === 'submit' || active.type === 'radio' ? active.value : null] : null;
    const next = page.getElementById('message');
    const cards = document.querySelector('.cards');
    cards.replaceWith(main.querySelector('.cards'));
    document.querySelector('h1').textContent = main.querySelector('h1').textContent;
    const menu = document.querySelector('.side nav');
    menu?.replaceWith(page.querySelector('.side nav'));
    start();
    if (focus) {
      const same = all('[name]').filter((e) => e.name === focus[0]);
      const block = focus[1] && all('[data-id]').find((e) => e.dataset.id === focus[1].split(':')[1]);
      (focus[1] === null ? same[0] : same.find((e) => e.value === focus[1]) || block?.querySelector('button'))?.focus();
    }
    if (text) say(text, 'good');
    else if (next.textContent) say(next.textContent, next.className);
    return undefined;
  }

  const send = (form, name, value) => later(async () => {
    const data = new FormData(form);
    if (name) data.set(name, value);
    say(TEXTS.saving, 'wait');
    message.className = message.textContent = '';
    await show(await fetch(location.href, { method: 'POST', body: data }));
  });

  document.addEventListener('submit', (event) => {
    if (!('live' in event.target.dataset)) return;
    event.preventDefault();
    send(event.target, event.submitter?.name, event.submitter?.value);
  });

  // What is changed in a menu
  document.addEventListener('change', (event) => {
    const { form, validity } = event.target;
    if (form && 'change' in form.dataset && validity.valid) send(form, 'do', 'save');
  });

  addEventListener('popstate', () => location.reload());

  /* ---- 2. Order by dragging ---- */
  let moving = null;

  document.addEventListener('pointerdown', (event) => {
    const block = event.target.closest('[data-order] .block, [data-form] .block');
    if (block) block.draggable = !event.target.closest('input, select, button, a, label');
  });
  document.addEventListener('dragstart', (event) => {
    moving = event.target.closest?.('.block[data-id]') || null;
    if (!moving) return;
    moving.classList.add('moving');
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', moving.dataset.id);
  });
  const clean = () => all('.block.before').forEach((b) => b.classList.remove('before'));
  document.addEventListener('dragover', (event) => {
    const list = moving && event.target.closest?.('[data-column]');
    if (!list) return;
    event.preventDefault();
    clean();
    event.target.closest('.block')?.classList.add('before');
  });
  document.addEventListener('dragend', () => {
    moving?.classList.remove('moving');
    moving = null;
    clean();
  });
  document.addEventListener('drop', (event) => {
    const list = moving && event.target.closest?.('[data-column]');
    if (!list) return;
    event.preventDefault();
    const others = all('.block', list).filter((b) => b !== moving);
    const target = event.target.closest('.block');
    const from = all('.block', list).indexOf(moving);
    let index = target && target !== moving ? others.indexOf(target) : (target === moving ? from : others.length);
    // Below its old place, the block goes after the one it is dropped on.
    if (target && target !== moving && from !== -1 && from <= index) index += 1;
    const form = list.dataset.form ? document.getElementById(list.dataset.form) : list.closest('form');
    const id = moving.dataset.id;
    send(form, 'do', list.dataset.column ? `place:${id}:${list.dataset.column}:${index}` : `place:${id}:${index}`);
  });

  /* ---- 3. Suggestions ---- */
  // A field with several names, separated by commas. The list of the browser would repeat all of them in each line.
  function several(field) {
    const names = all('option', field.list).map((o) => o.value);
    const fold = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').trim().toLowerCase();
    const list = element('ul', { id: `${field.id}-list`, className: 'names', role: 'listbox', hidden: true, ariaLabel: field.labels[0].textContent });
    let options = [];
    let active = -1;
    let chosen = false;
    field.removeAttribute('list');
    const attributes = { role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': list.id };
    Object.entries(attributes).forEach(([name, value]) => field.setAttribute(name, value));
    field.after(list);

    // The name where the cursor is: from the comma before it to the next one.
    function part() {
      const { value, selectionStart: at } = field;
      const start = at ? value.lastIndexOf(',', at - 1) + 1 : 0;
      const end = value.indexOf(',', at);
      return { start, end: end < 0 ? value.length : end };
    }

    function select(i) {
      active = i;
      options.forEach((option, j) => option.setAttribute('aria-selected', String(j === i)));
      if (i < 0) return field.removeAttribute('aria-activedescendant');
      field.setAttribute('aria-activedescendant', options[i].id);
      options[i].scrollIntoView({ block: 'nearest' });
    }

    function close() {
      list.hidden = true;
      field.setAttribute('aria-expanded', 'false');
      select(-1);
    }

    function open() {
      const { start, end } = part();
      const asked = fold(field.value.slice(start, end));
      const others = `${field.value.slice(0, start)},${field.value.slice(end)}`.split(',').map(fold);
      const found = names.filter((name) => fold(name).includes(asked) && !others.includes(fold(name)));
      found.sort((a, b) => fold(b).startsWith(asked) - fold(a).startsWith(asked));
      options = found.map((name, i) => element('li', {
        id: `${list.id}-${i}`, role: 'option', textContent: name, onclick: () => choose(name), onmousemove: () => { if (active !== i) select(i); },
      }));
      list.replaceChildren(...options);
      if (!options.length) return close();
      list.hidden = false;
      list.scrollTop = 0;
      field.setAttribute('aria-expanded', 'true');
      select(-1);
    }

    function choose(name) {
      const { start, end } = part();
      const before = field.value.slice(0, start) + (start ? ' ' : '') + name;
      const after = field.value.slice(end);
      field.value = before + (after || ', ');
      const at = before.length + (after ? 0 : 2);
      field.setSelectionRange(at, at);
      chosen = true;
      close();
    }

    field.addEventListener('input', open);
    field.addEventListener('click', () => {
      const { start, end } = part();
      if (!field.value.slice(start, end).trim()) open();
    });
    field.addEventListener('keydown', (event) => {
      const isOpen = !list.hidden;
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (!isOpen) open();
        const step = event.key === 'ArrowDown' ? 1 : -1;
        if (options.length) select(active < 0 && step < 0 ? options.length - 1 : (active + step + options.length) % options.length);
      } else if (isOpen && event.key === 'Escape') {
        event.preventDefault();
        close();
      } else if (isOpen && event.key === 'Enter' && active >= 0) {
        event.preventDefault();
        choose(options[active].textContent);
      }
    });
    // The field keeps the cursor while a name is chosen.
    list.addEventListener('mousedown', (event) => event.preventDefault());
    field.addEventListener('change', () => { chosen = false; });
    field.addEventListener('blur', () => {
      close();
      // Browsers do not count a name that a script writes as a change.
      if (chosen) field.dispatchEvent(new Event('change', { bubbles: true }));
    });
  }

  document.addEventListener('focusin', ({ target: field }) => {
    if ('several' in field.dataset && field.list) several(field);
  });

  let pause = 0;

  document.addEventListener('input', ({ target: field }) => {
    if (!('cities' in field.dataset)) return;
    clearTimeout(pause);
    pause = setTimeout(async () => {
      const asked = field.value.trim();
      if (asked.length < 2 || all('option', field.list).some((o) => o.value === asked)) return;
      const query = new URLSearchParams({ q: asked, country: field.form.elements.country.value });
      const answer = await fetch(`${field.dataset.cities}&${query}`);
      if (!answer.ok || field.value.trim() !== asked) return;
      field.list.replaceChildren(...Object.entries(await answer.json()).map(([value, label]) => element('option', { value, label })));
    }, 150);
  });

  /* ---- 4. Passkeys ---- */
  const bytes = (text) => Uint8Array.from(atob(text.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
  const code = (buffer) => btoa(String.fromCharCode(...new Uint8Array(buffer))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

  async function create(o) {
    const { id, response } = await navigator.credentials.create({
      publicKey: {
        challenge: bytes(o.challenge),
        rp: { id: o.domain, name: o.domain },
        user: { id: bytes(o.user), name: o.email, displayName: o.email },
        pubKeyCredParams: o.algorithms.map((alg) => ({ type: 'public-key', alg })),
        excludeCredentials: o.known.map((known) => ({ type: 'public-key', id: bytes(known) })),
        authenticatorSelection: { residentKey: 'required', userVerification: 'required' },
      },
    });
    return {
      id, client: code(response.clientDataJSON), data: code(response.getAuthenticatorData()),
      key: code(response.getPublicKey()), algorithm: String(response.getPublicKeyAlgorithm()),
    };
  }

  async function get(o) {
    const { id, response } = await navigator.credentials.get({
      publicKey: { challenge: bytes(o.challenge), rpId: o.domain, userVerification: 'required' },
    });
    return {
      id, client: code(response.clientDataJSON), data: code(response.authenticatorData), signature: code(response.signature),
    };
  }

  function passkey(form) {
    form.hidden = !window.PublicKeyCredential;
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const options = JSON.parse(form.dataset.options);
      try {
        const answer = await (form.dataset.passkey === 'create' ? create : get)(options);
        form.elements.answer.value = JSON.stringify({ ...answer, challenge: options.challenge });
        form.submit();
      } catch (error) {
        // The person closed the window of the browser: there is nothing to say.
        if (error.name !== 'NotAllowedError') say(error.name === 'InvalidStateError' ? TEXTS.known : TEXTS.error, 'bad');
      }
    });
  }

  /* ---- 5. Visitors of this moment ---- */
  if (document.getElementById('now')) setInterval(async () => {
    const card = document.getElementById('now');
    // Not while it is being used: a link with the focus, or the explanation.
    if (document.hidden || !card || card.contains(document.activeElement) || card.querySelector(':popover-open')) return;
    try {
      const answer = await fetch(location.href);
      const now = new DOMParser().parseFromString(await answer.text(), 'text/html').getElementById('now');
      if (now) card.replaceWith(now);
    } catch { /* Without connection, the card stays as it is */ }
  }, 60000);

  Forms.autosave(show);

  function start() {
    Forms.start();
    all('form[data-passkey]').forEach(passkey);
  }
  start();
  // On a phone, the menu is a row that can be wider than the screen.
  const row = document.querySelector('.side nav');
  const here = row?.querySelector('[aria-current]');
  if (here) row.scrollLeft = here.offsetLeft - row.offsetLeft - 12;
})();
