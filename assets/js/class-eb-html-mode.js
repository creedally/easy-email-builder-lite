import { scanImages, setImageUrl, setImageAlt, urlStatus, shortUrl, nodePath, nodeByPath, updateHtmlElement } from './class-eb-html-tools.js';
import { __, _n, sprintf, esc } from './eb-i18n.js';

export default class EBHtmlMode {
  constructor(builder) {
    this.b = builder;
    this.images = [];
    this.selected = -1;
    this.warnings = [];
    this._rendered = null;
    this.editableKind = null; // 'img' | 'link' | 'text' | null
    this.selectedPath = '';
    this.selectedLinkPath = '';
    this._tipTimer = null;
    this.activeTextEl = null;
    this._savedRange = null;
  }

  get state() { return this.b.state; }
  get active() { return this.state.mode === 'html'; }
  get u() { return this.b.utils; }

  el(id) { return document.getElementById(id); }

  bind() {
    const importBtn = this.el('importHtmlBtn');
    if (importBtn) importBtn.addEventListener('click', () => this.openImport());

    const file = this.el('importFile');
    if (file) file.addEventListener('change', async () => {
      const f = file.files && file.files[0];
      if (!f) return;
      this.el('importFileName').textContent = f.name;
      this.el('importCode').value = await f.text();
      this.el('importReport').innerHTML = '';
      file.value = '';
    });

    const validate = this.el('importValidateBtn');
    if (validate) validate.addEventListener('click', () => this.check(this.el('importCode').value, this.el('importReport')));
    const run = this.el('importRunBtn');
    if (run) run.addEventListener('click', () => this.runImport());
    const apply = this.el('codeApplyBtn');
    if (apply) apply.addEventListener('click', () => this.applyCode());
  }

  openImport() {
    this.el('importReport').innerHTML = '';
    this.el('importFileName').textContent = '';
    this.el('importOverlay').classList.add('open');
    const area = this.el('importCode');
    if (area) setTimeout(() => area.focus(), 50);
  }

  async check(html, target) {
    if (!String(html || '').trim()) {
      target.innerHTML = this.reportHtml({ valid: false, errors: [{ message: __('Paste your HTML or upload a file first.', 'easy-email-builder-lite'), line: null }], warnings: [], stats: {} });
      return null;
    }
    target.innerHTML = `<div class="rep info">${esc(__('Checking the code…', 'easy-email-builder-lite'))}</div>`;
    try {
      const res = await this.b.api.validateHtml(html);
      target.innerHTML = this.reportHtml(res);
      return res;
    } catch (err) {
      target.innerHTML = `<div class="rep bad"><strong>${esc(__('Could not check the code', 'easy-email-builder-lite'))}</strong><p>${this.u.escapeHtml(err.message)}</p></div>`;
      return null;
    }
  }

  reportHtml(res) {
    const u = this.u;
    const li = (i) => `<li>${u.escapeHtml(i.message)}${i.line ? ` <span class="ln">${esc(sprintf(
        /* translators: %d: line number. */
        __('line %d', 'easy-email-builder-lite'), i.line))}</span>` : ''}</li>`;
    const st = res.stats || {};
    let html = '';
    if (res.valid) {
      const kb = st.bytes ? (st.bytes / 1024).toFixed(1) + ' KB' : '';
      html += `<div class="rep ok"><strong>${esc(__('✓ The HTML is valid', 'easy-email-builder-lite'))}</strong><p>${[kb, st.images != null ? sprintf(
        /* translators: %d: number of images. */
        _n('%d image', '%d images', st.images, 'easy-email-builder-lite'), st.images) : '', (st.tags || []).length ? sprintf(
        /* translators: %d: number of merge tags. */
        _n('%d merge tag', '%d merge tags', st.tags.length, 'easy-email-builder-lite'), st.tags.length) : ''].filter(Boolean).join(' · ')}</p></div>`;
    } else {
      html += `<div class="rep bad"><strong>${esc(sprintf(
        /* translators: %d: number of problems. */
        _n('Import rejected — %d problem found', 'Import rejected — %d problems found', res.errors.length, 'easy-email-builder-lite'), res.errors.length))}</strong><p>${esc(__('Fix the following in your HTML and try again. Nothing was imported.', 'easy-email-builder-lite'))}</p><ul>${res.errors.map(li).join('')}</ul></div>`;
    }
    if ((res.warnings || []).length) {
      html += `<div class="rep warn"><strong>${esc(sprintf(
        /* translators: %d: number of notes. */
        _n('%d note', '%d notes', res.warnings.length, 'easy-email-builder-lite'), res.warnings.length))}</strong><p>${res.valid ? esc(__('These do not block the import.', 'easy-email-builder-lite')) : ''}</p><ul>${res.warnings.map(li).join('')}</ul></div>`;
    }
    return html;
  }

