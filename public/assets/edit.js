/* Tools of the owner on the pages of the website, after forms.js. Every form works without it.
   1. Forms with data-live: the page changes without being loaded again.
   2. Blocks are moved, and new ones are added, by dragging them. */
(() => {
  'use strict';
  const { all, say, later, message, address } = Forms;
  const main = () => document.getElementById('main');

  /* ---- 1. The page without loading it again ---- */
  async function show(answer, text) {
    const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
    const next = page.getElementById('message');
    // The panel answers when something is wrong.
    if (!answer.ok && next?.textContent) return say(next.textContent, 'bad');
    const tools = page.querySelector('.own-bar');
    if (!answer.ok || !tools) return location.reload();
    const known = new Set(all('.edit').map((e) => e.dataset.id));
    const { activeElement: active } = document;
    const isOpen = document.querySelector('.own-add')?.open;
    const button = active?.closest('.edit') && active.name === 'do' ? active.value : null;
    const field = active?.name && button === null ? active.name : null;
    main().replaceWith(page.getElementById('main'));
    document.querySelector('.own-bar').replaceWith(tools);
    Forms.start();
    const added = all('.edit').find((e) => !known.has(e.dataset.id));
    if (added) {
      added.scrollIntoView({ block: 'center' });
      (added.querySelector('[name=title]') || added.querySelector('button')).focus({ preventScroll: true });
    } else {
      if (isOpen) document.querySelector('.own-add').open = true;
      all('[name]').find((e) => (button === null ? e.name === field : e.value === button))?.focus({ preventScroll: true });
    }
    say(text || next.textContent, 'good');
    return undefined;
  }

  const send = (form, name, value) => later(async () => {
    const data = new FormData(form);
    if (name) data.set(name, value);
    say(TEXTS.saving, 'wait');
    await show(await fetch(address(form), { method: 'POST', body: data }));
  });

  document.addEventListener('submit', (event) => {
    if (!('live' in event.target.dataset)) return;
    event.preventDefault();
    send(event.target, event.submitter?.name, event.submitter?.value);
  });

  // How many items a list has
  document.addEventListener('change', (event) => {
    const { form, name, validity } = event.target;
    if (form?.id === 'edit-blocks' && name.startsWith('limit[') && validity.valid) send(form, 'do', 'save');
  });

  Forms.autosave(show);
  Forms.start();
  if (message.classList.contains('good')) say(message.textContent, 'good');

  /* ---- 2. Dragging ---- */
  let moving = null;
  const movable = '.edit, .own-add [data-id]';

  document.addEventListener('pointerdown', (event) => {
    const item = event.target.closest?.(movable);
    if (item) item.draggable = Boolean(event.target.closest('.edit-tools, .own-add')) && !event.target.closest('input, .edit button');
  });
  document.addEventListener('dragstart', (event) => {
    moving = event.target.closest?.(movable);
    if (!moving?.draggable) moving = null;
    if (!moving) return;
    moving.classList.add('moving');
    main().classList.add('dragging');
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', moving.dataset.id);
  });
  const unmark = () => all('.before, .after').forEach((e) => e.classList.remove('before', 'after'));

  /** Where the block would go: the block under the pointer, and whether it goes after it. */
  function place(event) {
    const column = moving && event.target.closest?.('[data-column]');
    if (!column) return null;
    const target = event.target.closest('.edit');
    const box = target?.getBoundingClientRect();
    // Blocks that share a row go one beside the other.
    const isRow = target?.parentElement.matches('.duo, .trio');
    const isAfter = Boolean(box) && (isRow ? event.clientX > box.left + box.width / 2 : event.clientY > box.top + box.height / 2);
    return { column, target, isAfter };
  }
  document.addEventListener('dragover', (event) => {
    const to = place(event);
    if (!to) return;
    event.preventDefault();
    unmark();
    if (to.target && to.target !== moving) to.target.classList.add(to.isAfter ? 'after' : 'before');
  });
  document.addEventListener('dragend', () => {
    moving?.classList.remove('moving');
    main().classList.remove('dragging');
    moving = null;
    unmark();
  });
  document.addEventListener('drop', (event) => {
    const to = place(event);
    if (!to) return;
    event.preventDefault();
    if (to.target === moving) return;
    const others = all('.edit', to.column).filter((e) => e !== moving);
    const index = to.target ? others.indexOf(to.target) + Number(to.isAfter) : others.length;
    send(document.getElementById('edit-blocks'), 'do', `place:${moving.dataset.id}:${to.column.dataset.column}:${index}`);
  });
})();
