/* Control panel, after forms.js. Every form works without it.
   1. Forms with data-live: the page changes without being loaded again.
   2. Lists with data-column: the links of the menus are ordered by dragging them.
   3. What is suggested while a city or several genres are written.
   4. Passkeys. */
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
  const names = new WeakMap();

  // The browser compares the whole field with each suggestion, so they start with the names that it already has.
  document.addEventListener('input', ({ target: field }) => {
    if (!('several' in field.dataset)) return;
    const { list } = field;
    if (!names.has(list)) names.set(list, all('option', list).map((o) => o.value));
    const before = field.value.slice(0, field.value.lastIndexOf(',') + 1);
    const start = before && `${before} `;
    if (list.dataset.start === start) return;
    list.dataset.start = start;
    const used = before.split(',').map((name) => name.trim().toLowerCase());
    list.replaceChildren(...names.get(list).filter((name) => !used.includes(name.toLowerCase()))
      .map((name) => element('option', { value: start + name })));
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