  async runImport() {
    const html = this.el('importCode').value;
    const res = await this.check(html, this.el('importReport'));
    if (!res || !res.valid) return;
    if (!(await this.b.confirmReplace())) return;
    this.load(html, res);
    this.el('importOverlay').classList.remove('open');
    this.b.toast(__('HTML imported — click any image to replace it', 'easy-email-builder-lite'));
  }

  load(html, res) {
    const s = this.state;
    s.mode = 'html';
    s.html = html;
    s.blocks = [];
    s.selectedId = null;
    this.warnings = (res && res.warnings) || [];
    this.resetSelection();

    const nameEl = this.el('tplName');
    const title = /<title[^>]*>([\s\S]*?)<\/title>/i.exec(html);
    if (nameEl && title && title[1].trim() && (!nameEl.value.trim() || nameEl.value.trim() === __('Untitled template', 'easy-email-builder-lite'))) {
      nameEl.value = title[1].replace(/\s+/g, ' ').trim().slice(0, 80);
    }
    this.b.history.push();
    this.b.refreshAll();
  }

  // The selected element belongs to the old document, so it cannot carry over to new code.
  resetSelection() {
    this.selected = -1;
    this.editableKind = null;
    this.selectedPath = '';
    this.selectedLinkPath = '';
    this.activeTextEl = null;
    this._savedRange = null;
  }

  openCode() {
    this.el('codeArea').value = this.state.html;
    this.el('codeReport').innerHTML = '';
    this.el('codeOverlay').classList.add('open');
  }

  async applyCode() {
    const html = this.el('codeArea').value;
    const res = await this.check(html, this.el('codeReport'));
    if (!res || !res.valid) return;
    this.state.html = html;
    this.warnings = res.warnings || [];
    this.resetSelection();
    this.b.history.push();
    this.b.refreshAll();
    this.el('codeOverlay').classList.remove('open');
    this.b.toast(__('HTML updated', 'easy-email-builder-lite'));
  }

  applyMode() {
    const app = this.el('eb-app');
    const on = this.active;
    if (app) app.classList.toggle('is-html-mode', on);
    const panel = this.el('htmlPanel');
    if (panel) panel.hidden = !on;
    document.querySelectorAll('#leftPanel > .panel-section').forEach(el => { el.hidden = on; });
    ['designBtn', 'blockListBtn'].forEach(id => {
      const btn = this.el(id);
      if (!btn) return;
      btn.disabled = on;
      btn.title = on ? __('Not available for imported HTML templates', 'easy-email-builder-lite') : (id === 'designBtn' ? __('Design', 'easy-email-builder-lite') : __('Block list', 'easy-email-builder-lite'));
    });
    if (on) {
      this.rescan();
      this.renderPanel();
    } else {
      this._rendered = null;
    }
  }

  rescan() {
    this.images = scanImages(this.state.html);
    if (this.selected >= this.images.length) this.selected = -1;
  }

  renderPreview() {
    const canvas = this.b.canvasEl;
    let frame = canvas.querySelector('iframe.html-frame');
    if (frame && frame.getAttribute('sandbox') !== 'allow-same-origin') { frame.remove(); frame = null; }
    if (!frame) {
      canvas.innerHTML = '';
      frame = document.createElement('iframe');
      frame.className = 'html-frame';
      frame.title = __('Imported email', 'easy-email-builder-lite');
      frame.setAttribute('sandbox', 'allow-same-origin');
      frame.style.height = '640px';
      canvas.appendChild(frame);
      this._rendered = null;
    }
    if (this._rendered === this.state.html) { this.highlight(frame, false); return; }
    this._rendered = this.state.html;
    frame.onload = () => this.afterLoad(frame);
    frame.srcdoc = this.state.html;
  }

