/* Tools of the owner on the pages of the website, after forms.js. Every form works without it.
   1. Forms with data-live: the page changes without being loaded again.
   2. Images are replaced by pressing them, or by dropping another one on them.
   3. The blocks of a row are shared out so that its columns end at the same height.
   4. Blocks are moved by dragging them. */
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
    const opened = all('.edit-options[open]').map((e) => e.parentElement.id);
    const button = active?.closest('.edit') && active.name === 'do' ? active.value : null;
    const field = active?.name && button === null ? active.name : null;
    const isCheck = ['checkbox', 'radio'].includes(active?.type);
    const { value } = active || {};
    document.body.className = page.body.className;
    document.body.setAttribute('style', page.body.getAttribute('style') || '');
    // What was being written in the tags of the songs stays.
    const songs = document.getElementById('song-tags');
    const playing = all('audio', main()).find((audio) => !audio.paused);
    main().replaceWith(page.getElementById('main'));
    // What plays goes on, with the same element.
    const place = playing && all('audio', main()).find((audio) => audio.src === playing.src);
    if (place) {
      place.replaceWith(playing);
      playing.play().catch(() => {});
    }
    if (songs) document.getElementById('song-tags')?.replaceWith(songs);
    document.querySelector('.own-bar').replaceWith(tools);
    document.querySelector('.foot').replaceWith(page.querySelector('.foot'));
    opened.forEach((id) => document.getElementById(id)?.querySelector('.edit-options')?.setAttribute('open', ''));
    start();
    const added = all('.edit').find((e) => !known.has(e.dataset.id));
    if (added) {
      added.scrollIntoView({ block: 'center' });
      (added.querySelector('[name=title]') || added.querySelector('button')).focus({ preventScroll: true });
    } else {
      all('[name]').find((e) => (button === null ? e.name === field && (!isCheck || e.value === value) : e.value === button))?.focus({ preventScroll: true });
    }
    say(text || next.textContent, 'good');
    return undefined;
  }

  const send = (form, name, value) => later(async () => {
    const data = new FormData(form);
    if (name) data.set(name, value);
    say(TEXTS.saving, 'wait');
    const photo = data.get('image');
    if ('large' in form.dataset && photo?.size) data.set('image', await smaller(photo, 2000), 'image');
    await show(await fetch(address(form), { method: 'POST', body: data }));
  });

  document.addEventListener('submit', (event) => {
    if (!('live' in event.target.dataset)) return;
    event.preventDefault();
    send(event.target, event.submitter?.name, event.submitter?.value);
  });

  // How many items a list has, how it shows them, its columns and its order
  document.addEventListener('change', (event) => {
    const { form, name, validity } = event.target;
    if (form?.id === 'edit-blocks' && /^(limit|view|columns|order|periods)\[/.test(name) && validity.valid) send(form, 'do', 'save');
  });

  /* ---- 2. Images ---- */
  /** A photo in the size that the website needs. Servers do not take files as large as the ones of a phone. */
  async function smaller(file, most = 1400) {
    if (file.size < 1500000 && /^image\/(jpeg|png|webp)$/.test(file.type)) return file;
    try {
      const image = await createImageBitmap(file);
      const scale = Math.min(1, most / Math.max(image.width, image.height));
      const canvas = Forms.element('canvas', { width: Math.round(image.width * scale), height: Math.round(image.height * scale) });
      const context = canvas.getContext('2d');
      context.fillStyle = '#fff';
      context.fillRect(0, 0, canvas.width, canvas.height);
      context.drawImage(image, 0, 0, canvas.width, canvas.height);
      return await new Promise((done) => { canvas.toBlob((blob) => done(blob || file), 'image/jpeg', 0.9); });
    } catch { return file; }
  }

  document.addEventListener('change', (event) => {
    const { type, form, files } = event.target;
    if (type !== 'file' || !files.length || !form?.matches('.edit-image')) return;
    later(async () => {
      say(TEXTS.saving, 'wait');
      const data = new FormData(form);
      data.set('image', await smaller(files[0]), 'image');
      await show(await fetch(address(form), { method: 'POST', body: data }));
    });
  });

  /* ---- 3. Rows whose columns end at the same height ---- */
  /** The way of sharing out some heights among columns whose difference is the smallest one: the column of each. */
  function share(heights, total) {
    let best = null;
    const sums = Array(total).fill(0);
    const columns = [];
    const next = (i) => {
      if (i === heights.length) {
        const uneven = Math.max(...sums) - Math.min(...sums);
        // Between two that are as good, the one that moves fewer blocks from the first columns.
        if (!best || uneven < best.uneven - 1) best = { uneven, columns: [...columns] };
        return;
      }
      for (let c = 0; c < total; c += 1) {
        sums[c] += heights[i];
        columns[i] = c;
        next(i + 1);
        sums[c] -= heights[i];
      }
    };
    next(0);
    return best.columns;
  }

  function fit(button) {
    const row = button.closest('.edit-row').querySelector('.row');
    const total = row.children.length;
    // In the order in which they are read
    const lists = [...row.children].map((c) => all('.edit', c));
    const blocks = Array.from({ length: Math.max(...lists.map((l) => l.length)) }, (_, i) => lists.map((l) => l[i])).flat().filter(Boolean);
    row.classList.add('measuring');
    const heights = blocks.map((e) => e.offsetHeight + 24);
    row.classList.remove('measuring');
    // The number of ways grows too much with many blocks: the first ones are shared out, and the others go to the shortest column.
    const most = total === 2 ? 14 : 9;
    const columns = share(heights.slice(0, most), total);
    const sums = Array(total).fill(0);
    heights.forEach((h, i) => {
      columns[i] ??= sums.indexOf(Math.min(...sums));
      sums[columns[i]] += h;
    });
    const names = Array.from({ length: total }, (_, c) => blocks.filter((e, i) => columns[i] === c).map((e) => e.dataset.id).join(','));
    return `${button.value}:${names.join('|')}`;
  }
  document.addEventListener('click', (event) => {
    const button = event.target.closest?.('[value^="row-fit:"]');
    if (!button) return;
    event.preventDefault();
    send(button.form, 'do', fit(button));
  });

  function start() {
    Forms.start();
    all('[value^="row-fit:"]').forEach((b) => { b.hidden = false; });
  }
  Forms.autosave(show);
  start();
  // site.js opens another page without loading it while something plays.
  document.addEventListener('page', start);
  if (message.classList.contains('good')) say(message.textContent, 'good');

  /* ---- 4. Dragging ---- */
  let moving = null;
  const movable = '[data-id]';

  document.addEventListener('pointerdown', (event) => {
    const item = event.target.closest?.(movable);
    if (item) item.draggable = Boolean(event.target.closest('.edit-tools')) && !event.target.closest('input, .edit button');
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
  const unmark = () => all('.before, .after, .here').forEach((e) => e.classList.remove('before', 'after', 'here'));

  /** Where the block would go: the block under the pointer, and whether it goes after it. */
  function place(event) {
    const column = moving && event.target.closest?.('[data-column]');
    if (!column) return null;
    const target = event.target.closest(movable);
    const box = target?.getBoundingClientRect();
    // Blocks that share a row go one beside the other.
    const isRow = target?.parentElement.matches('.parts');
    const isAfter = Boolean(box) && (isRow ? event.clientX > box.left + box.width / 2 : event.clientY > box.top + box.height / 2);
    return { column, target, isAfter };
  }
  document.addEventListener('dragover', (event) => {
    const to = place(event);
    if (!to) return;
    event.preventDefault();
    unmark();
    if (!to.target) to.column.classList.add('here');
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
    const others = all(movable, to.column).filter((e) => e !== moving);
    const index = to.target ? others.indexOf(to.target) + Number(to.isAfter) : others.length;
    send(document.getElementById('edit-blocks'), 'do', `place:${moving.dataset.id}:${to.column.dataset.column}:${index}`);
  });
})();
