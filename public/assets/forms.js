/* Forms of the owner, in the control panel and on the pages of the website. All of them work without it.
   TEXTS, written before this file by the server, has the texts in the language of the page.
   1. Forms with data-autosave: each field is saved when it changes.
   2. Editor of the texts that can have format, over their field. */
const Forms = (() => {
  'use strict';
  const all = (selector, root = document) => [...root.querySelectorAll(selector)];
  const message = document.getElementById('message');
  let timer = 0;
  let writing = null;
  // One thing at a time, in order.
  let queue = Promise.resolve();

  function element(tag, properties = {}, ...children) {
    const node = Object.assign(document.createElement(tag), properties);
    node.append(...children);
    return node;
  }

  function say(text, kind) {
    clearTimeout(timer);
    message.textContent = text;
    message.className = `message ${kind}`;
    if (kind === 'good') timer = setTimeout(() => { message.textContent = ''; message.className = 'message'; }, 4000);
  }

  function later(work) {
    queue = queue.then(work).catch(() => say(TEXTS.error, 'bad'));
    return queue;
  }

  // A field can be named "action", so the property of the form is not its address.
  const address = (form) => form.getAttribute('action') || location.href;

  /* ---- 1. Each field when it changes ---- */
  function mark(field, text) {
    document.getElementById('error-now')?.remove();
    field.toggleAttribute('aria-invalid', false);
    const about = (field.getAttribute('aria-describedby') || '').split(' ').filter((id) => id && id !== 'error-now');
    if (text) {
      field.setAttribute('aria-invalid', 'true');
      about.push('error-now');
      (field.closest('.field, .checks, td, li') || field.parentNode).append(element('p', { id: 'error-now', className: 'error now', textContent: text }));
    }
    if (about.length) field.setAttribute('aria-describedby', about.join(' '));
    else field.removeAttribute('aria-describedby');
  }

  async function save(form, field, show) {
    const group = field.closest('[data-group]');
    const data = new FormData();
    const sent = group && form.contains(group) ? [...group.querySelectorAll('[name]')] : [...form.elements].filter((e) => e.name === field.name);
    for (const control of [...all('[data-keep]', form), ...sent]) {
      if (/^(checkbox|radio)$/.test(control.type) && !control.checked) continue;
      const values = control.multiple ? [...control.selectedOptions].map((o) => o.value) : [control.value];
      values.forEach((value) => data.append(control.name, value));
    }
    say(TEXTS.saving, 'wait');
    const answer = await fetch(address(form), { method: 'POST', body: data, headers: { Accept: 'application/json' } });
    if (!(answer.headers.get('Content-Type') || '').includes('json')) return location.reload();
    const { ok, message: text } = await answer.json();
    mark(field, ok ? '' : text);
    say(text, ok ? 'good' : 'bad');
    // While another field is being written, the page waits for it: its change will bring the rest.
    if (ok && 'refresh' in form.dataset && !writing?.isConnected) await show(await fetch(location.href), text);
  }

  /** @param show changes the page with an answer of the server */
  function autosave(show) {
    document.addEventListener('input', ({ target }) => { writing = target; });
    document.addEventListener('focusout', () => { writing = null; });
    document.addEventListener('change', (event) => {
      writing = null;
      const field = event.target;
      const form = field.form;
      if (form && 'autosave' in form.dataset && field.name) later(() => save(form, field, show));
    });
  }

  /* ---- 2. Editor ---- */
  const BLOCKS = {
    P: 'p', DIV: 'p', TR: 'p', H1: 'h2', H2: 'h2', H3: 'h3', H4: 'h3', H5: 'h3', H6: 'h3', UL: 'ul', OL: 'ol', LI: 'li', BLOCKQUOTE: 'blockquote',
  };

  /** HTML of a copied text, only with what the editor has. Other programs write bold and italics as styles.
      The server checks it again when it is saved: see HtmlCleaner. */
  function pasted(html) {
    const isBlock = (node) => /^(P|H2|H3|UL|OL|LI|BLOCKQUOTE)$/.test(node.nodeName);
    const isList = (node) => /^(UL|OL)$/.test(node.nodeName);
    const hasText = (nodes) => nodes.some((node) => node.textContent.trim());
    // An element without others of some kinds inside, which are replaced with what they have.
    const plain = (node, kinds) => {
      all(kinds, node).forEach((inner) => inner.replaceWith(...inner.childNodes));
      return node;
    };

    // Between blocks, what is loose goes in paragraphs.
    function lines(nodes) {
      if (!nodes.some(isBlock)) return nodes;
      const found = [];
      let line = [];
      const end = () => {
        if (hasText(line)) found.push(element('p', {}, ...line));
        line = [];
      };
      nodes.forEach((node) => {
        if (!isBlock(node)) return line.push(node);
        end();
        return found.push(node);
      });
      end();
      return found;
    }

    function list(name, nodes) {
      const node = element(name);
      nodes.filter((item) => hasText([item])).forEach((item) => {
        if (item.nodeName === 'LI') node.append(item);
        else if (isList(item) && node.lastChild) node.lastChild.append(item);
        else node.append(element('li', {}, item));
      });
      return node;
    }

    function link(node, inside) {
      const { protocol, origin, pathname, search, hash } = node;
      if (!/^(https?|mailto):$/.test(protocol)) return inside;
      const a = element('a', { title: node.title.trim() || node.textContent.trim() }, ...inside);
      // The addresses of this website do not have its domain.
      a.setAttribute('href', origin === location.origin ? pathname + search + hash : node.href);
      return [a];
    }

    function read(node) {
      if (node.nodeType === Node.TEXT_NODE) return [document.createTextNode(node.data.replace(/\s+/g, ' '))];
      if (node.nodeType !== Node.ELEMENT_NODE || /^(script|style|svg|math|template)$/i.test(node.nodeName)) return [];
      if (node.nodeName === 'BR') return node.className === 'Apple-interchange-newline' ? [] : [element('br')];
      const inside = lines([...node.childNodes].flatMap(read));
      const name = node.nodeName === 'LI' && !node.closest('ul, ol') ? 'p' : BLOCKS[node.nodeName];
      if (/^T[DH]$/.test(node.nodeName)) return [...inside, document.createTextNode(' ')];
      if (!hasText(inside)) return name ? [] : inside;
      if (name === 'ul' || name === 'ol') return [list(name, inside)];
      if (name === 'li' && inside[0].nodeName === 'P') inside.splice(0, 1, ...inside[0].childNodes);
      if (name === 'li' || name === 'blockquote') return [element(name, {}, ...inside)];
      if (inside.some(isBlock)) return inside;
      if (name === 'p') return [element(name, {}, ...inside)];
      // A heading is already bold.
      if (name) return [plain(element(name, {}, ...inside), 'strong')];
      if (node.nodeName === 'A') return link(node, inside);
      const { fontWeight, fontStyle } = node.style;
      let nodes = inside;
      if (fontStyle ? /^(italic|oblique)/.test(fontStyle) : /^(I|EM)$/.test(node.nodeName)) nodes = [plain(element('em', {}, ...nodes), 'em')];
      if (fontWeight ? /^(bold|bolder|[6-9]00)$/.test(fontWeight) : /^(B|STRONG)$/.test(node.nodeName)) nodes = [plain(element('strong', {}, ...nodes), 'strong')];
      return nodes;
    }

    const copied = html.replace(/^[^]*<!--StartFragment-->|<!--EndFragment-->[^]*$/g, '');
    const nodes = lines([...new DOMParser().parseFromString(copied, 'text/html').body.childNodes].flatMap(read));
    if (!hasText(nodes)) return '';
    // One paragraph alone continues the one where it is pasted.
    return element('div', {}, ...(nodes.length === 1 && nodes[0].nodeName === 'P' ? nodes[0].childNodes : nodes)).innerHTML;
  }

  function editor(area) {
    const text = element('div', { className: 'editor', contentEditable: 'true', innerHTML: area.value });
    const label = document.querySelector(`label[for="${area.id}"]`);
    text.setAttribute('role', 'textbox');
    text.setAttribute('aria-multiline', 'true');
    text.setAttribute('aria-label', label.textContent);
    if (area.hasAttribute('aria-describedby')) text.setAttribute('aria-describedby', area.getAttribute('aria-describedby'));
    let range = null;
    const run = (command, value) => {
      text.focus();
      document.execCommand(command, false, value);
    };
    // A second press leaves the text as a paragraph again.
    const block = (name) => run('formatBlock', document.queryCommandValue('formatBlock') === name ? 'p' : name);
    const tool = (name, sign, work) => element('button', { type: 'button', className: 'mini', title: TEXTS[name], ariaLabel: TEXTS[name], onclick: work, textContent: sign });

    const url = element('input', { type: 'text', inputMode: 'url', placeholder: 'https://', title: TEXTS.address });
    const about = element('input', { type: 'text', title: TEXTS.link_title });
    const link = element('span', { className: 'tools-link', hidden: true },
      element('label', { textContent: TEXTS.address }, url), element('label', { textContent: TEXTS.link_title }, about), tool('link_add', '✓', addLink));
    function addLink() {
      link.hidden = true;
      if (!range || !url.value.trim()) return;
      text.focus();
      getSelection().removeAllRanges();
      getSelection().addRange(range);
      const mark = `#${Date.now()}`;
      run('createLink', mark);
      const value = url.value.trim();
      all(`a[href="${mark}"]`, text).forEach((a) => {
        // Who writes example.com means a website.
        a.setAttribute('href', /^[\w-]+(\.[\w-]+)+(\/|$)/.test(value) ? `https://${value}` : value);
        a.title = about.value.trim() || a.textContent;
      });
    }
    link.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') { link.hidden = true; text.focus(); }
      if (event.key !== 'Enter') return;
      event.preventDefault();
      addLink();
    });

    const tools = element('div', { className: 'tools', role: 'toolbar', ariaLabel: TEXTS.tools },
      tool('heading', 'H2', () => block('h2')),
      tool('subheading', 'H3', () => block('h3')),
      tool('bold', 'B', () => run('bold')),
      tool('italic', 'I', () => run('italic')),
      tool('list', '•', () => run('insertUnorderedList')),
      tool('numbers', '1.', () => run('insertOrderedList')),
      tool('quote', '”', () => block('blockquote')),
      tool('link', 'A', () => {
        const selection = getSelection();
        range = selection.rangeCount && text.contains(selection.anchorNode) ? selection.getRangeAt(0).cloneRange() : null;
        const old = range && selection.anchorNode.parentElement.closest('a');
        if (old && range.collapsed) range.selectNodeContents(old);
        link.hidden = false;
        url.value = old?.getAttribute('href') || '';
        about.value = old?.title || '';
        url.focus();
      }),
      tool('unlink', '⨯', () => run('unlink')), link);
    text.addEventListener('focus', () => {
      document.execCommand('defaultParagraphSeparator', false, 'p');
      if (!text.hasChildNodes()) {
        text.innerHTML = '<p><br></p>';
        getSelection().collapse(text.firstChild, 0);
      }
    });
    text.addEventListener('paste', (event) => {
      event.preventDefault();
      const html = pasted(event.clipboardData.getData('text/html'));
      if (html) document.execCommand('insertHTML', false, html);
      else document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });
    let saved = text.textContent.trim() === '' ? '' : text.innerHTML;
    const box = element('div', {}, tools, text);
    const keep = () => {
      const value = text.textContent.trim() === '' ? '' : text.innerHTML;
      if (value === saved) return;
      saved = area.value = value;
      area.dispatchEvent(new Event('change', { bubbles: true }));
    };
    box.addEventListener('focusout', (event) => { if (!box.contains(event.relatedTarget)) keep(); });
    // Who writes for a long time does not lose it.
    let pause;
    text.addEventListener('input', () => { clearTimeout(pause); pause = setTimeout(keep, 2000); });
    label.addEventListener('click', () => text.focus());
    area.hidden = true;
    area.after(box);
  }

  const start = () => all('textarea[data-editor]:not([hidden])').forEach(editor);

  return { all, element, say, later, message, address, autosave, start };
})();