  afterLoad(frame) {
    let doc = null;
    try { doc = frame.contentDocument; } catch (e) { doc = null; }
    if (!doc) {
      // sandbox/origin issue: retry with same-origin sandbox
      frame.setAttribute('sandbox', 'allow-same-origin');
      this._rendered = null;
      this.renderPreview();
      return;
    }
    const st = doc.createElement('style');
    st.textContent = `
      img{cursor:pointer}img:hover{outline:2px dashed #0E7C66;outline-offset:-2px}
      .eb-sel{outline:3px solid #0E7C66 !important;outline-offset:-3px}
      .eb-text-sel{outline:2px dashed #0E7C66 !important;outline-offset:2px;border-radius:2px}
      [contenteditable="true"]{cursor:text;min-height:1em}
    `;
    (doc.head || doc.documentElement).appendChild(st);

    const editableSelector = 'p,h1,h2,h3,h4,h5,h6,td,th,li,span,div,a,strong,em,b,i,small,label,font';
    const candidates = Array.from(doc.querySelectorAll(editableSelector)).filter(el => {
      if (el.closest('script,style')) return false;
      if (el.querySelector('table,ul,ol,div,p,h1,h2,h3,h4,h5,h6,td,th,li')) return false;
      if (!String(el.textContent || '').replace(/\u00a0/g,' ').trim()) return false;
      return true;
    });
    const leaf = candidates.filter(el => !candidates.some(other => other !== el && el.contains(other)));
    leaf.forEach(el => {
      el.setAttribute('contenteditable', 'true');
      el.setAttribute('data-eb-editable', '1');
    });

    doc.addEventListener('click', (e) => {
      const target = e.target;
      const link = target.closest && target.closest('a[href]');
      const img = target.closest && target.closest('img');
      const textEl = target.closest && target.closest('[data-eb-editable="1"]');
      if (img) {
        e.preventDefault();
        this.syncSelectionFromDom(doc, { img });
        return;
      }
      if (textEl) {
        if (link) e.preventDefault();
        this.syncSelectionFromDom(doc, { textEl, link: link || (textEl.matches && textEl.matches('a[href]') ? textEl : null) });
        try { textEl.focus({ preventScroll: true }); } catch (err) {}
        return;
      }
      if (link) { e.preventDefault(); }
      this.clearSelection(doc);
    });

    doc.addEventListener('input', (e) => {
      const el = e.target && e.target.closest ? e.target.closest('[data-eb-editable="1"]') : null;
      if (!el) return;
      clearTimeout(this._tipTimer);
      this._tipTimer = setTimeout(() => this.commitTextFromDom(doc, el), 400);
    });
    doc.addEventListener('blur', (e) => {
      const el = e.target && e.target.closest ? e.target.closest('[data-eb-editable="1"]') : null;
      if (el) this.commitTextFromDom(doc, el, true);
    }, true);

    const triggerToolbar = () => { if (this.b && this.b.updateInlineToolbar) this.b.updateInlineToolbar(); };
    doc.addEventListener('mouseup', triggerToolbar);
    doc.addEventListener('keyup', triggerToolbar);
    doc.addEventListener('selectionchange', triggerToolbar);

    const resize = () => {
      const h = doc.documentElement.scrollHeight;
      if (h) frame.style.height = h + 'px';
    };
    resize();
    doc.querySelectorAll('img').forEach(i => { if (!i.complete) i.addEventListener('load', resize); });
    setTimeout(resize, 400);
    this.highlight(frame, false);
    // Undo, redo and code edits reload the preview: show what is in it now.
    if (this.active && !this.b.settingsEl.contains(document.activeElement)) this.renderSettings();
  }


  clearSelection(doc) {
    this.editableKind = null;
    this.selectedPath = '';
    this.selectedLinkPath = '';
    this.selected = -1;
    this.highlight(this.frame(), false);
    this.renderPanel();
    this.renderSettings();
  }

  syncSelectionFromDom(doc, { img, textEl, link }) {
    this.rescan();
    if (img) {
      const domIdx = Array.from(doc.querySelectorAll('img')).indexOf(img);
      const occ = this.images.filter(o => o.kind === 'img')[domIdx];
      if (occ) {
        this.selected = this.images.indexOf(occ);
        this.editableKind = 'img';
        this.selectedPath = nodePath(img, doc.body);
        this.selectedLinkPath = (img.closest('a[href]')) ? nodePath(img.closest('a[href]'), doc.body) : '';
      }
    } else if (textEl) {
      this.selected = -1;
      this.editableKind = link ? 'link' : 'text';
      this.selectedPath = nodePath(textEl, doc.body);
      this.selectedLinkPath = link ? nodePath(link, doc.body) : '';
      this.activeTextEl = textEl;
    }
    this.highlight(this.frame(), false);
    this.renderPanel();
    this.renderSettings();
  }

  commitTextFromDom(doc, el, immediate) {
    const path = nodePath(el, doc.body);
    if (!path && path !== '0') return;
    const html = el.innerHTML;
    let changed = false;
    const next = updateHtmlElement(this.state.html, path, (node) => {
      changed = node.innerHTML !== html;
      node.innerHTML = html;
    });
    // Only clicking on text is not an edit.
    if (!changed || next === this.state.html) return;
    this.state.html = next;
    this._rendered = next; // avoid iframe reload while typing
    this.b.history.push();
    // Rebuilding a panel while the user is clicking in it would swallow the click, so update in place.
    const before = this.images.length;
    this.rescan();
    if (this.images.length !== before) this.renderPanel();
    const field = this.b.settingsEl.querySelector('[data-hm-text]');
    if (field && this.selectedPath === path) {
      if (field !== document.activeElement) field.value = (el.innerText || el.textContent || '').trim();
    } else {
      this.renderSettings();
    }
    if (immediate) this.b.toast(__('Text updated', 'easy-email-builder-lite'));
  }

