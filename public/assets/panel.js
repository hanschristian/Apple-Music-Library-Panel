/* Control panel. Every form works without it. TEXTS, written before this file by the server, has the
   texts in the language of the page.
   1. Forms with data-autosave: each field is saved when it changes.
   2. Forms with data-live: the page changes without being loaded again.
   3. Lists with data-column: blocks and stations are ordered by dragging them.
   4. Editor of the texts that can have format, over their field.
   5. Passkeys. */
(() => {
  'use strict';
  const all = (selector, root = document) => [...root.querySelectorAll(selector)];
  const message = document.getElementById('message');
  let timer = 0;
  // One thing at a time, in order.
  let queue = Promise.resolve();

  // Inside the panel there is only the owner, whose visits to the website do not count (docs/analytics.md).
  if (document.querySelector('form[action$="admin/logout"]')) {
    try { localStorage.setItem('own', '1'); } catch { /* No storage */ }
  }

  function element(tag, properties = {}, ...children) {
    const node = Object.assign(document.createElement(tag), properties);
    node.append(...children);
    return node;
  }

  function say(text, kind) {
    clearTimeout(timer);
    message.textContent = text;
    message.className = kind;
    if (kind === 'good') timer = setTimeout(() => { message.textContent = ''; message.className = ''; }, 4000);
  }

  function later(work) {
    queue = queue.then(work).catch(() => say(TEXTS.error, 'bad'));
    return queue;
  }

  /* ---- 1. Each field when it changes ---- */
  function mark(field, text) {
    field.closest('.field, .checks, td, li, label')?.querySelector('.error.now')?.remove();
    field.toggleAttribute('aria-invalid', false);
    if (text) {
      field.setAttribute('aria-invalid', 'true');
      (field.closest('.field, .checks, td, li') || field.parentNode).append(element('p', { className: 'error now', textContent: text }));
    }
  }

  async function save(form, field) {
    const group = field.closest('[data-group]');
    const data = new FormData();
    const sent = group && form.contains(group) ? [...group.querySelectorAll('[name]')] : [...form.elements].filter((e) => e.name === field.name);
    for (const control of [...all('[data-keep]', form), ...sent]) {
      if (/^(checkbox|radio)$/.test(control.type) && !control.checked) continue;
      const values = control.multiple ? [...control.selectedOptions].map((o) => o.value) : [control.value];
      values.forEach((value) => data.append(control.name, value));
    }
    say(TEXTS.saving, 'wait');
    const answer = await fetch(location.href, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
    if (!(answer.headers.get('Content-Type') || '').includes('json')) return location.reload();
    const { ok, message: text } = await answer.json();
    mark(field, ok ? '' : text);
    say(text, ok ? 'good' : 'bad');
    if (ok && 'refresh' in form.dataset) await show(await fetch(location.href), text);
  }

  document.addEventListener('change', (event) => {
    const field = event.target;
    const form = field.form;
    if (form && 'autosave' in form.dataset && field.name) later(() => save(form, field));
  });

  /* ---- 2. The page without loading it again ---- */
  async function show(answer, text) {
    const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
    const main = page.getElementById('main');
    if (!main || page.body.className !== document.body.className) return location.reload();
    if (answer.redirected && answer.url !== location.href) history.pushState({}, '', answer.url);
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

  addEventListener('popstate', () => location.reload());

  /* ---- 3. Order by dragging ---- */
  let moving = null;

  document.addEventListener('pointerdown', (event) => {
    const block = event.target.closest('[data-order] .block, [data-form] .block');
    if (block) block.draggable = !event.target.closest('input, button, a');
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

  /* ---- 4. Editor ---- */
  function editor(area) {
    const text = element('div', { className: 'editor', contentEditable: 'true', innerHTML: area.value });
    const label = document.querySelector(`label[for="${area.id}"]`);
    text.setAttribute('role', 'textbox');
    text.setAttribute('aria-multiline', 'true');
    text.setAttribute('aria-label', label.textContent);
    if (area.hasAttribute('aria-describedby')) text.setAttribute('aria-describedby', area.getAttribute('aria-describedby'));
    const address = element('input', { type: 'url', placeholder: 'https://', ariaLabel: TEXTS.address, hidden: true });
    let range = null;
    const run = (command, value) => {
      text.focus();
      document.execCommand(command, false, value);
    };
    const tool = (name, sign, work) => element('button', { type: 'button', className: 'mini', title: TEXTS[name], ariaLabel: TEXTS[name], onclick: work, innerHTML: sign });
    address.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') address.hidden = true;
      if (event.key !== 'Enter') return;
      event.preventDefault();
      address.hidden = true;
      if (!range || !address.value) return;
      text.focus();
      getSelection().removeAllRanges();
      getSelection().addRange(range);
      run('createLink', address.value);
    });
    const tools = element('div', { className: 'tools', role: 'toolbar', ariaLabel: TEXTS.tools },
      tool('bold', '<b>B</b>', () => run('bold')),
      tool('italic', '<i>I</i>', () => run('italic')),
      tool('list', '•', () => run('insertUnorderedList')),
      tool('numbers', '1.', () => run('insertOrderedList')),
      tool('link', '<u>A</u>', () => {
        const selection = getSelection();
        range = selection.rangeCount && text.contains(selection.anchorNode) ? selection.getRangeAt(0).cloneRange() : null;
        address.hidden = false;
        address.value = '';
        address.focus();
      }),
      tool('unlink', '⨯', () => run('unlink')), address);
    text.addEventListener('focus', () => document.execCommand('defaultParagraphSeparator', false, 'p'));
    text.addEventListener('paste', (event) => {
      event.preventDefault();
      document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });
    let saved = text.innerHTML;
    const box = element('div', {}, tools, text);
    box.addEventListener('focusout', (event) => {
      if (box.contains(event.relatedTarget) || text.innerHTML === saved) return;
      saved = text.innerHTML;
      area.value = text.textContent.trim() === '' ? '' : text.innerHTML;
      area.dispatchEvent(new Event('change', { bubbles: true }));
    });
    label.addEventListener('click', () => text.focus());
    area.hidden = true;
    area.after(box);
  }

  /* ---- 5. Passkeys ---- */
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

  function start() {
    all('textarea[data-editor]').forEach(editor);
    all('form[data-passkey]').forEach(passkey);
  }
  start();
  // On a phone, the menu is a row that can be wider than the screen.
  const row = document.querySelector('.side nav');
  const here = row?.querySelector('[aria-current]');
  if (here) row.scrollLeft = here.offsetLeft - row.offsetLeft - 12;
})();