  highlight(frame, scroll) {
    const doc = frame && frame.contentDocument;
    if (!doc) return;
    doc.querySelectorAll('.eb-sel,.eb-text-sel').forEach(el => { el.classList.remove('eb-sel'); el.classList.remove('eb-text-sel'); });
    const occ = this.images[this.selected];
    if (occ && occ.kind === 'img') {
      const domIdx = this.images.filter(o => o.kind === 'img').indexOf(occ);
      const el = doc.querySelectorAll('img')[domIdx];
      if (el) { el.classList.add('eb-sel'); if (scroll) el.scrollIntoView({ block: 'center', behavior: 'smooth' }); return; }
    }
    if (this.selectedPath) {
      const el = nodeByPath(doc.body, this.selectedPath);
      if (el) { el.classList.add('eb-text-sel'); if (scroll) el.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
    }
  }

  frame() { return this.b.canvasEl.querySelector('iframe.html-frame'); }

  imageLabel(occ, index) {
    if (occ.kind === 'background') return __('Background image', 'easy-email-builder-lite');
    if (occ.kind === 'css') return __('CSS background', 'easy-email-builder-lite');
    return sprintf(
        /* translators: %d: image number. */
        __('Image %d', 'easy-email-builder-lite'), this.images.filter(o => o.kind === 'img').indexOf(occ) + 1);
  }

  thumbSrc(occ) {
    const s = urlStatus(occ.url);
    return (s === 'ok' || s === 'insecure' || s === 'embedded') ? occ.url : this.u.PLACEHOLDER_IMG;
  }

  badgeFor(occ) {
    switch (urlStatus(occ.url)) {
      case 'relative': return `<span class="badge bad">${esc(__('Needs replacing — relative path', 'easy-email-builder-lite'))}</span>`;
      case 'insecure': return `<span class="badge warn">${esc(__('http:// — use https', 'easy-email-builder-lite'))}</span>`;
      case 'embedded': return `<span class="badge warn">${esc(__('Embedded — blocked by Gmail/Outlook', 'easy-email-builder-lite'))}</span>`;
      case 'tag': return `<span class="badge info">${esc(__('Dynamic (merge tag)', 'easy-email-builder-lite'))}</span>`;
      case 'empty': return `<span class="badge bad">${esc(__('No URL', 'easy-email-builder-lite'))}</span>`;
      default: return '';
    }
  }

  renderPanel() {
    const panel = this.el('htmlPanel');
    if (!panel) return;
    const u = this.u;
    const st = this.state;
    const kb = (new Blob([st.html]).size / 1024).toFixed(1);
    const rows = this.images.map((occ, i) => `
      <div class="img-row ${i === this.selected ? 'selected' : ''}" data-idx="${i}">
        <span class="img-thumb"><img src="${u.escapeAttr(this.thumbSrc(occ))}" alt=""></span>
        <span class="img-meta"><strong>${u.escapeHtml(this.imageLabel(occ, i))}</strong><em>${u.escapeHtml(shortUrl(occ.url, 36))}</em>${this.badgeFor(occ)}<span class="badge bad img-fail" hidden>${esc(__('Failed to load', 'easy-email-builder-lite'))}</span></span>
        <button type="button" class="btn" data-replace="${i}">${esc(__('Replace', 'easy-email-builder-lite'))}</button>
      </div>`).join('');
    const warn = this.warnings.length
      ? `<details class="html-warnings"><summary>${esc(sprintf(
        /* translators: %d: number of notes. */
        _n('%d note from the import check', '%d notes from the import check', this.warnings.length, 'easy-email-builder-lite'), this.warnings.length))}</summary><ul>${this.warnings.map(w => `<li>${u.escapeHtml(w.message)}${w.line ? ` <span class="ln">${esc(sprintf(
        /* translators: %d: line number. */
        __('line %d', 'easy-email-builder-lite'), w.line))}</span>` : ''}</li>`).join('')}</ul></details>`
      : '';
    panel.innerHTML = `
      <div class="panel-section">
        <div class="html-panel-head"><span class="chip">${esc(__('HTML', 'easy-email-builder-lite'))}</span><strong>${esc(__('Imported template', 'easy-email-builder-lite'))}</strong></div>
        <p class="html-panel-sub">${esc(sprintf(
        /* translators: %s: file size in kilobytes. */
        __('%s KB · kept exactly as provided. Merge tags show as written here. Use Preview (eye icon) to see them filled in.', 'easy-email-builder-lite'), kb))}</p>
        <div class="html-panel-actions">
          <button type="button" class="btn" data-hm="code">${esc(__('Edit HTML', 'easy-email-builder-lite'))}</button>
          <button type="button" class="btn" data-hm="replace">${esc(__('Import new…', 'easy-email-builder-lite'))}</button>
        </div>
        ${warn}
      </div>
      <div class="panel-section" style="border-bottom:none;">
        <div class="panel-title-row"><p class="panel-title">${esc(sprintf(
        /* translators: %d: number of images. */
        __('Images (%d)', 'easy-email-builder-lite'), this.images.length))}</p></div>
        ${this.images.length ? `<div class="img-list">${rows}</div>` : `<p class="note">${esc(__('No images were found in this email.', 'easy-email-builder-lite'))}</p>`}
        <p class="note">${esc(__('Click an image in the preview, or use Replace, to pick a new one from your Media Library.', 'easy-email-builder-lite'))}</p>
        <div class="divider-line"></div>
        <button type="button" class="btn" data-hm="blocks" style="width:100%;justify-content:center;">${esc(__('Start over with a template…', 'easy-email-builder-lite'))}</button>
      </div>`;

    panel.querySelector('[data-hm="code"]').addEventListener('click', () => this.openCode());
    panel.querySelector('[data-hm="replace"]').addEventListener('click', () => this.openImport());
    panel.querySelector('[data-hm="blocks"]').addEventListener('click', () => this.b.gallery.open());
    panel.querySelectorAll('.img-row').forEach(row => {
      const i = parseInt(row.dataset.idx, 10);
      row.addEventListener('click', () => this.select(i, true));
      row.querySelector('[data-replace]').addEventListener('click', (e) => { e.stopPropagation(); this.select(i, true); this.pickImage(i); });
      const thumb = row.querySelector('.img-thumb img');
      thumb.addEventListener('error', () => {
        if (thumb.src === u.PLACEHOLDER_IMG) return;
        thumb.src = u.BROKEN_IMG;
        const fail = row.querySelector('.img-fail');
        if (fail) fail.hidden = false;
      });
    });
  }

  select(idx, scroll) {
    this.selected = idx;
    this.editableKind = this.images[idx] ? 'img' : null;
    const frame = this.frame();
    const doc = frame && frame.contentDocument;
    const occ = this.images[idx];
    if (doc && occ && occ.kind === 'img') {
      const domIdx = this.images.filter(o => o.kind === 'img').indexOf(occ);
      const img = doc.querySelectorAll('img')[domIdx];
      this.selectedPath = img ? nodePath(img, doc.body) : '';
      this.selectedLinkPath = (img && img.closest('a[href]')) ? nodePath(img.closest('a[href]'), doc.body) : '';
    } else {
      this.selectedPath = '';
      this.selectedLinkPath = '';
    }
    this.renderPanel();
    this.renderSettings();
    this.highlight(this.frame(), scroll);
  }

  selectedDomInfo() {
    const frame = this.frame();
    const doc = frame && frame.contentDocument;
    if (!doc || !this.selectedPath) return { doc, el: null, link: null };
    const el = nodeByPath(doc.body, this.selectedPath);
    const link = this.selectedLinkPath ? nodeByPath(doc.body, this.selectedLinkPath) : (el && el.closest ? el.closest('a[href]') : null);
    return { doc, el, link };
  }

  renderSettings() {
    const el = this.b.settingsEl;
    const u = this.u;
    const occ = this.images[this.selected];
    if (occ) {
      const status = urlStatus(occ.url);
      const note = { relative: __('A relative path will not load in an email — choose an image from the Media Library.', 'easy-email-builder-lite'), insecure: __('This image uses http://. Many email clients block insecure images.', 'easy-email-builder-lite'), embedded: __('Gmail and Outlook block embedded (data:) images. Upload it to the Media Library instead.', 'easy-email-builder-lite'), tag: __('This URL is filled in when the email is sent.', 'easy-email-builder-lite'), empty: __('This image has no URL.', 'easy-email-builder-lite') }[status] || __('Hosted image.', 'easy-email-builder-lite');
      const { link } = this.selectedDomInfo();
      const linkHref = link ? (link.getAttribute('href') || '') : '';
      el.innerHTML = `
        <div class="panel-section" style="border-bottom:none;">
          <p class="panel-title">${u.escapeHtml(this.imageLabel(occ, this.selected))}</p>
          <div class="field">
            <img class="img-preview" src="${u.escapeAttr(this.thumbSrc(occ))}" alt="" style="max-width:100%;max-height:160px;border-radius:6px;border:1px solid var(--border);display:block;">
          </div>
          <div class="field"><label>${esc(__('Image URL', 'easy-email-builder-lite'))}</label>
            <div style="display:flex;gap:6px;">
              <input type="text" data-hm-url value="${u.escapeAttr(occ.url)}" style="flex:1;">
              <button type="button" class="btn" data-hm-media style="flex:none;">${esc(__('Choose Image', 'easy-email-builder-lite'))}</button>
            </div>
            <p class="note ${status === 'ok' || status === 'tag' ? '' : 'woo-warn'}">${note}</p>
          </div>
          ${occ.kind === 'img' ? `<div class="field"><label>${esc(__('Alt text', 'easy-email-builder-lite'))}</label><input type="text" data-hm-alt value="${u.escapeAttr(occ.alt || '')}" placeholder="${esc(__('Describe the image for people who can’t see it', 'easy-email-builder-lite'))}"></div>` : ''}
          <div class="field"><label>${esc(__('Link URL', 'easy-email-builder-lite'))}</label><input type="text" data-hm-link-href value="${u.escapeAttr(linkHref)}" placeholder="${esc(__('https:// (leave empty to remove link)', 'easy-email-builder-lite'))}"></div>
        </div>`;
      const url = el.querySelector('[data-hm-url]');
      url.addEventListener('change', () => this.setUrl(this.selected, url.value.trim()));
      el.querySelector('[data-hm-media]').addEventListener('click', () => this.pickImage(this.selected));
      const alt = el.querySelector('[data-hm-alt]');
      if (alt) alt.addEventListener('change', () => this.setAlt(this.selected, alt.value));
      const href = el.querySelector('[data-hm-link-href]');
      if (href) href.addEventListener('change', () => { const v = this.checkedLink(href); if (v !== null) this.setImageLink(v); });
      return;
    }

    const { el: textEl, link } = this.selectedDomInfo();
    if (textEl) {
      const tag = textEl.tagName.toLowerCase();
      const textVal = (textEl.innerText || textEl.textContent || '').trim();
      const linkHref = link ? (link.getAttribute('href') || '') : '';
      const linkTitle = link ? (link.getAttribute('title') || '') : (textEl.getAttribute('title') || '');
      const tags = (this.b.utils && this.b.utils.MERGE_TAGS) ? this.b.utils.MERGE_TAGS : [];
      const options = tags.map(g => `<optgroup label="${esc(g.group)}">${g.tags.map(([tag,label]) => `<option value="${tag}">${esc(label)}</option>`).join('')}</optgroup>`).join('');
      el.innerHTML = `
        <div class="panel-section" style="border-bottom:none;">
          <p class="panel-title">${link ? esc(__('Link / text', 'easy-email-builder-lite')) : esc(__('Text', 'easy-email-builder-lite'))} (${u.escapeHtml(tag)})</p>
          <div class="field"><label>${esc(__('Text', 'easy-email-builder-lite'))}</label><textarea data-hm-text rows="4" style="width:100%;resize:vertical;">${u.escapeHtml(textVal)}</textarea><p class="note">${esc(__('Select text in the preview to use the formatting toolbar. You can also edit text here.', 'easy-email-builder-lite'))}</p></div>
          <div class="field"><label>${esc(__('Dynamic tag', 'easy-email-builder-lite'))}</label><select data-hm-mtag style="width:100%;"><option value="">${esc(__('{ } Insert tag', 'easy-email-builder-lite'))}</option>${options}</select><p class="note">${esc(__('Places the tag at the cursor in the selected text.', 'easy-email-builder-lite'))}</p></div>
          ${link ? `<div class="field"><label>${esc(__('Link URL', 'easy-email-builder-lite'))}</label><input type="text" data-hm-link-href value="${u.escapeAttr(linkHref)}" placeholder="https://"></div>` : ''}
        </div>`;
      const ta = el.querySelector('[data-hm-text]');
      ta.addEventListener('change', () => this.setTextContent(ta.value));
      const tagSel = el.querySelector('[data-hm-mtag]');
      if (tagSel) {
        tagSel.addEventListener('mousedown', () => this.captureSelection(this.frame()?.contentDocument));
        tagSel.addEventListener('change', () => {
          const tag = tagSel.value;
          if (!tag) return;
          this.insertMergeTag(tag);
          tagSel.value = '';
        });
      }
      const href = el.querySelector('[data-hm-link-href]');
      if (href) href.addEventListener('change', () => { const v = this.checkedLink(href); if (v !== null) this.setLinkAttr('href', v); });
      return;
    }

    el.innerHTML = `<div class="settings-empty"><svg viewBox="0 0 24 24" fill="none" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="M21 15l-5-5-9 9"/></svg>${esc(__('Click text or an image in the preview to edit it.', 'easy-email-builder-lite'))}<br><br><small>${esc(__('Text edits directly on canvas. Images can be replaced. Links can be edited in this panel.', 'easy-email-builder-lite'))}</small></div>`;
  }

  // Returns the link to store, or null when it is not valid (a message is shown under the field).
  checkedLink(input) {
    const result = this.b.checkLink(input, { allowResetLink: true });
    return result.ok ? result.value : null;
  }

  pickImage(i) {
    if (!window.wp || !window.wp.media) { this.b.showError(__('WordPress Media Library is not available on this page.', 'easy-email-builder-lite')); return; }
    const frame = window.wp.media({ title: __('Select or upload an image', 'easy-email-builder-lite'), button: { text: __('Use this image', 'easy-email-builder-lite') }, library: { type: 'image' }, multiple: false });
    frame.on('select', () => {
      const a = frame.state().get('selection').first().toJSON();
      this.setUrl(i, a.url, a.alt);
    });
    frame.open();
  }

  setUrl(i, url, mediaAlt) {
    const occ = this.images[i];
    if (!occ || !url || url === occ.url) return;
    this.state.html = setImageUrl(this.state.html, occ, url);
    this.rescan();
    if (mediaAlt && occ.kind === 'img' && !occ.alt && this.images[i]) {
      this.state.html = setImageAlt(this.state.html, this.images[i], mediaAlt);
      this.rescan();
    }
    this.afterEdit(__('Image replaced', 'easy-email-builder-lite'));
  }

  setAlt(i, alt) {
    const occ = this.images[i];
    if (!occ || (occ.alt || '') === alt) return;
    this.state.html = setImageAlt(this.state.html, occ, alt);
    this.rescan();
    this.afterEdit(__('Alt text updated', 'easy-email-builder-lite'));
  }

  setTextContent(value) {
    if (!this.selectedPath) return;
    const next = updateHtmlElement(this.state.html, this.selectedPath, (node) => {
      node.textContent = value;
    });
    if (next === this.state.html) return;
    this.state.html = next;
    this.afterEdit(__('Text updated', 'easy-email-builder-lite'), true);
  }



  setLinkAttr(attr, value, useSelectedElement) {
    const path = (attr === 'title' && useSelectedElement) ? this.selectedPath : (this.selectedLinkPath || this.selectedPath);
    if (!path) return;
    const next = updateHtmlElement(this.state.html, path, (node) => {
      if (value === '' && attr === 'title') node.removeAttribute('title');
      else node.setAttribute(attr, value);
    });
    if (next === this.state.html) return;
    this.state.html = next;
    this.afterEdit(attr === 'href' ? __('Link updated', 'easy-email-builder-lite') : __('Updated', 'easy-email-builder-lite'), true);
  }

  setImageLink(url) {
    if (!this.selectedPath) return;
    const next = updateHtmlElement(this.state.html, this.selectedPath, (node, doc) => {
      const parent = node.parentElement;
      const isLink = parent && parent.tagName && parent.tagName.toLowerCase() === 'a';
      if (!url) {
        if (isLink) {
          parent.replaceWith(node);
        }
        return;
      }
      if (isLink) {
        parent.setAttribute('href', url);
        return;
      }
      const a = doc.createElement('a');
      a.setAttribute('href', url);
      node.replaceWith(a);
      a.appendChild(node);
    });
    if (next === this.state.html) return;
    this.state.html = next;
    // selection path may have changed when wrapping/unwrapping
    this.afterEdit(url ? __('Image link updated', 'easy-email-builder-lite') : __('Image link removed', 'easy-email-builder-lite'), true);
  }

  afterEdit(message, reloadFrame) {
    this.b.history.push();
    this.b.updateHistoryButtons();
    if (reloadFrame) {
      this._rendered = null;
      this.renderPreview();
      // reselect after reload
      const p = this.selectedPath;
      const lp = this.selectedLinkPath;
      const k = this.editableKind;
      const imgIdx = this.selected;
      const frame = this.frame();
      if (frame) {
        frame.addEventListener('load', () => {
          const doc = frame.contentDocument;
          if (!doc) return;
          this.rescan();
          if (k === 'img' && imgIdx >= 0 && this.images[imgIdx]) {
            this.selected = imgIdx;
            const occ = this.images[imgIdx];
            const domIdx = this.images.filter(o => o.kind === 'img').indexOf(occ);
            const img = doc.querySelectorAll('img')[domIdx];
            this.selectedPath = img ? nodePath(img, doc.body) : p;
            this.selectedLinkPath = (img && img.closest('a[href]')) ? nodePath(img.closest('a[href]'), doc.body) : '';
            this.editableKind = 'img';
          } else {
            this.selectedPath = p;
            this.selectedLinkPath = lp;
            this.editableKind = k;
          }
          this.highlight(frame, false);
          this.renderPanel();
          this.renderSettings();
        }, { once: true });
      }
    } else {
      this.renderPreview();
      this.renderPanel();
      this.renderSettings();
    }
    if (message) this.b.toast(message);
  }

  frame() {
    return this.b.canvasEl ? this.b.canvasEl.querySelector('iframe.html-frame') : null;
  }

  captureSelection(doc) {
    if (!doc) return;
    const sel = doc.getSelection ? doc.getSelection() : null;
    if (!sel || sel.rangeCount === 0) return;
    const node = sel.anchorNode;
    const el = node && (node.nodeType === 1 ? node : node.parentElement);
    const editable = el && el.closest ? el.closest('[data-eb-editable="1"]') : null;
    if (!editable) return;
    this._savedRange = sel.getRangeAt(0).cloneRange();
    this.activeTextEl = editable;
    this.selectedPath = nodePath(editable, doc.body);
  }

  insertMergeTag(tag) {
    const frame = this.frame();
    if (!frame) return;
    let doc;
    try { doc = frame.contentDocument; } catch (e) { return; }
    if (!doc) return;
    const el = this.activeTextEl || (this.selectedPath ? nodeByPath(doc.body, this.selectedPath) : null);
    if (!el) return;
    el.focus({ preventScroll: true });
    const sel = doc.getSelection ? doc.getSelection() : null;
    if (this._savedRange && sel) {
      sel.removeAllRanges();
      sel.addRange(this._savedRange);
    }
    if (sel && sel.rangeCount) {
      const range = sel.getRangeAt(0);
      range.deleteContents();
      const node = doc.createTextNode(tag);
      range.insertNode(node);
      range.setStartAfter(node);
      range.collapse(true);
      sel.removeAllRanges();
      sel.addRange(range);
      this._savedRange = range.cloneRange();
    } else {
      el.appendChild(doc.createTextNode(tag));
    }
    this.commitTextFromDom(doc, el, false);
  }

  getInlineContext() {
    const frame = this.frame();
    if (!frame) return null;
    let doc;
    try { doc = frame.contentDocument; } catch (e) { return null; }
    if (!doc) return null;
    const sel = doc.getSelection ? doc.getSelection() : null;
    if (!sel || sel.rangeCount === 0 || sel.isCollapsed) return null;
    const node = sel.anchorNode;
    const el = node && (node.nodeType === 1 ? node : node.parentElement);
    const editable = el && el.closest ? el.closest('[data-eb-editable="1"]') : null;
    if (!editable) return null;
    const range = sel.getRangeAt(0).cloneRange();
    const rect = range.getBoundingClientRect();
    if (!rect || (!rect.width && !rect.height)) return null;
    const frameRect = frame.getBoundingClientRect();
    return {
      doc,
      editable,
      range,
      rect: {
        left: frameRect.left + rect.left,
        top: frameRect.top + rect.top,
        bottom: frameRect.top + rect.bottom,
        width: rect.width,
        height: rect.height
      }
    };
  }

  applyInlineCommand(command, value, range) {
    const frame = this.frame();
    if (!frame) return;
    let doc;
    try { doc = frame.contentDocument; } catch (e) { return; }
    if (!doc) return;
    const ctxRange = range;
    const sel = doc.getSelection ? doc.getSelection() : null;
    if (!sel || !ctxRange) return;
    const node = ctxRange.startContainer;
    const el = node && (node.nodeType === 1 ? node : node.parentElement);
    const editable = el && el.closest ? el.closest('[data-eb-editable="1"]') : (this.selectedPath ? nodeByPath(doc.body, this.selectedPath) : null);
    if (!editable) return;
    try {
      editable.focus({ preventScroll: true });
      sel.removeAllRanges();
      sel.addRange(ctxRange);
      doc.execCommand('styleWithCSS', false, !['underline', 'strikeThrough'].includes(command));
      doc.execCommand(command, false, value || null);
      this.b.utils.normalizeInlineFormatting(editable);
    } catch (err) { return; }
    this.selectedPath = nodePath(editable, doc.body);
    this.activeTextEl = editable;
    this.commitTextFromDom(doc, editable, false);
  }
}
