import EBUtils from './class-eb-utils.js';
import EBBlockFactory from './class-eb-block-factory.js';
import EBState from './class-eb-state.js';
import EBHistory from './class-eb-history.js';
import EBApi from './class-eb-api.js';
import EBRenderer from './class-eb-renderer.js';
import EBGallery from './class-eb-gallery.js';
import EBHtmlMode from './class-eb-html-mode.js';
import EBWooPanel from './class-eb-woo-panel.js';
import EBDrag from './class-eb-drag.js';
import EBCategoryPicker from './class-eb-category-picker.js';
import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';
import { __, _n, sprintf, esc } from './eb-i18n.js';

const VALIGN_LABELS = { top: __('Top', 'easy-email-builder-lite'), middle: __('Middle', 'easy-email-builder-lite'), bottom: __('Bottom', 'easy-email-builder-lite') };
const TRANSFORM_LABELS = { none: __('None', 'easy-email-builder-lite'), uppercase: __('Uppercase', 'easy-email-builder-lite'), capitalize: __('Capitalize', 'easy-email-builder-lite') };

// Fields that hold an address, checked when the user leaves them.
const LINK_FIELDS = new Set(['link', 'unsubUrl', 'tracking', 'src', 'logo', 'thumb', 'photo', 'image', 'bgImage']);
const IMAGE_FIELDS = new Set(['src', 'logo', 'thumb', 'photo', 'image', 'bgImage']);
const GROUP_DISALLOWED = ['header', 'footer', 'group'];
const RESP_KEYS = new Set([
  'color', 'bg', 'borderColor', 'track', 'accent',
  'fontSize', 'fontWeight', 'fontFamily', 'lineHeight', 'letterSpacing', 'textTransform', 'align', 'bold',
  'padY', 'padX', 'marginY', 'radius', 'roundCorners', 'width', 'height', 'thickness', 'borderWidth', 'logoHeight',
  'fullBleed', 'fullWidth', 'uppercase', 'shadow', 'widthMode', 'valign',
  'padding', 'margin'
]);
export default class EBBuilder {
  constructor(config) {
    this.config = config || {};
    window.EEBLiteBuilder = this;

    this.canvasEl = document.getElementById('canvas');
    this.dropIndicatorEl = document.getElementById('dropIndicator');
    this.settingsEl = document.getElementById('settingsPanel');

    this.utils = new EBUtils(this.config);
    this.factory = new EBBlockFactory(this.utils, this.config);
    this.state = new EBState();
    this.history = new EBHistory(this.state);
    this.api = new EBApi(this.config);
    this.renderer = new EBRenderer(this.state, this.factory, this.utils, this.canvasEl);
    this.wooPanel = new EBWooPanel(this);
    this.htmlMode = new EBHtmlMode(this);
    this.gallery = new EBGallery(this);
    this.categoryPicker = new EBCategoryPicker(this);

    const initialTemplateId = Number.parseInt(this.config.templateId, 10);
    this.state.currentTemplateId = Number.isSafeInteger(initialTemplateId) && initialTemplateId > 0 ? initialTemplateId : 0;
    this.dragType = null;
    this.dragBlockId = null;
    this.activePicker = null;
    this.activeTab = 'content';
    this.toastTimer = null;
    this.saving = false;
    this.savedMark = '';
    this.inlineToolbar = null;
    this.inlineEditEl = null;
    this.inlineRange = null;
  }

  init() {
    this.renderLibrary();
    this.bindPanelCollapse();
    this.bindCanvasDropZone();
    new EBDrag(document.getElementById('eb-app').closest('.eb-wrap'), () => this.clearDropIndicators()).bind();
    this.categoryPicker.bind();
    this.bindToolbar();
    this.bindModals();
    this.bindKeyboard();
    this.bindInlineEditing();
    this.loadInitialData();
    this.htmlMode.bind();
    this.gallery.bind();
    this.applyDesignToUI();
    this.htmlMode.applyMode();
    this.renderCanvas();
    this.renderSettings();
    this.history.push();
    this.history.onChange = () => this.updateHistoryButtons();
    this.updateHistoryButtons();
    this.markSaved();
    window.addEventListener('beforeunload', (e) => {
      if (!this.isDirty()) return;
      e.preventDefault();
      e.returnValue = '';
    });

    if (this.config.openImport) this.htmlMode.openImport();
    else if (!this.config.templateId) this.gallery.open();
  }

  // What the user would lose by leaving. Item ids are created while editing panels open, so they are ignored.
  workMark() {
    const st = this.state;
    const name = document.getElementById('tplName');
    const category = document.getElementById('tplCategory');
    return JSON.stringify(
      [name ? name.value.trim() : '', category ? category.value.trim() : '', st.mode, st.html, this.jsonSafe(st.blocks), st.design],
      (key, value) => (key === 'id' || value === null || value === undefined ? undefined : value)
    );
  }

  markSaved() {
    this.savedMark = this.workMark();
  }

  isDirty() {
    this.commitActiveEdit();
    return this.workMark() !== this.savedMark;
  }

  // Text being typed on the canvas is stored when it loses focus; store it now.
  commitActiveEdit() {
    const el = document.activeElement;
    if (el && el.classList && el.classList.contains('editable') && this.canvasEl.contains(el)) {
      this.commitEditableField(this.editableBlockId(el), el);
    }
  }

  refreshAll() {
    this.applyDesignToUI();
    this.htmlMode.applyMode();
    this.renderCanvas();
    this.renderSettings();
    this.updateHistoryButtons();
  }

  hasWork() {
    return !!this.state.currentTemplateId || this.history.canUndo();
  }

  async confirmReplace() {
    if (!this.hasWork()) return true;
    return this.confirmDialog(__('The current design in this template will be replaced. You can still undo this until you save.', 'easy-email-builder-lite'), { title: __('Replace the current design?', 'easy-email-builder-lite'), confirmText: __('Yes, replace it', 'easy-email-builder-lite') });
  }

  async applyTemplate(t) {
    if (!(await this.confirmReplace())) return;
    const s = this.state;
    s.mode = 'blocks';
    s.html = '';
    s.blocks = t.build();
    s.selectedId = null;
    s.design = Object.assign({ width: 600, font: 'Arial, Helvetica, sans-serif', bg: '#F0F2F5' }, t.design || {});
    this.htmlMode.selected = -1;
    this.htmlMode.warnings = [];
    const nameEl = document.getElementById('tplName');
    const current = nameEl ? nameEl.value.trim() : '';
    if (nameEl && (!current || current === __('Untitled template', 'easy-email-builder-lite') || current === this.autoName)) {
      this.autoName = t.id === 'blank' ? __('Untitled template', 'easy-email-builder-lite') : t.name;
      nameEl.value = this.autoName;
    }
    this.history.push();
    this.refreshAll();
    this.gallery.close();
    this.toast(sprintf(
        /* translators: %s: template name. */
        __('"%s" template loaded', 'easy-email-builder-lite'), t.name));
  }

  loadInitialData() {
    const tplNameEl = document.getElementById('tplName');
    if (tplNameEl) tplNameEl.value = this.config.templateName || __('Untitled template', 'easy-email-builder-lite');
    this.categoryPicker.set(this.config.category);
    const d = this.config.initialData;
    if (d && d.mode === 'html' && typeof d.html === 'string') {
      this.state.mode = 'html';
      this.state.html = d.html;
      this.state.blocks = [];
      this.state.design = Object.assign(this.state.design, d.design || {});
    } else if (d && Array.isArray(d.blocks)) {
      this.state.blocks = d.blocks;
      this.state.design = Object.assign(this.state.design, d.design || {});
    } else {
      this.state.blocks = this.factory.starterTemplate();
    }
  }

  toast(msg, link) {
    const el = document.getElementById('toast');
    if (!el) return;
    el.textContent = msg;
    if (link && link.url) {
      const a = document.createElement('a');
      a.href = link.url;
      a.target = '_blank';
      a.rel = 'noopener';
      a.textContent = link.label;
      el.append(' ', a);
    }
    el.classList.add('show');
    clearTimeout(this.toastTimer);
    this.toastTimer = setTimeout(() => el.classList.remove('show'), link ? 5000 : 1800);
  }

  async confirmDialog(text, opts = {}) {
    const res = await Swal.fire({
      icon: opts.icon || 'warning',
      title: opts.title || __('Are you sure?', 'easy-email-builder-lite'),
      text,
      showCancelButton: true,
      confirmButtonText: opts.confirmText || __('Yes, continue', 'easy-email-builder-lite'),
      cancelButtonText: __('Cancel', 'easy-email-builder-lite'),
      confirmButtonColor: opts.danger ? '#D6483F' : '#0E7C66',
      cancelButtonColor: '#6B7280',
      reverseButtons: true,
      focusCancel: true
    });
    return res.isConfirmed;
  }

  showError(text, title = __('Something went wrong', 'easy-email-builder-lite')) {
    Swal.fire({ icon: 'error', title, text, confirmButtonColor: '#0E7C66' });
  }

  renderSavedList() {
    const wrap = document.getElementById('savedList');
    if (!wrap) return;
    wrap.innerHTML = `<div class="pro-notice">
      <span class="pro-notice-icon">${this.utils.icon('lock')}</span>
      <strong>${esc(__('Pro feature', 'easy-email-builder-lite'))}</strong>
      <p>${esc(__('Saved & Global blocks are only available in the Pro version.', 'easy-email-builder-lite'))}</p>
      <a class="pro-notice-link" href="${this.utils.escapeAttr(this.config.upgradeUrl || '')}" target="_blank" rel="noopener">${esc(__('Upgrade to Pro', 'easy-email-builder-lite'))}</a>
    </div>`;
  }

  // Pro blocks are shown as a preview of the separate Pro plugin; none of their code is included here.
  proBlockToast() {
    this.toast(__('This block is available in Easy Email Builder Pro.', 'easy-email-builder-lite'), { url: this.config.upgradeUrl, label: __('Upgrade to Pro', 'easy-email-builder-lite') });
  }

  renderLibrary() {
    const u = this.utils, f = this.factory;
    const chipHtml = (type, label, isWoo) => {
      const iconKey = isWoo ? type.split(':')[1] : type;
      const isPro = f.isProType(type);
      return `<div class="block-chip${isWoo ? ' woo-chip' : ''}${isPro ? ' is-locked' : ''}" draggable="${isPro ? 'false' : 'true'}" data-newtype="${type}" title="${isPro ? esc(__('Available in Easy Email Builder Pro', 'easy-email-builder-lite')) : ''}">
        ${u.icon(iconKey)}<span>${esc(label)}</span>${isPro ? '<span class="pro-badge">' + u.icon('lock') + 'PRO</span>' : ''}
      </div>`;
    };
    document.getElementById('libContent').innerHTML = f.LIB_CONTENT.map(([t, l]) => chipHtml(t, l)).join('');
    document.getElementById('libStructure').innerHTML = f.LIB_STRUCTURE.map(([t, l]) => chipHtml(t, l)).join('');
    document.getElementById('libWoo').innerHTML = f.LIB_WOO.map(([t, l]) => chipHtml('woo:' + t, l, true)).join('');

    document.querySelectorAll('.block-chip.is-locked').forEach(el => {
      el.setAttribute('role', 'button');
      el.setAttribute('tabindex', '0');
      el.addEventListener('click', () => this.proBlockToast());
      el.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.proBlockToast(); }
      });
    });
    this.renderSavedList();
    document.querySelectorAll('.block-chip[draggable="true"]').forEach(el => {
      el.addEventListener('dragstart', () => {
        this.dragType = el.dataset.newtype;
        this.dragBlockId = null;
        el.classList.add('dragging');
      });
      el.addEventListener('dragend', () => el.classList.remove('dragging'));
      // Dragging is not possible on touch screens or by keyboard, so a click adds the block too.
      el.setAttribute('role', 'button');
      el.setAttribute('tabindex', '0');
      el.title = __('Drag onto the email, or click to add', 'easy-email-builder-lite');
      el.addEventListener('click', () => this.addFromPalette(el.dataset.newtype));
      el.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.addFromPalette(el.dataset.newtype); }
      });
    });
  }

  // Adds a new block after the selected top-level block, or at the end.
  addFromPalette(type) {
    const top = this.state.blocks.findIndex(b => b.id === this.state.selectedId || !!this.state.locate(this.state.selectedId, [b]));
    this.dragBlockId = null;
    this.dragType = type;
    this.performDrop(this.state.blocks, top === -1 ? this.state.blocks.length : top + 1, null);
  }

  bindPanelCollapse() {
    document.querySelectorAll('.panel-title.clickable').forEach(t => {
      t.addEventListener('click', () => t.closest('.panel-section').classList.toggle('collapsed'));
    });
  }

  // Tells the user above the email about Pro blocks that are in this template.
  refreshProSummary() {
    const el = document.getElementById('proSummary');
    if (!el) return;
    const f = this.factory;
    const count = list => (list || []).reduce((n, b) => n + (f.isProBlock(b) ? 1 : 0)
      + (b.type === 'group' ? count(b.props.blocks) : 0)
      + (b.type === 'section' ? (b.props.columns || []).reduce((c, col) => c + count(col.blocks), 0) : 0), 0);
    const n = this.state.mode === 'html' ? 0 : count(this.state.blocks);
    el.hidden = !n;
    el.innerHTML = n ? `<span>${f.proSummaryText(n)}</span>${f.proLink(this.state.currentTemplateId)}` : '';
  }

  renderCanvas() {
    this.refreshProSummary();
    if (this.state.mode === 'html') { this.htmlMode.renderPreview(); return; }
    this.renderer.renderCanvas();
    this.attachNestedEvents();
    this.wireChildren(this.canvasEl, this.state.blocks, null);
    this.refreshSelectedSummary();
  }

  // Keeps the text shown beside the selected block's name in step while typing.
  refreshSelectedSummary() {
    const el = this.settingsEl.querySelector('.selected-block-preview');
    const b = this.state.selectedId ? this.state.getBlock(this.state.selectedId) : null;
    if (el && b) el.textContent = this.blockListPreview(b);
  }

  renderSettings() {
    if (this.state.mode === 'html') { this.htmlMode.renderSettings(); return; }
    const b = this.state.selectedId ? this.state.getBlock(this.state.selectedId) : null;
    if (!b) {
      this.settingsEl.innerHTML = `<div class="settings-empty"><svg viewBox="0 0 24 24" fill="none" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3H5a2 2 0 0 0-2 2v4m0 6v4a2 2 0 0 0 2 2h4m6 0h4a2 2 0 0 0 2-2v-4m0-6V5a2 2 0 0 0-2-2h-4"></path></svg>${esc(__('Select a block to edit its content, style, and advanced settings.', 'easy-email-builder-lite'))}</div>`;
      return;
    }
    const blockLabel = this.utils.escapeHtml(this.blockListLabel(b));
    const blockPreview = this.utils.escapeHtml(this.blockListPreview(b));
    if (this.factory.isProBlock(b)) {
      this.settingsEl.innerHTML = `
      <div class="selected-block-heading">
        <span class="selected-block-icon">${this.blockListIcon(b)}</span>
        <strong class="selected-block-name">${blockLabel}</strong>
      </div>
      <div class="panel-section" style="border-bottom:none;">${this.renderer.proPanelHtml(b)}</div>`;
      return;
    }
    this.settingsEl.innerHTML = `
      <div class="tabs">
        <button data-tab="content" class="${this.activeTab === 'content' ? 'active' : ''}">${esc(__('Content', 'easy-email-builder-lite'))}</button>
        <button data-tab="style" class="${this.activeTab === 'style' ? 'active' : ''}">${esc(__('Style', 'easy-email-builder-lite'))}</button>
        <button data-tab="advanced" class="${this.activeTab === 'advanced' ? 'active' : ''}">${esc(__('Advanced', 'easy-email-builder-lite'))}</button>
      </div>
      <div class="selected-block-heading">
        <span class="selected-block-icon">${this.blockListIcon(b)}</span>
        <strong class="selected-block-name">${blockLabel}</strong>
        <span class="selected-block-preview">${blockPreview}</span>
      </div>
      <div class="panel-section" style="border-bottom:none;">
        <div class="tabpane ${this.activeTab === 'content' ? 'active' : ''}" data-pane="content">${this.contentFields(b)}</div>
        <div class="tabpane ${this.activeTab === 'style' ? 'active' : ''}" data-pane="style">${this.styleFields(b)}</div>
        <div class="tabpane ${this.activeTab === 'advanced' ? 'active' : ''}" data-pane="advanced">${this.advancedFields()}</div>
      </div>`;
    this.bindTabEvents();
    this.bindFieldEvents(b);
  }

  isMobile() {
    const shell = document.getElementById('canvasShell');
    return !!(shell && shell.classList.contains('mobile'));
  }

  effProps(b) {
    if (this.isMobile() && b.props.mobile) return Object.assign({}, b.props, b.props.mobile);
    return b.props;
  }

  setProp(b, key, value) {
    if (this.isMobile() && RESP_KEYS.has(key)) {
      b.props.mobile = b.props.mobile || {};
      b.props.mobile[key] = value;
    } else {
      b.props[key] = value;
    }
  }

  deviceBar(b) {
    if (!this.isMobile()) return '';
    const has = b.props.mobile && Object.keys(b.props.mobile).length;
    return `<div class="note" style="background:#EEF6FF;border:1px solid #BFD9F5;padding:8px 10px;border-radius:6px;margin-bottom:10px;">📱 <span>${esc(__('Mobile view: these changes will apply only to mobile devices.', 'easy-email-builder-lite'))}</span>${has ? `<br><button type="button" class="btn" data-reset-mobile style="margin-top:6px;">${esc(__('Reset mobile styles', 'easy-email-builder-lite'))}</button>` : ''}</div>`;
  }
  selectBlock(id) {
    this.state.selectedId = id;
    this.renderCanvas();
    this.renderSettings();
  }

  selectBlockForEditing(id, blockEl) {
    this.state.selectedId = id;
    this.canvasEl.querySelectorAll('.block.selected, .nested-block.selected').forEach(el => el.classList.remove('selected'));
    if (blockEl) blockEl.classList.add('selected');
    this.renderSettings();
  }

  duplicateBlock(id) {
    const loc = this.state.locate(id);
    if (!loc) return;
    const copy = this.state.safeClone(loc.list[loc.index]);
    copy.id = this.utils.uid();
    loc.list.splice(loc.index + 1, 0, copy);
    this.state.selectedId = copy.id;
    this.history.push();
    this.renderCanvas();
    this.renderSettings();
  }

  deleteBlock(id) {
    const loc = this.state.locate(id);
    if (!loc) return;
    loc.list.splice(loc.index, 1);
    if (this.state.selectedId === id) this.state.selectedId = null;
    this.history.push();
    this.renderCanvas();
    this.renderSettings();
    this.toast(__('Block deleted — use Undo to bring it back', 'easy-email-builder-lite'));
  }

  commitEditableField(id, editEl) {
    const field = editEl.dataset.field;
    const b = id ? this.state.getBlock(id) : null;
    if (!b) return;
    const val = this.editableValue(editEl);
    const fallback = editEl.dataset.fallback;
    if (fallback && !b.props[field] && val === String(this.factory.branding[fallback] || '').trim()) return;
    if (b.props[field] !== val) {
      b.props[field] = val;
      this.history.push();
      if (this.state.selectedId === id) this.renderSettings();
      this.renderCanvas();
    }
  }

  editableBlockId(editEl) {
    const nested = editEl.closest('[data-nested]');
    if (nested) return nested.dataset.nested;
    const block = editEl.closest('.block[data-id]');
    return block ? block.dataset.id : null;
  }

  editableValue(editEl) {
    const clone = editEl.cloneNode(true);
    clone.querySelectorAll('.md-mark').forEach(el => el.remove());
    clone.querySelectorAll('.mtag').forEach(el => el.replaceWith(document.createTextNode(el.textContent || '')));
    clone.querySelectorAll('[contenteditable]').forEach(el => el.removeAttribute('contenteditable'));
    const holder = document.createElement('div');
    this.utils.normalizeInlineFormatting(clone);
    holder.innerHTML = this.utils.sanitizeHtml(clone.innerHTML);
    const text = holder.textContent.trim();
    // Typed text that looks like a tag ("<b>") is kept encoded so it stays text.
    return holder.querySelectorAll('*').length || this.utils.hasMarkup(text) ? holder.innerHTML.trim() : text;
  }

  bindInlineEditing() {
    this.ensureInlineToolbar();
    document.addEventListener('selectionchange', () => {
      this.rememberCanvasCaret();
      this.updateInlineToolbar();
    });
  }

  rememberCanvasCaret() {
    const selection = window.getSelection();
    if (!selection || !selection.rangeCount) return;
    const range = selection.getRangeAt(0);
    const node = range.startContainer;
    const el = node.nodeType === Node.ELEMENT_NODE ? node : node.parentElement;
    const editable = el && el.closest ? el.closest('.editable') : null;
    if (!editable || !this.canvasEl.contains(editable) || !editable.contains(range.endContainer)) return;
    const offset = (container, pos) => {
      const before = document.createRange();
      before.selectNodeContents(editable);
      before.setEnd(container, pos);
      return before.toString().replace(/\n/g, '').length;
    };
    this.caret = {
      blockId: this.editableBlockId(editable),
      field: editable.dataset.field,
      inCanvas: true,
      start: offset(range.startContainer, range.startOffset),
      end: offset(range.endContainer, range.endOffset)
    };
  }

  // Replaces the visible-text range [start, end] of a stored value (plain or inline HTML) with a tag.
  insertAtTextOffset(value, start, end, tag) {
    if (!/<[a-z][\s\S]*>/i.test(value)) {
      // Line breaks and ** markers are not visible characters in the canvas.
      const hidden = new Set();
      value.replace(/\*\*(.+?)\*\*/g, (match, inner, at) => {
        [at, at + 1, at + match.length - 2, at + match.length - 1].forEach(i => hidden.add(i));
        return match;
      });
      const index = (target) => {
        let seen = 0;
        let i = 0;
        for (; i < value.length && seen < target; i++) {
          if (value[i] !== '\n' && value[i] !== '\r' && !hidden.has(i)) seen++;
        }
        return i;
      };
      return value.slice(0, index(start)) + tag + value.slice(Math.max(index(start), index(end)));
    }
    const holder = document.createElement('div');
    holder.innerHTML = this.utils.sanitizeHtml(value);
    const locate = (target) => {
      const walker = document.createTreeWalker(holder, NodeFilter.SHOW_TEXT);
      let seen = 0;
      let last = null;
      while (walker.nextNode()) {
        last = walker.currentNode;
        const chars = last.nodeValue;
        for (let i = 0; i <= chars.length; i++) {
          if (seen === target) return [last, i];
          if (i < chars.length && chars[i] !== '\n') seen++;
        }
      }
      return last ? [last, last.nodeValue.length] : [holder, holder.childNodes.length];
    };
    const range = document.createRange();
    range.setStart(...locate(start));
    range.setEnd(...locate(Math.max(start, end)));
    range.deleteContents();
    range.insertNode(document.createTextNode(tag));
    return holder.innerHTML;
  }

  ensureInlineToolbar() {
    if (this.inlineToolbar) return this.inlineToolbar;
    const bar = document.createElement('div');
    bar.className = 'eb-inline-toolbar';
    bar.hidden = true;
    bar.innerHTML = `<div class="eb-inline-toolbar-row">
        <button type="button" data-inline="bold" title="${esc(__('Bold', 'easy-email-builder-lite'))}"><strong>B</strong></button>
        <button type="button" data-inline="italic" title="${esc(__('Italic', 'easy-email-builder-lite'))}"><em>I</em></button>
        <button type="button" data-inline="underline" title="${esc(__('Underline', 'easy-email-builder-lite'))}"><u>U</u></button>
        <button type="button" data-inline="strikeThrough" title="${esc(__('Strikethrough', 'easy-email-builder-lite'))}"><s>S</s></button>
        <label class="eb-inline-color" title="${esc(__('Text color', 'easy-email-builder-lite'))}"><span>A</span><input type="color" data-inline="foreColor" value="#171B21"></label>
        <label class="eb-inline-color" title="${esc(__('Highlight color', 'easy-email-builder-lite'))}"><span>H</span><input type="color" data-inline="hiliteColor" value="#FFF2A8"></label>
        <button type="button" data-inline="link" title="${esc(__('Add link', 'easy-email-builder-lite'))}">${esc(__('Link', 'easy-email-builder-lite'))}</button>
        <button type="button" data-inline="unlink" title="${esc(__('Remove link', 'easy-email-builder-lite'))}">${esc(__('Unlink', 'easy-email-builder-lite'))}</button>
        <button type="button" data-inline="removeFormat" title="${esc(__('Clear formatting', 'easy-email-builder-lite'))}">${esc(__('Clear', 'easy-email-builder-lite'))}</button>
      </div>
      <div class="eb-inline-toolbar-link" hidden>
        <input type="text" data-inline-url placeholder="https://example.com" spellcheck="false">
        <button type="button" data-inline="apply-link">${esc(__('Apply', 'easy-email-builder-lite'))}</button>
        <button type="button" data-inline="cancel-link" aria-label="${esc(__('Cancel link', 'easy-email-builder-lite'))}">×</button>
      </div>`;
    document.body.appendChild(bar);
    this.inlineToolbar = bar;

    bar.addEventListener('mousedown', (event) => {
      if (event.target.closest('button[data-inline]')) event.preventDefault();
    });
    bar.addEventListener('click', (event) => {
      if (event.target.matches('input[type="color"][data-inline]')) return;
      const button = event.target.closest('button[data-inline]');
      if (!button) return;
      const command = button.dataset.inline;
      if (command === 'link') return this.showInlineLinkInput();
      if (command === 'cancel-link') return this.hideInlineLinkInput();
      if (command === 'apply-link') return this.applyInlineLink();
      this.applyInlineCommand(command);
    });
    bar.addEventListener('change', (event) => {
      if (event.target.matches('input[type="color"][data-inline]')) {
        this.applyInlineCommand(event.target.dataset.inline, event.target.value);
      }

    });
    bar.addEventListener('keydown', (event) => {
      if (!event.target.matches('[data-inline-url]')) return;
      if (event.key === 'Enter') {
        event.preventDefault();
        this.applyInlineLink();
      } else if (event.key === 'Escape') {
        event.preventDefault();
        this.hideInlineLinkInput();
      }
    });
    return bar;
  }

  showInlineLinkInput() {
    const bar = this.inlineToolbar;
    if (!bar || !this.inlineRange) return;
    bar.querySelector('.eb-inline-toolbar-row').hidden = true;
    const row = bar.querySelector('.eb-inline-toolbar-link');
    row.hidden = false;
    const input = row.querySelector('[data-inline-url]');
    input.value = 'https://';
    input.focus();
    input.select();
  }

  hideInlineLinkInput() {
    const bar = this.inlineToolbar;
    if (!bar) return;
    bar.querySelector('.eb-inline-toolbar-row').hidden = false;
    const row = bar.querySelector('.eb-inline-toolbar-link');
    row.hidden = true;
    row.querySelector('[data-inline-url]').value = '';
  }

  updateInlineToolbar() {
    const bar = this.ensureInlineToolbar();
    if (bar.contains(document.activeElement)) return;

    // HTML import mode: selection lives inside iframe.
    if (this.state && this.state.mode === 'html' && this.htmlMode) {
      const ctx = this.htmlMode.getInlineContext();
      if (ctx) {
        const { range, rect } = ctx;
        this.inlineEditEl = ctx.editable;
        this.inlineRange = range;
        this._inlineDoc = ctx.doc;
        this._inlineHtmlMode = true;
        this.hideInlineLinkInput();
        bar.hidden = false;
        const left = rect.left + window.scrollX + rect.width / 2;
        const top = rect.top + window.scrollY > 48 ? rect.top + window.scrollY - 46 : rect.bottom + window.scrollY + 8;
        bar.style.left = `${Math.max(130, left)}px`;
        bar.style.top = `${Math.max(8, top)}px`;
        return;
      }
    }

    this._inlineDoc = null;
    this._inlineHtmlMode = false;
    const selection = window.getSelection();
    if (!selection || selection.isCollapsed || !selection.rangeCount) return this.hideInlineToolbar();
    const anchor = selection.anchorNode;
    const focus = selection.focusNode;
    const anchorEl = anchor && (anchor.nodeType === Node.ELEMENT_NODE ? anchor : anchor.parentElement);
    const focusEl = focus && (focus.nodeType === Node.ELEMENT_NODE ? focus : focus.parentElement);
    const editable = anchorEl && anchorEl.closest ? anchorEl.closest('.editable') : null;
    if (!editable || !this.canvasEl.contains(editable) || (focusEl && !editable.contains(focusEl))) return this.hideInlineToolbar();
    const range = selection.getRangeAt(0);
    const rect = range.getBoundingClientRect();
    if (!rect || (!rect.width && !rect.height)) return this.hideInlineToolbar();
    this.inlineEditEl = editable;
    this.inlineRange = range.cloneRange();
    this.hideInlineLinkInput();
    bar.hidden = false;
    const left = rect.left + window.scrollX + rect.width / 2;
    const top = rect.top + window.scrollY > 48 ? rect.top + window.scrollY - 46 : rect.bottom + window.scrollY + 8;
    bar.style.left = `${Math.max(130, left)}px`;
    bar.style.top = `${Math.max(8, top)}px`;
  }

  hideInlineToolbar() {
    if (this.inlineToolbar && !this.inlineToolbar.hidden) {
      this.hideInlineLinkInput();
      this.inlineToolbar.hidden = true;
    }
    this.inlineEditEl = null;
    this.inlineRange = null;
  }

  applyInlineCommand(command, value) {
    if (this._inlineHtmlMode && this.htmlMode) {
      this.htmlMode.applyInlineCommand(command, value, this.inlineRange);
      return;
    }
    const editEl = this.inlineEditEl;
    if (!editEl || !this.inlineRange || !this.canvasEl.contains(editEl)) return;
    const selection = window.getSelection();
    selection.removeAllRanges();
    selection.addRange(this.inlineRange);
    // Underline and strikethrough as tags, colours as CSS.
    document.execCommand('styleWithCSS', false, !['underline', 'strikeThrough'].includes(command));
    document.execCommand(command, false, value);
    this.commitEditableField(this.editableBlockId(editEl), editEl);
    this.hideInlineToolbar();
  }

  applyInlineLink() {
    const bar = this.inlineToolbar;
    if (!bar) return;
    const input = bar.querySelector('[data-inline-url]');
    const safe = this.utils.safeUrl(input.value, { allowMergeTag: true, allowResetLink: true });
    if (!safe) {
      this.toast(__('Enter a valid http(s), mailto, tel, or merge-tag URL', 'easy-email-builder-lite'));
      return;
    }
    this.applyInlineCommand('createLink', safe);
  }

  scrollBlockIntoView(id) {
    requestAnimationFrame(() => {
      const el = this.canvasEl.querySelector(`.block[data-id="${id}"]`) || this.canvasEl.querySelector(`[data-nested="${id}"]`);
      if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  }

  showDropIndicator(rect, edge) {
    if (!this.dropIndicatorEl) return;
    const el = this.dropIndicatorEl;
    el.style.left = rect.left + 'px';
    el.style.width = rect.width + 'px';
    el.style.top = (edge === 'before' ? rect.top : rect.bottom) - 2 + 'px';
    el.classList.add('show');
  }

  hideDropIndicator() {
    if (this.dropIndicatorEl) this.dropIndicatorEl.classList.remove('show');
  }

  clearDropIndicators() {
    this.hideDropIndicator();
  }

  attachNestedEvents() {
    this.canvasEl.querySelectorAll('.nested-block').forEach(el => {
      const id = el.dataset.nested;
      el.querySelector('.nested-block-inner').addEventListener('click', e => { e.stopPropagation(); this.selectBlock(id); });
      const up = el.querySelector('[data-nmove="up"]');
      const down = el.querySelector('[data-nmove="down"]');
      if (up) up.addEventListener('click', e => { e.stopPropagation(); this.moveBlock(id, -1); });
      if (down) down.addEventListener('click', e => { e.stopPropagation(); this.moveBlock(id, 1); });
      const dup = el.querySelector('[data-ndup]');
      if (dup) dup.addEventListener('click', e => { e.stopPropagation(); this.duplicateBlock(id); });
      el.querySelector('[data-ndel]').addEventListener('click', e => { e.stopPropagation(); this.deleteBlock(id); });
    });
    this.canvasEl.querySelectorAll('[data-addnested]').forEach(btn => {
      btn.addEventListener('click', e => {
        e.stopPropagation();
        const [secId, colIndex] = btn.dataset.addnested.split(':');
        this.openNestedPicker(btn, secId, parseInt(colIndex));
      });
    });
  }

  // Swaps a block with the one above (-1) or below (1) it in the same container.
  moveBlock(id, dir) {
    const loc = this.state.locate(id);
    if (!loc) return;
    const newIndex = loc.index + dir;
    if (newIndex < 0 || newIndex >= loc.list.length) return;
    const tmp = loc.list[loc.index];
    loc.list[loc.index] = loc.list[newIndex];
    loc.list[newIndex] = tmp;
    this.state.selectedId = id;
    this.history.push();
    this.renderCanvas();
    this.renderSettings();
    const el = this.canvasEl.querySelector(`.block[data-id="${id}"], [data-nested="${id}"]`);
    if (el) el.scrollIntoView({ block: 'nearest' });
  }

  openNestedPicker(anchor, secId, colIndex) {
    this.closePicker();
    const u = this.utils, f = this.factory;
    const picker = document.createElement('div');
    picker.className = 'nested-picker';
    const opts = [
      ['heading', __('Heading', 'easy-email-builder-lite')], ['text', __('Text', 'easy-email-builder-lite')], ['image', __('Image', 'easy-email-builder-lite')], ['button', __('Button', 'easy-email-builder-lite')], ['social', __('Social', 'easy-email-builder-lite')], ['divider', __('Divider', 'easy-email-builder-lite')], ['html', 'HTML'],
      ['video', __('Video', 'easy-email-builder-lite')], ['rating', __('Rating', 'easy-email-builder-lite')], ['testimonial', __('Quote', 'easy-email-builder-lite')], ['iconlist', __('Icon list', 'easy-email-builder-lite')], ['table', __('Table', 'easy-email-builder-lite')], ['signature', __('Signature', 'easy-email-builder-lite')], ['gallery', __('Gallery', 'easy-email-builder-lite')], ['progress', __('Progress', 'easy-email-builder-lite')],
      ['woo:product', __('Product', 'easy-email-builder-lite')], ['woo:order', __('Order', 'easy-email-builder-lite')], ['woo:customer', __('Customer', 'easy-email-builder-lite')], ['woo:coupon', __('Coupon', 'easy-email-builder-lite')], ['woo:shipping', __('Shipping', 'easy-email-builder-lite')], ['woo:payment', __('Payment', 'easy-email-builder-lite')], ['woo:subscription', __('Subscription', 'easy-email-builder-lite')], ['woo:store_address', __('Store address', 'easy-email-builder-lite')]
    ];
    picker.innerHTML = opts.map(([t, l]) => {
      const isPro = f.isProType(t);
      return `<button data-picktype="${t}" class="${isPro ? 'is-locked' : ''}" title="${isPro ? esc(__('Available in Easy Email Builder Pro', 'easy-email-builder-lite')) : ''}">${esc(l)}${isPro ? ' ' + u.icon('lock') : ''}</button>`;
    }).join('');
    const rect = anchor.getBoundingClientRect();
    (document.getElementById('eb-app') || document.body).appendChild(picker);
    // Keep the whole list on screen: below the button when it fits, otherwise above it.
    const box = picker.getBoundingClientRect();
    const below = rect.bottom + 4;
    picker.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - box.width - 8)) + 'px';
    picker.style.top = Math.max(8, below + box.height > window.innerHeight - 8 ? rect.top - box.height - 4 : below) + 'px';
    this.activePicker = picker;
    picker.querySelectorAll('button').forEach(btn => {
      btn.addEventListener('click', () => {
        if (f.isProType(btn.dataset.picktype)) { this.proBlockToast(); return; }
        const [type, subtype] = btn.dataset.picktype.split(':');
        const section = this.state.getBlock(secId);
        const nb = f.newBlock(type, subtype);
        section.props.columns[colIndex].blocks.push(nb);
        this.state.selectedId = nb.id;
        this.history.push();
        this.renderCanvas();
        this.renderSettings();
        this.closePicker();
      });
    });
    setTimeout(() => document.addEventListener('click', this._closePickerOnceBound || (this._closePickerOnceBound = (e) => this.closePickerOnce(e))), 0);
  }
  closePickerOnce(e) { if (this.activePicker && !this.activePicker.contains(e.target)) this.closePicker(); }
  closePicker() {
    if (this.activePicker) {
      this.activePicker.remove();
      this.activePicker = null;
      if (this._closePickerOnceBound) document.removeEventListener('click', this._closePickerOnceBound);
    }
  }

  performDrop(targetList, targetIndex, canAccept) {
    const f = this.factory;
    if (this.dragBlockId) {
      const loc = this.state.locate(this.dragBlockId);
      if (!loc) { this.dragBlockId = null; return; }
      if (canAccept && !canAccept(loc.list[loc.index].type)) {
        this.toast(__('That block type can\'t go inside a Group', 'easy-email-builder-lite'));
        this.dragBlockId = null;
        return;
      }
      const [moved] = loc.list.splice(loc.index, 1);
      let idx = targetIndex;
      if (loc.list === targetList && loc.index < targetIndex) idx--;
      targetList.splice(idx, 0, moved);
      this.dragBlockId = null;
      this.state.selectedId = moved.id;
      this.history.push();
      this.renderCanvas();
      this.renderSettings();
      return;
    }
    if (this.dragType) {
      const dt = this.dragType;
      this.dragType = null;
      let newB = null;
      if (dt.startsWith('woo:')) {
        newB = f.newBlock('woo', dt.split(':')[1]);
      } else {
        newB = f.newBlock(dt);
      }
      if (!newB) return;
      if (canAccept && !canAccept(newB.type)) {
        this.toast(__('That block type can\'t go inside a Group', 'easy-email-builder-lite'));
        return;
      }
      targetList.splice(targetIndex, 0, newB);
      this.state.selectedId = newB.id;
      this.history.push();
      this.renderCanvas();
      this.renderSettings();
      this.scrollBlockIntoView(newB.id);
    }
  }

  bindContainerDnD(containerEl, list, canAccept) {
    containerEl.addEventListener('dragover', e => {
      e.preventDefault(); e.stopPropagation();
      const rect = containerEl.getBoundingClientRect();
      this.showDropIndicator(rect, 'after');
    });
    containerEl.addEventListener('drop', e => {
      e.preventDefault(); e.stopPropagation();
      let index = list.length;
      const target = e.target.closest('.block');
      if (target && target.parentElement === containerEl) {
        const rect = target.getBoundingClientRect();
        const before = (e.clientY - rect.top) < rect.height / 2;
        const ti = list.findIndex(b => b.id === target.dataset.id);
        if (ti !== -1) index = before ? ti : ti + 1;
      }
      this.performDrop(list, index, canAccept);
      this.clearDropIndicators();
    });
  }

  bindBlockNodeEvents(el, id, list, canAccept) {
    el.addEventListener('click', e => {
      if (e.target.closest('.block-toolbar') || e.target.closest('.nested-block') || e.target.closest('[data-addnested]')) return;
      e.stopPropagation();
      this.selectBlock(id);
    });
    el.querySelectorAll(':scope > .block-toolbar [data-move]').forEach(btn => {
      btn.addEventListener('click', e => { e.stopPropagation(); this.moveBlock(id, Number(btn.dataset.move)); });
    });
    const dup = el.querySelector(':scope > .block-toolbar .dup-btn');
    if (dup) dup.addEventListener('click', e => { e.stopPropagation(); this.duplicateBlock(id); });
    el.querySelector('.del-btn').addEventListener('click', e => { e.stopPropagation(); this.deleteBlock(id); });

    el.addEventListener('dragstart', e => {
      if (e.target.closest('.editable')) { e.preventDefault(); return; }
      e.stopPropagation();
      this.dragBlockId = id;
      this.dragType = null;
      setTimeout(() => { el.style.opacity = '0.35'; }, 0);
    });
    el.addEventListener('dragend', () => { el.style.opacity = '1'; this.clearDropIndicators(); });
    el.addEventListener('dragover', e => {
      e.preventDefault(); e.stopPropagation();
      const rect = el.getBoundingClientRect();
      const before = (e.clientY - rect.top) < rect.height / 2;
      this.showDropIndicator(rect, before ? 'before' : 'after');
    });
    el.addEventListener('drop', e => {
      e.preventDefault(); e.stopPropagation();
      const rect = el.getBoundingClientRect();
      const before = (e.clientY - rect.top) < rect.height / 2;
      const targetIndex = list.findIndex(b => b.id === id);
      this.performDrop(list, before ? targetIndex : targetIndex + 1, canAccept);
      this.clearDropIndicators();
    });

    el.querySelectorAll('.editable').forEach(edit => {
      if (edit.closest('.block') !== el) return;
      edit.setAttribute('contenteditable', 'true');
      edit.addEventListener('click', ev => {
        ev.stopPropagation();
        this.selectBlockForEditing(id, el);
      });
      edit.addEventListener('focus', () => this.selectBlockForEditing(id, el));
      edit.addEventListener('blur', () => this.commitEditableField(id, edit));
    });
  }

  groupCanAccept(t) { return !GROUP_DISALLOWED.includes(t); }

  wireChildren(containerEl, list, canAccept) {
    containerEl.querySelectorAll(':scope > .block').forEach(el => {
      const id = el.dataset.id;
      this.bindBlockNodeEvents(el, id, list, canAccept);
      const b = this.state.getBlock(id);
      if (b && b.type === 'group') {
        const inner = el.querySelector('[data-group-container]');
        if (inner) {
          this.bindContainerDnD(inner, b.props.blocks, (t) => this.groupCanAccept(t));
          this.wireChildren(inner, b.props.blocks, (t) => this.groupCanAccept(t));
        }
      }
    });
  }

  bindCanvasDropZone() {
    this.canvasEl.addEventListener('dragover', e => {
      e.preventDefault();
      const rect = this.canvasEl.getBoundingClientRect();
      this.showDropIndicator(rect, 'after');
    });
    this.canvasEl.addEventListener('drop', e => {
      e.preventDefault();
      let index = this.state.blocks.length;
      const target = e.target.closest('.block');
      if (target && target.parentElement === this.canvasEl) {
        const rect = target.getBoundingClientRect();
        const before = (e.clientY - rect.top) < rect.height / 2;
        const ti = this.state.blocks.findIndex(b => b.id === target.dataset.id);
        if (ti !== -1) index = before ? ti : ti + 1;
      }
      this.performDrop(this.state.blocks, index, null);
      this.clearDropIndicators();
    });
    this.canvasEl.addEventListener('blur', e => {
      if (e.target.classList && e.target.classList.contains('editable') && e.target.closest('.nested-block')) {
        const nb = e.target.closest('.nested-block');
        this.commitEditableField(nb.dataset.nested, e.target);
      }
    }, true);
  }

  bindTabEvents() {
    this.settingsEl.querySelectorAll('.tabs button').forEach(btn => {
      btn.addEventListener('click', () => { this.activeTab = btn.dataset.tab; this.renderSettings(); });
    });
  }

  contentFields(b) {
    const p = b.props;
    const u = this.utils;
    if (b.type === 'woo') return this.wooPanel.contentFields(b);
    switch (b.type) {
      case 'header': return `<div class="field"><label>${esc(__('Layout', 'easy-email-builder-lite'))}</label><select data-field="layout">
          <option value="text_only" ${p.layout === 'text_only' ? 'selected' : ''}>${esc(__('Only brand name', 'easy-email-builder-lite'))}</option>
          <option value="logo_only" ${p.layout === 'logo_only' ? 'selected' : ''}>${esc(__('Only logo', 'easy-email-builder-lite'))}</option>
          <option value="logo_text" ${p.layout === 'logo_text' ? 'selected' : ''}>${esc(__('Logo with brand name', 'easy-email-builder-lite'))}</option>
        </select></div>`
        + (p.layout !== 'text_only' ? this.imageFieldHtml('logo', __('Logo', 'easy-email-builder-lite'), p.logo) : '')
        + (p.layout !== 'logo_only' ? this.textField('text', __('Brand name text', 'easy-email-builder-lite'), p.text, true) : '');
      case 'brandlogo': return this.imageFieldHtml('src', __('Logo image', 'easy-email-builder-lite'), p.src) + this.textField('link', __('Link URL (optional)', 'easy-email-builder-lite'), p.link);
      case 'heading': return this.textareaField('text', __('Text', 'easy-email-builder-lite'), p.text, true);
      case 'text': return this.textareaField('text', __('Text', 'easy-email-builder-lite'), p.text, true) + `<p class="note">${esc(__('Tip: put **double asterisks** around words to make them bold.', 'easy-email-builder-lite'))}</p>`;
      case 'image': return this.imageFieldHtml('src', __('Image', 'easy-email-builder-lite'), p.src) + this.textField('alt', __('Alt text', 'easy-email-builder-lite'), p.alt) + this.textField('link', __('Link URL (optional)', 'easy-email-builder-lite'), p.link);
      case 'button': return this.textField('text', __('Button text', 'easy-email-builder-lite'), p.text, true) + this.textField('link', __('Link URL', 'easy-email-builder-lite'), p.link);
      case 'divider': return `<p class="note">${esc(__('No content fields for dividers — see Style tab.', 'easy-email-builder-lite'))}</p>`;
      case 'spacer': return `<p class="note">${esc(__('No content fields for spacers — see Style tab.', 'easy-email-builder-lite'))}</p>`;
      case 'html': return `<div class="field"><label>${esc(__('Raw HTML', 'easy-email-builder-lite'))}</label><textarea class="code" data-field="code">${u.escapeHtml(p.code)}</textarea></div><p class="note">${esc(__('Written directly into the exported email. You are responsible for keeping it email-client-safe.', 'easy-email-builder-lite'))}</p>`;
      case 'section': return this.sectionContentFields(b);
      case 'group': return `<p class="note">${esc(__('Drag any block from the left panel directly onto this group in the canvas, or drag existing blocks in and out to reorder. Header, Footer, and other Group blocks can\'t go inside a group.', 'easy-email-builder-lite'))}</p>`;
      case 'footer': return `<div class="field"><label>${esc(__('Logo and name', 'easy-email-builder-lite'))}</label><select data-field="layout">
          ${[['none', __('None', 'easy-email-builder-lite')], ['logo_only', __('Only logo', 'easy-email-builder-lite')], ['text_only', __('Only brand name', 'easy-email-builder-lite')], ['logo_text', __('Logo with brand name', 'easy-email-builder-lite')]].map(([v, l]) => `<option value="${v}" ${(p.layout || 'none') === v ? 'selected' : ''}>${esc(l)}</option>`).join('')}
        </select></div>`
        + (['logo_only', 'logo_text'].includes(p.layout) ? this.imageFieldHtml('logo', __('Logo', 'easy-email-builder-lite'), p.logo || '') : '')
        + (['text_only', 'logo_text'].includes(p.layout) ? this.textField('brandName', __('Brand name text', 'easy-email-builder-lite'), p.brandName || '', true) : '')
        + this.textareaField('text', __('Footer text', 'easy-email-builder-lite'), p.text, true) + this.textField('unsub', __('Unsubscribe label', 'easy-email-builder-lite'), p.unsub) + this.textField('unsubUrl', __('Unsubscribe link URL', 'easy-email-builder-lite'), p.unsubUrl, true);
      case 'rating': return this.rangeField('max', __('Total stars', 'easy-email-builder-lite'), p.max, 1, 10) + this.rangeField('value', __('Stars filled', 'easy-email-builder-lite'), Math.min(p.value || 0, p.max || 5), 0, p.max || 5) + this.textField('label', __('Label text', 'easy-email-builder-lite'), p.label, true);
      case 'iconlist': {
        if (!Array.isArray(p.items) || !p.items.length) {
          const normalized = u.iconListItems(p);
          p.items = normalized.length ? normalized : [{ id: u.uid('ic'), icon: '✅', text: __('List item', 'easy-email-builder-lite'), link: '' }];
          b.props.items = p.items;
        }
        return this.iconListFieldHtml(p.items);
      }
      case 'gallery': {
        if (!Array.isArray(p.images) || !p.images.length) p.images = [p.image1,p.image2,p.image3].filter(Boolean);
        if (!Array.isArray(p.images) || !p.images.length) p.images = [u.PLACEHOLDER_IMG];
        const galleryCols = [1,2,3,4].includes(parseInt(p.columns,10)) ? parseInt(p.columns,10) : 3;
        if (p.columns !== galleryCols) { p.columns = galleryCols; b.props.columns = galleryCols; }
        const imgs = p.images.map((src,i)=>`<div style="border:1px solid var(--border,#E2E5EA);border-radius:8px;padding:8px;margin-bottom:8px;background:#fff;"><div style="display:flex;gap:8px;align-items:center;margin-bottom:8px;"><img src="${u.escapeAttr(src||u.PLACEHOLDER_IMG)}" style="width:56px;height:56px;object-fit:cover;border-radius:6px;border:1px solid #eee;" ${u.onerr()}><div style="flex:1;min-width:0;"><input type="text" data-gallery-alt="${i}" value="${u.escapeAttr((p.alts || [])[i] || '')}" placeholder="${esc(sprintf(
        /* translators: %d: image number. */
        __('Describe image %d (alt text)', 'easy-email-builder-lite'), i + 1))}" aria-label="${esc(sprintf(
        /* translators: %d: image number. */
        __('Alt text for image %d', 'easy-email-builder-lite'), i + 1))}" maxlength="300" style="width:100%;"></div></div><div style="display:flex;gap:6px;"><button type="button" class="btn" data-gallery-pick="${i}">${esc(__('Replace', 'easy-email-builder-lite'))}</button><button type="button" class="btn" data-gallery-remove="${i}">${esc(__('Remove', 'easy-email-builder-lite'))}</button></div></div>`).join('');
        return `<div class="field"><label>${esc(__('Columns', 'easy-email-builder-lite'))}</label><select data-field="columns">${[1,2,3,4].map(n=>`<option value="${n}" ${galleryCols===n?'selected':''}>${esc(sprintf(
        /* translators: %d: number of columns. */
        _n('%d column', '%d columns', n, 'easy-email-builder-lite'), n))}</option>`).join('')}</select></div><div class="field"><label>${esc(__('Images', 'easy-email-builder-lite'))}</label>${imgs || `<p class="note">${esc(__('No images yet.', 'easy-email-builder-lite'))}</p>`}<button type="button" class="btn" data-gallery-add style="margin-top:8px;">${esc(__('+ Add image', 'easy-email-builder-lite'))}</button></div>`;
      }
      case 'progress': return this.textField('label', __('Label', 'easy-email-builder-lite'), p.label, true) + this.rangeField('percent', __('Percent', 'easy-email-builder-lite'), p.percent, 0, 100);
      default: return '';
    }
  }
  spacingFields(b) {
    const u = this.utils;
    const loc = this.state.locate(b.id);
    const nested = !!(loc && loc.list !== this.state.blocks);
    const sp = u.getSpacing(b.type, this.effProps(b), nested);

    const sides = [
      ['top', __('Top', 'easy-email-builder-lite')],
      ['right', __('Right', 'easy-email-builder-lite')],
      ['bottom', __('Bottom', 'easy-email-builder-lite')],
      ['left', __('Left', 'easy-email-builder-lite')]
    ];

    const group = (kind, title) => `
      <div class="spacing-control" style="margin-bottom:12px;">
        <p class="note" style="font-weight:700;margin:8px 0 6px;">
          ${title}
        </p>

        <div class="spacing-grid"
            style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;">

          ${sides.map(([key, label]) => `
            <div class="field" style="min-width:0;margin:0;">
              <label style="display:block;font-size:11px;margin-bottom:4px;">
                ${esc(label)}
              </label>

              <input
                type="number"
                min="0"
                max="200"
                step="1"
                data-spacing="${kind}"
                data-side="${key}"
                value="${sp[kind][key]}"
                style="width:100%;min-width:0;box-sizing:border-box;padding:6px 3px;"
              >
            </div>
          `).join('')}

        </div>
      </div>
    `;

    return `
      <div class="divider-line"></div>
      <p class="panel-title">${esc(__('Spacing', 'easy-email-builder-lite'))}</p>
      ${group('padding', __('Padding', 'easy-email-builder-lite'))}
      ${group('margin', __('Margin', 'easy-email-builder-lite'))}
    `;
  }
  sectionContentFields(b) {
    return `<div class="field"><label>${esc(__('Columns', 'easy-email-builder-lite'))}</label>
      <div class="align-group" data-role="colcount">
        ${[1, 2, 3, 4].map(n => `<button data-val="${n}" class="${b.props.columns.length === n ? 'active' : ''}">${n}</button>`).join('')}
      </div></div>
      <p class="note">${esc(__('Add blocks inside each column directly on the canvas using "+ Add block". Reorder nested blocks with the ↑ / ↓ buttons.', 'easy-email-builder-lite'))}</p>`;
  }

  styleFields(b) {
    const p = this.effProps(b);
    let html = this.deviceBar(b);
    switch (b.type) {
      case 'header':
        html += this.colorField('bg', __('Background', 'easy-email-builder-lite'), p.bg) + this.gradientFields(p) + this.colorField('color', __('Text color', 'easy-email-builder-lite'), p.color) + this.rangeField('fontSize', __('Font size', 'easy-email-builder-lite'), p.fontSize, 12, 40) + this.alignField(p.align) + this.rangeField('padY', __('Vertical padding', 'easy-email-builder-lite'), p.padY, 0, 60);
        if (p.layout !== 'text_only') html += this.rangeField('logoHeight', __('Logo height', 'easy-email-builder-lite'), p.logoHeight, 20, 80);
        html += `<div class="divider-line"></div>` + this.bgImageFields(p) + this.colorField('overlay', __('Overlay color (rgba)', 'easy-email-builder-lite'), p.overlay);
        break;
      case 'brandlogo':
        html += this.rangeField('width', __('Logo height (px)', 'easy-email-builder-lite'), p.width, 20, 120) + this.alignField(p.align) + this.rangeField('padY', __('Vertical padding', 'easy-email-builder-lite'), p.padY, 0, 60);
        break;
      case 'heading':
        html += this.backgroundField(b, p) + this.colorField('color', __('Text color', 'easy-email-builder-lite'), p.color) + this.rangeField('fontSize', __('Font size', 'easy-email-builder-lite'), p.fontSize, 14, 48) + this.toggleField('bold', __('Bold', 'easy-email-builder-lite'), p.bold) + this.alignField(p.align) + this.rangeField('padY', __('Top padding', 'easy-email-builder-lite'), p.padY, 0, 60);
        html += `<div class="divider-line"></div>` + this.typographyFields(p);
        break;
      case 'text':
        html += this.backgroundField(b, p) + this.colorField('color', __('Text color', 'easy-email-builder-lite'), p.color) + this.rangeField('fontSize', __('Font size', 'easy-email-builder-lite'), p.fontSize, 11, 28) + this.rangeField('lineHeight', __('Line height', 'easy-email-builder-lite'), p.lineHeight, 1.0, 2.2, 0.1) + this.alignField(p.align) + this.rangeField('padY', __('Vertical padding', 'easy-email-builder-lite'), p.padY, 0, 60);
        html += `<div class="divider-line"></div>` + this.typographyFields(p);
        break;
      case 'image':
        html += this.toggleField('fullBleed', __('Edge-to-edge (no side margins)', 'easy-email-builder-lite'), p.fullBleed) + this.rangeField('width', __('Image size (% of width)', 'easy-email-builder-lite'), p.width || 100, 10, 100) + this.alignField(p.align) + this.rangeField('radius', __('Corner radius', 'easy-email-builder-lite'), p.radius, 0, 40) + this.rangeField('padY', __('Vertical padding', 'easy-email-builder-lite'), p.padY, 0, 60);
        break;
      case 'button':
        html += this.colorField('bg', __('Background', 'easy-email-builder-lite'), p.bg) + this.colorField('color', __('Text color', 'easy-email-builder-lite'), p.color) + this.rangeField('fontSize', __('Font size', 'easy-email-builder-lite'), p.fontSize, 11, 22) + this.rangeField('radius', __('Corner radius (40 = pill)', 'easy-email-builder-lite'), p.radius, 0, 40) + this.alignField(p.align) + this.rangeField('padY', __('Vertical padding', 'easy-email-builder-lite'), p.padY, 0, 60);
        html += `<div class="divider-line"></div><p class="panel-title">${esc(__('Advanced button style', 'easy-email-builder-lite'))}</p>`;
        html += this.rangeField('borderWidth', __('Border width', 'easy-email-builder-lite'), p.borderWidth, 0, 6) + this.colorField('borderColor', __('Border color', 'easy-email-builder-lite'), p.borderColor);
        html += this.toggleField('fullWidth', __('Full width', 'easy-email-builder-lite'), p.fullWidth) + this.toggleField('uppercase', __('Uppercase text', 'easy-email-builder-lite'), p.uppercase) + this.toggleField('shadow', __('Drop shadow', 'easy-email-builder-lite'), p.shadow);
        break;
      case 'divider':
        html += this.backgroundField(b, p) + this.colorField('color', __('Line color', 'easy-email-builder-lite'), p.color) + this.rangeField('thickness', __('Thickness', 'easy-email-builder-lite'), p.thickness, 1, 8) + this.rangeField('padY', __('Vertical padding', 'easy-email-builder-lite'), p.padY, 0, 60);
        break;
      case 'spacer':
        html += this.rangeField('height', __('Height', 'easy-email-builder-lite'), p.height, 4, 120);
        break;
      case 'html':
        html += `<p class="note">${esc(__('Style your HTML block using inline styles inside the code itself (Content tab).', 'easy-email-builder-lite'))}</p>`;
        break;
      case 'section':
        html += this.colorField('bg', __('Background color', 'easy-email-builder-lite'), p.bg === 'transparent' ? '#FFFFFF' : p.bg)
          + `<div class="switch-row"><label>${esc(__('Transparent background', 'easy-email-builder-lite'))}</label><button class="switch ${p.bg === 'transparent' ? 'on' : ''}" data-togglebg="section"></button></div>`
          + this.gradientFields(p)
          + `<div class="divider-line"></div>` + this.bgImageFields(p)
          + `<div class="field"><label>${esc(__('Vertical alignment of columns', 'easy-email-builder-lite'))}</label><select data-field="valign">${['top', 'middle', 'bottom'].map(v => `<option value="${v}" ${(p.valign || 'top') === v ? 'selected' : ''}>${esc(VALIGN_LABELS[v])}</option>`).join('')}</select></div>`
          + this.toggleField('stackOnMobile', __('Stack columns on mobile', 'easy-email-builder-lite'), p.stackOnMobile)
          + this.rangeField('padY', __('Top padding', 'easy-email-builder-lite'), p.padY, 0, 60) + this.rangeField('padX', __('Side padding', 'easy-email-builder-lite'), p.padX != null ? p.padX : 24, 0, 60) + this.rangeField('marginY', __('Outer margin', 'easy-email-builder-lite'), p.marginY || 0, 0, 60)
          + `<div class="field"><label>${esc(__('Column widths (%)', 'easy-email-builder-lite'))}</label>`
          + p.columns.map((c, i) => `<div class="range-row" style="margin-bottom:6px;"><span class="val" style="width:70px;text-align:left;">${esc(sprintf(
        /* translators: %d: column number. */
        __('Col %d', 'easy-email-builder-lite'), i + 1))}</span><input type="range" data-colwidth="${i}" min="10" max="90" value="${c.width}"><span class="val">${c.width}%</span></div>`).join('')
          + `</div>`;
        break;
      case 'group':
        html += `<div class="field"><label>${esc(__('Width', 'easy-email-builder-lite'))}</label><div class="align-group" data-role="widthmode">
            <button data-val="container" class="${p.widthMode !== 'full' ? 'active' : ''}">${esc(__('Container', 'easy-email-builder-lite'))}</button>
            <button data-val="full" class="${p.widthMode === 'full' ? 'active' : ''}">${esc(__('Full width', 'easy-email-builder-lite'))}</button>
          </div></div>`
          + this.colorField('bg', __('Background color', 'easy-email-builder-lite'), p.bg === 'transparent' ? '#FFFFFF' : p.bg)
          + `<div class="switch-row"><label>${esc(__('Transparent background', 'easy-email-builder-lite'))}</label><button class="switch ${p.bg === 'transparent' ? 'on' : ''}" data-togglebg="group"></button></div>`
          + this.gradientFields(p)
          + `<div class="divider-line"></div>` + this.bgImageFields(p)
          + (p.widthMode === 'full' ? '' : this.rangeField('radius', __('Corner radius', 'easy-email-builder-lite'), p.radius || 0, 0, 60) + `<div class="field"><label>${esc(__('Rounded corners', 'easy-email-builder-lite'))}</label><select data-field="roundCorners">${[['all', __('All corners', 'easy-email-builder-lite')], ['top', __('Top only', 'easy-email-builder-lite')], ['bottom', __('Bottom only', 'easy-email-builder-lite')]].map(([v, l]) => `<option value="${v}" ${(p.roundCorners || 'all') === v ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></div>`)
          + this.rangeField('padY', __('Inner padding (top/bottom)', 'easy-email-builder-lite'), p.padY, 0, 60) + this.rangeField('padX', __('Inner padding (left/right)', 'easy-email-builder-lite'), p.padX, 0, 60) + this.rangeField('marginY', __('Outer margin', 'easy-email-builder-lite'), p.marginY, 0, 60)
          + `<p class="note">${esc(__('Container keeps the block inset from the email\'s edges like other blocks. Full width stretches it edge-to-edge — useful for banner-style backgrounds.', 'easy-email-builder-lite'))}</p>`;
        break;
      case 'footer':
        if (['logo_only', 'logo_text'].includes(p.layout)) html += this.rangeField('logoHeight', __('Logo height', 'easy-email-builder-lite'), p.logoHeight || 32, 20, 80);
        html += this.colorField('bg', __('Background', 'easy-email-builder-lite'), p.bg) + this.colorField('color', __('Text color', 'easy-email-builder-lite'), p.color) + this.rangeField('fontSize', __('Font size', 'easy-email-builder-lite'), p.fontSize, 10, 18) + this.rangeField('padY', __('Vertical padding', 'easy-email-builder-lite'), p.padY, 0, 60)
          + `<div class="divider-line"></div>` + this.bgImageFields(p);
        break;
      case 'woo':
        html += this.wooPanel.styleFields(b);
        break;
      case 'rating':
        html += this.backgroundField(b, p) + this.colorField('color', __('Star color', 'easy-email-builder-lite'), p.color) + this.rangeField('fontSize', __('Star size', 'easy-email-builder-lite'), p.fontSize, 14, 40) + this.alignField(p.align) + this.rangeField('padY', __('Vertical padding', 'easy-email-builder-lite'), p.padY, 0, 60);
        break;
      case 'iconlist':
        html += this.backgroundField(b, p) + this.colorField('color', __('Text color', 'easy-email-builder-lite'), p.color) + this.rangeField('fontSize', __('Font size', 'easy-email-builder-lite'), p.fontSize, 11, 22) + this.fontWeightField(p) + this.rangeField('padY', __('Vertical padding', 'easy-email-builder-lite'), p.padY, 0, 60);
        break;
      case 'gallery':
        html += this.backgroundField(b, p) + this.rangeField('radius', __('Corner radius', 'easy-email-builder-lite'), p.radius, 0, 30) + this.rangeField('gap', __('Gap', 'easy-email-builder-lite'), p.gap == null ? 8 : p.gap, 0, 30) + this.rangeField('padY', __('Vertical padding', 'easy-email-builder-lite'), p.padY, 0, 60);
        break;
      case 'progress':
        html += this.backgroundField(b, p) + this.colorField('color', __('Bar color', 'easy-email-builder-lite'), p.color) + this.colorField('track', __('Track color', 'easy-email-builder-lite'), p.track) + this.rangeField('padY', __('Vertical padding', 'easy-email-builder-lite'), p.padY, 0, 60);
        break;
    }
    html = html.replace(/<div class="field"><label>[^<]*<\/label><div class="range-row"><input type="range" data-field="(?:padY|padX|marginY)"[^>]*><span class="val" data-role="rangeval">[^<]*<\/span><\/div><\/div>/g, '');
    html += this.spacingFields(b);
    return html;
  }

  fontWeightField(p) {
    return `<div class="field"><label>${esc(__('Font weight', 'easy-email-builder-lite'))}</label><select data-field="fontWeight">${[[0, __('Auto', 'easy-email-builder-lite')], [300, __('Light', 'easy-email-builder-lite')], [400, __('Regular', 'easy-email-builder-lite')], [500, __('Medium', 'easy-email-builder-lite')], [600, __('Semibold', 'easy-email-builder-lite')], [700, __('Bold', 'easy-email-builder-lite')], [800, __('Extra bold', 'easy-email-builder-lite')]].map(([v, l]) => `<option value="${v}" ${parseInt(p.fontWeight, 10) === v ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></div>`;
  }

  backgroundField(b, p, label = __('Background color', 'easy-email-builder-lite')) {
    return this.colorField('bg', label, p.bg === 'transparent' ? '#FFFFFF' : p.bg)
      + `<div class="switch-row"><label>${esc(__('Transparent background', 'easy-email-builder-lite'))}</label><button class="switch ${p.bg === 'transparent' ? 'on' : ''}" data-togglebg="${b.type}"></button></div>`;
  }

  typographyFields(p) {
    return `<div class="field"><label>${esc(__('Font family', 'easy-email-builder-lite'))}</label>
      <select data-field="fontFamily">
        <option value="inherit" ${p.fontFamily === 'inherit' ? 'selected' : ''}>${esc(__('Theme default', 'easy-email-builder-lite'))}</option>
        <option value="Arial, Helvetica, sans-serif" ${p.fontFamily === 'Arial, Helvetica, sans-serif' ? 'selected' : ''}>${esc(__('Arial / Helvetica', 'easy-email-builder-lite'))}</option>
        <option value="Georgia, 'Times New Roman', serif" ${p.fontFamily === "Georgia, 'Times New Roman', serif" ? 'selected' : ''}>${esc(__('Georgia / Times', 'easy-email-builder-lite'))}</option>
        <option value="'Trebuchet MS', Tahoma, sans-serif" ${p.fontFamily === "'Trebuchet MS', Tahoma, sans-serif" ? 'selected' : ''}>${esc(__('Trebuchet MS', 'easy-email-builder-lite'))}</option>
        <option value="Verdana, Geneva, sans-serif" ${p.fontFamily === 'Verdana, Geneva, sans-serif' ? 'selected' : ''}>${esc(__('Verdana', 'easy-email-builder-lite'))}</option>
      </select></div>
      ${this.fontWeightField(p)}
      ${this.rangeField('letterSpacing', __('Letter spacing (px)', 'easy-email-builder-lite'), p.letterSpacing, -3, 6, 0.5)}
      <div class="field"><label>${esc(__('Text transform', 'easy-email-builder-lite'))}</label><select data-field="textTransform">
        ${['none', 'uppercase', 'capitalize'].map(v => `<option value="${v}" ${p.textTransform === v ? 'selected' : ''}>${esc(TRANSFORM_LABELS[v])}</option>`).join('')}
      </select></div>`;
  }

  advancedFields() {
    const u = this.utils;
    return `<div class="field"><label>${esc(__('Custom CSS class', 'easy-email-builder-lite'))} <span class="pro-badge">${u.icon('lock', 'width="8" height="8"')}PRO</span></label><input type="text" value="" placeholder="${esc(__('Pro feature', 'easy-email-builder-lite'))}" disabled><p class="note">${esc(__('Custom CSS classes are a Pro feature.', 'easy-email-builder-lite'))}</p></div>
      <div class="divider-line"></div>
      <p class="panel-title">${esc(__('Responsive controls', 'easy-email-builder-lite'))} ${u.icon('lock', 'width="10" height="10" style="vertical-align:-1px;margin-left:2px;"')}</p>
      <p class="note">${esc(__('Hiding a block on desktop or mobile is a Pro feature.', 'easy-email-builder-lite'))}</p>`;
  }

  gradientFields(p) {
    const u = this.utils;
    const g = p.gradient || { enabled: false, from: '#111827', to: '#000000', angle: 180 };
    const colorRow = (key, label) => `<div class="field"><label>${esc(label)}</label><div class="color-swatch-row"><input type="color" data-grad="${key}" value="${u.toHex(g[key])}"><input type="text" data-grad="${key}" data-gradtext value="${u.escapeAttr(g[key])}"></div></div>`;
    return `<div class="switch-row"><label>${esc(__('Gradient background', 'easy-email-builder-lite'))}</label><button class="switch ${g.enabled ? 'on' : ''}" data-grad-toggle></button></div>`
      + (g.enabled ? colorRow('from', __('Gradient start', 'easy-email-builder-lite')) + colorRow('to', __('Gradient end', 'easy-email-builder-lite'))
        + `<div class="field"><label>${esc(__('Angle', 'easy-email-builder-lite'))}</label><div class="range-row"><input type="range" data-grad="angle" min="0" max="360" step="5" value="${g.angle == null ? 180 : g.angle}"><span class="val" data-role="gradval">${g.angle == null ? 180 : g.angle}°</span></div></div>
           <p class="note">${esc(__('Email apps that can\'t draw gradients fall back to the start colour.', 'easy-email-builder-lite'))}</p>` : '');
  }

  fieldHead(label, field) {
    const u = this.utils;
    return `<div class="field-head"><label>${esc(label)}</label>${u.MERGE_TAGS.length ? u.mergeTagSelect(field) : ''}</div>`;
  }

  imageFieldHtml(field, label, value) {
    const u = this.utils;
    const has = !!(value && String(value).trim());
    return `<div class="field"><label>${esc(label)}</label>
      <div style="display:flex;gap:6px;">
        <input type="text" data-field="${field}" value="${u.escapeAttr(value)}" placeholder="https://example.com/image.jpg" style="flex:1;">
        <button type="button" class="btn" data-media-for="${field}" style="flex:none;">${esc(__('Choose Image', 'easy-email-builder-lite'))}</button>
      </div>
      <img class="img-preview" data-preview-for="${field}" src="${u.escapeAttr(value)}" ${u.onerr()} style="max-width:100%;max-height:100px;border-radius:6px;margin-top:8px;border:1px solid var(--border);display:${has ? 'block' : 'none'};">
      <span class="img-preview-empty" data-preview-empty-for="${field}" style="display:${has ? 'none' : 'block'};margin-top:8px;font-size:11.5px;color:var(--ink-muted);">${esc(__('Please select an image', 'easy-email-builder-lite'))}</span>
      <p class="note">${esc(__('Opens the WordPress Media Library — the picked image\'s real hosted URL is used directly, or paste any URL by hand.', 'easy-email-builder-lite'))}</p>
    </div>`;
  }

  toggleImagePreview(wrap, field, value) {
    const has = !!(value && String(value).trim());
    const img = wrap.querySelector(`[data-preview-for="${field}"]`);
    const empty = wrap.querySelector(`[data-preview-empty-for="${field}"]`);
    if (img) { img.style.display = has ? 'block' : 'none'; if (has) img.src = value; }
    if (empty) empty.style.display = has ? 'none' : 'block';
  }

  textField(field, label, value, withTags) {
    const u = this.utils;
    return `<div class="field">${withTags ? this.fieldHead(label, field) : `<label>${esc(label)}</label>`}<input type="text" data-field="${field}" value="${u.escapeAttr(value)}"></div>`;
  }

  textareaField(field, label, value, withTags) {
    const u = this.utils;
    return `<div class="field">${withTags ? this.fieldHead(label, field) : `<label>${esc(label)}</label>`}<textarea data-field="${field}">${u.escapeHtml(value)}</textarea></div>`;
  }

  // blank: colour used when the field is empty (shown in the swatch and as the placeholder).
  colorField(field, label, value, blank) {
    const u = this.utils;
    const extra = blank ? ` data-blank="${u.escapeAttr(blank)}" placeholder="${esc(sprintf(
        /* translators: %s: colour code. */
        __('%s (brand)', 'easy-email-builder-lite'), blank))}"` : '';
    return `<div class="field"><label>${esc(label)}</label><div class="color-swatch-row"><input type="color" data-field="${field}" data-kind="color" value="${u.toHex(value || blank)}"><input type="text" data-field="${field}" data-kind="colortext" value="${u.escapeAttr(value)}"${extra}></div></div>`;
  }

  // Checks an address when the user leaves the field. "example.com" gets https:// added; anything else
  // that cannot be used in an email is explained under the field instead of being dropped silently.
  checkLink(input, { image = false, allowResetLink = false } = {}) {
    const u = this.utils;
    const field = input.closest('.field') || input.parentElement;
    const old = field.querySelector('.link-error');
    if (old) old.remove();
    input.removeAttribute('aria-invalid');
    const typed = input.value.trim();
    if (!typed) return { ok: true, value: '' };
    if (u.safeUrl(typed, { allowMergeTag: true, allowResetLink })) return { ok: true, value: typed };
    if (!image && /^[^\s@:/]+@[^\s@/]+\.[a-z]{2,}$/i.test(typed) && u.safeUrl('mailto:' + typed)) {
      input.value = 'mailto:' + typed;
      return { ok: true, value: input.value, changed: true };
    }
    if (/^(?:www\.)?[a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,}(?:[/?#][^\s]*)?$/i.test(typed) && u.safeUrl('https://' + typed)) {
      input.value = 'https://' + typed;
      return { ok: true, value: input.value, changed: true };
    }
    const note = document.createElement('p');
    note.className = 'note link-error';
    note.setAttribute('role', 'alert');
    note.textContent = image
      ? __('This is not a valid image address, so it was not saved. Use a full address starting with https://.', 'easy-email-builder-lite')
      : __('This is not a valid link, so it was not saved. Use a full address starting with https://, mailto: or tel:, or a merge tag.', 'easy-email-builder-lite');
    input.setAttribute('aria-invalid', 'true');
    field.appendChild(note);
    return { ok: false, value: '' };
  }

  rangeField(field, label, value, min, max, step) {
    step = step || 1;
    return `<div class="field"><label>${esc(label)}</label><div class="range-row"><input type="range" data-field="${field}" min="${min}" max="${max}" step="${step}" value="${value}"><span class="val" data-role="rangeval">${value}</span></div></div>`;
  }

  toggleField(field, label, value) {
    return `<div class="switch-row"><label>${esc(label)}</label><button class="switch ${value ? 'on' : ''}" data-togglefield="${field}"></button></div>`;
  }

  alignField(current) {
    const u = this.utils;
    return `<div class="field"><label>${esc(__('Alignment', 'easy-email-builder-lite'))}</label><div class="align-group" data-role="align">
      ${['left', 'center', 'right'].map(a => `<button data-val="${a}" class="${current === a ? 'active' : ''}">${u.icon(a)}</button>`).join('')}
    </div></div>`;
  }

  bgImageFields(p) {
    return this.imageFieldHtml('bgImage', __('Background image', 'easy-email-builder-lite'), p.bgImage) + this.focalField(p);
  }

  focalField(p) {
    const u = this.utils;
    const pos = u.bgPos(p);
    const img = u.safeUrl(p.bgImage, { allowMergeTag: true });
    const inner = img
      ? `<img class="eb-focal__img" data-focal-img src="${u.escapeAttr(img)}" alt="" draggable="false">`
      : `<span class="eb-focal__empty">${esc(__('Choose a background image above', 'easy-email-builder-lite'))}</span>`;
    return `<div class="field eb-focal" style="${img ? '' : 'display:none;'}">
      <label>${esc(__('Background position', 'easy-email-builder-lite'))}</label>
      <div class="eb-focal__stage">
        <div class="eb-focal__frame" data-focal-picker>
          ${inner}
          <span class="eb-focal__dot" data-focal-dot style="left:${pos.x}%;top:${pos.y}%;"></span>
        </div>
      </div>
      <div class="eb-focal__readout">
        <label class="eb-focal__num">${esc(__('Left', 'easy-email-builder-lite'))}<input type="number" data-focal-axis="x" min="0" max="100" value="${pos.x}">%</label>
        <label class="eb-focal__num">${esc(__('Top', 'easy-email-builder-lite'))}<input type="number" data-focal-axis="y" min="0" max="100" value="${pos.y}">%</label>
      </div>
      <p class="note">${esc(__('Drag the dot to choose which part of the image stays in view.', 'easy-email-builder-lite'))}</p>
    </div>`;
  }

  updateFocalBg(wrap, url) {
    const frame = wrap.querySelector('[data-focal-picker]');
    if (!frame) return;
    const u = this.utils;
    const safe = u.safeUrl(url, { allowMergeTag: true });
    const field = frame.closest('.eb-focal');
    if (field) field.style.display = safe ? '' : 'none';
    const existing = frame.querySelector('[data-focal-img]');
    if (!safe) {
      if (existing) existing.remove();
      if (!frame.querySelector('.eb-focal__empty')) frame.insertAdjacentHTML('afterbegin', `<span class="eb-focal__empty">${esc(__('Choose a background image above', 'easy-email-builder-lite'))}</span>`);
      return;
    }
    const empty = frame.querySelector('.eb-focal__empty');
    if (empty) empty.remove();
    if (existing) {
      existing.src = safe;
    } else {
      frame.insertAdjacentHTML('afterbegin', `<img class="eb-focal__img" data-focal-img src="${u.escapeAttr(safe)}" alt="" draggable="false">`);
    }
  }

  iconListFieldHtml(items) {
    const u = this.utils;
    const openId = this._openIconId;
    const rows = (items || []).map((it, i) => {
      if (!it.id) it.id = u.uid('ic');
      const cur = (it.icon || '').trim();
      const isOpen = openId ? (it.id === openId) : (i === 0);
      const title = (it.text && it.text.trim()) || sprintf(
        /* translators: %d: item number. */
        __('Item %d', 'easy-email-builder-lite'), i + 1);
      const iconName = cur.startsWith('lucide:') ? cur.slice(7) : '';
      return `
      <div class="icon-item-row icon-item-row--accordion ${isOpen ? 'is-open' : ''}" data-icon-idx="${i}" data-icon-id="${u.escapeAttr(it.id)}">
        <div class="social-item-head" data-icon-toggle>
          <span class="social-item-drag" data-icon-drag draggable="true" title="${esc(__('Drag to reorder', 'easy-email-builder-lite'))}">⋮⋮</span>
          <span class="icon-item-preview" data-icon-preview>${u.iconListItemHtml(cur, 18)}</span>
          <span class="social-item-copy">
            <span class="social-item-title" data-icon-title>${u.escapeHtml(title)}</span>
            <span class="social-item-url" data-icon-summary>${u.escapeHtml(it.link || __('No link', 'easy-email-builder-lite'))}</span>
          </span>
          <button type="button" class="social-item-remove" data-icon-remove aria-label="${esc(sprintf(
        /* translators: %s: item name. */
        __('Remove %s', 'easy-email-builder-lite'), title))}" title="${esc(__('Remove item', 'easy-email-builder-lite'))}">×</button>
          <span class="social-item-caret">${isOpen ? '▾' : '▸'}</span>
        </div>
        <div class="social-item-body" style="${isOpen ? '' : 'display:none;'}">
          <div class="field" style="margin:0 0 8px;"><label>${esc(__('Icon', 'easy-email-builder-lite'))}</label>
            <div style="display:flex;gap:8px;align-items:center;">
              <span data-icon-preview style="width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border:1px solid var(--border,#E2E5EA);border-radius:8px;background:#F7F8F9;flex:0 0 34px;">${u.iconListItemHtml(cur, 18)}</span>
              <button type="button" class="btn" data-icon-pick style="flex:1;">${iconName ? 'Lucide: ' + u.escapeHtml(iconName) : esc(__('Choose icon', 'easy-email-builder-lite'))}</button>
              ${cur ? `<button type="button" class="btn" data-icon-clear title="${esc(__('Remove icon', 'easy-email-builder-lite'))}">×</button>` : ''}
            </div>
          </div>
          <input type="text" data-icon-icon value="${u.escapeAttr(cur.startsWith('lucide:') ? '' : cur)}" placeholder="${esc(__('Or type custom emoji/symbol', 'easy-email-builder-lite'))}" style="width:100%;margin-bottom:8px;">
          <div class="field" style="margin:0 0 8px;"><label>${esc(__('Label', 'easy-email-builder-lite'))}</label>
            <input type="text" data-icon-text value="${u.escapeAttr(it.text || '')}" placeholder="${esc(__('e.g. Free shipping', 'easy-email-builder-lite'))}">
          </div>
          <div class="field" style="margin:0;"><label>${esc(__('Link URL (optional)', 'easy-email-builder-lite'))}</label>
            <input type="text" data-icon-link value="${u.escapeAttr(it.link || '')}" placeholder="https://...">
          </div>
        </div>
      </div>`;
    }).join('');
    return `<div class="field"><label>${esc(__('Items', 'easy-email-builder-lite'))}</label>
      <div class="icon-items-list" data-role="icon-items">${rows || `<p class="note">${esc(__('No items yet — add one below.', 'easy-email-builder-lite'))}</p>`}</div>
      <button type="button" class="btn" data-icon-add style="margin-top:8px;">${esc(__('+ Add item', 'easy-email-builder-lite'))}</button>
      <p class="note">${esc(__('Drag to reorder. Click a row to edit icon, label, and link.', 'easy-email-builder-lite'))}</p>
    </div>`;
  }

  async openLucideIconPicker(onSelect) {
    const u = this.utils;
    const names = await u.loadLucideIconNames();
    if (!names || !names.length) { this.showError(__('Could not load icons.', 'easy-email-builder-lite')); return; }
    let filtered = names;
    let shown = 0;
    const page = 20;
    const modal = document.createElement('div');
    modal.className = 'eb-icon-modal';
    modal.innerHTML = `
      <div class="eb-icon-modal__backdrop" data-close></div>
      <div class="eb-icon-modal__dialog" role="dialog" aria-modal="true">
        <div class="eb-icon-modal__head">
          <div><strong>${esc(__('Choose icon', 'easy-email-builder-lite'))}</strong><div class="eb-icon-modal__sub">${esc(__('Lucide icons', 'easy-email-builder-lite'))}</div></div>
          <button type="button" class="btn" data-close>×</button>
        </div>
        <div class="eb-icon-modal__search"><input type="text" data-icon-search placeholder="${esc(__('Search icons...', 'easy-email-builder-lite'))}" style="width:100%;"></div>
        <div class="eb-icon-modal__grid" data-icon-grid></div>
        <div class="eb-icon-modal__loading" data-icon-loading style="display:none;">${esc(__('Loading…', 'easy-email-builder-lite'))}</div>
      </div>`;
    document.body.appendChild(modal);
    const grid = modal.querySelector('[data-icon-grid]');
    const search = modal.querySelector('[data-icon-search]');
    const loading = modal.querySelector('[data-icon-loading]');
    const close = () => { modal.remove(); document.body.style.overflow=''; };
    modal.querySelectorAll('[data-close]').forEach(el => el.addEventListener('click', close));
    document.body.style.overflow='hidden';

    let loadingMore = false;
    const renderMore = async () => {
      if (loadingMore) return;
      const slice = filtered.slice(shown, shown + page);
      if (!slice.length) { loading.style.display = 'none'; return; }
      loadingMore = true;
      loading.style.display = 'block';
      loading.textContent = __('Loading…', 'easy-email-builder-lite');
      const map = await u.loadLucideIconSvgMap(slice);
      const frag = document.createDocumentFragment();
      slice.forEach(name => {
        const btn = document.createElement('button');
        btn.type='button'; btn.className='eb-icon-pick'; btn.dataset.iconName=name; btn.title=name; btn.setAttribute('aria-label', name);
        btn.innerHTML = `<span class="eb-icon-pick__svg">${u.lucideSvgFromData(map[name]||'',22)}</span>`;
        btn.addEventListener('click', () => { onSelect(`lucide:${name}`); close(); });
        frag.appendChild(btn);
      });
      grid.appendChild(frag);
      shown += slice.length;
      loadingMore = false;
      loading.style.display = shown < filtered.length ? 'block' : 'none';
      loading.textContent = shown < filtered.length ? __('Scroll for more…', 'easy-email-builder-lite') : '';
      if (shown < filtered.length && grid.scrollHeight <= grid.clientHeight + 40) renderMore();
    };

    const reset = async () => { grid.innerHTML=''; shown=0; await renderMore(); };
    let t = null;
    search.addEventListener('input', () => {
      clearTimeout(t);
      t = setTimeout(async () => {
        const q = search.value.trim().toLowerCase();
        filtered = q ? names.filter(n => n.toLowerCase().includes(q)) : names;
        await reset();
      }, 180);
    });
    grid.addEventListener('scroll', () => {
      if (grid.scrollTop + grid.clientHeight >= grid.scrollHeight - 80) renderMore();
    });
    await reset();
    search.focus();
  }

  bindFieldEvents(b) {
    const wrap = this.settingsEl;
    const u = this.utils;

    wrap.querySelectorAll('input[type=text][data-field], textarea[data-field]').forEach(el => {
      if (el.dataset.kind === 'colortext') return;
      el.addEventListener('input', () => {
        b.props[el.dataset.field] = el.value;
        this.toggleImagePreview(wrap, el.dataset.field, el.value);
        if (el.dataset.field === 'bgImage') this.updateFocalBg(wrap, el.value);
        this.renderCanvas();
      });
      el.addEventListener('change', () => {
        if (el.tagName === 'INPUT' && LINK_FIELDS.has(el.dataset.field)) {
          const result = this.checkLink(el, { image: IMAGE_FIELDS.has(el.dataset.field), allowResetLink: true });
          if (result.changed) {
            b.props[el.dataset.field] = result.value;
            this.toggleImagePreview(wrap, el.dataset.field, result.value);
            this.renderCanvas();
          }
        }
        this.history.push();
      });
    });

    wrap.querySelectorAll('[data-media-for]').forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const field = btn.dataset.mediaFor;
        if (!window.wp || !window.wp.media) { this.showError(__('WordPress Media Library is not available on this page.', 'easy-email-builder-lite')); return; }
        const frame = window.wp.media({
          title: __('Select or upload an image', 'easy-email-builder-lite'),
          button: { text: __('Use this image', 'easy-email-builder-lite') },
          library: { type: 'image' },
          multiple: false
        });
        frame.on('select', () => {
          const attachment = frame.state().get('selection').first().toJSON();
          const url = attachment.url;
          b.props[field] = url;
          // Bring the picture's own description along, unless one was written for this email.
          if (field === 'src' && b.type === 'image' && attachment.alt && ['', __('Image', 'easy-email-builder-lite')].includes(String(b.props.alt || '').trim())) {
            b.props.alt = attachment.alt;
            const altInput = wrap.querySelector('input[data-field="alt"]');
            if (altInput) altInput.value = attachment.alt;
          }
          const textInput = wrap.querySelector(`input[type=text][data-field="${field}"]`);
          if (textInput) textInput.value = url;
          this.toggleImagePreview(wrap, field, url);
          if (field === 'bgImage') this.updateFocalBg(wrap, url);
          this.renderCanvas();
          this.history.push();
          this.toast(__('Image selected', 'easy-email-builder-lite'));
        });
        frame.open();
      });
    });

    wrap.querySelectorAll('select[data-field]').forEach(el => {
      el.addEventListener('change', () => {
        this.setProp(b, el.dataset.field, el.value);
        this.renderCanvas();
        this.history.push();
        this.renderSettings();
      });
    });

    const focalPicker = wrap.querySelector('[data-focal-picker]');
    if (focalPicker) {
      const dot = focalPicker.querySelector('[data-focal-dot]');
      const xInput = wrap.querySelector('[data-focal-axis="x"]');
      const yInput = wrap.querySelector('[data-focal-axis="y"]');
      const apply = (x, y, commit) => {
        b.props.bgPositionX = x;
        b.props.bgPositionY = y;
        if (dot) { dot.style.left = x + '%'; dot.style.top = y + '%'; }
        if (xInput) xInput.value = x;
        if (yInput) yInput.value = y;
        this.renderCanvas();
        if (commit) this.history.push();
      };
      const clamp = v => Math.max(0, Math.min(100, Math.round(v)));
      let dragging = false;
      const fromEvent = (ev) => {
        const rect = focalPicker.getBoundingClientRect();
        if (!rect.width || !rect.height) return;
        apply(
          clamp(((ev.clientX - rect.left) / rect.width) * 100),
          clamp(((ev.clientY - rect.top) / rect.height) * 100)
        );
      };
      focalPicker.addEventListener('pointerdown', (ev) => {
        ev.preventDefault();
        dragging = true;
        if (focalPicker.setPointerCapture) focalPicker.setPointerCapture(ev.pointerId);
        fromEvent(ev);
      });
      focalPicker.addEventListener('pointermove', (ev) => { if (dragging) { ev.preventDefault(); fromEvent(ev); } });
      const stop = (ev) => {
        if (!dragging) return;
        dragging = false;
        if (focalPicker.releasePointerCapture && ev.pointerId != null) focalPicker.releasePointerCapture(ev.pointerId);
        this.history.push();
      };
      focalPicker.addEventListener('pointerup', stop);
      focalPicker.addEventListener('pointercancel', stop);
      if (xInput) xInput.addEventListener('input', () => apply(clamp(parseInt(xInput.value, 10) || 0), clamp(parseInt(yInput && yInput.value, 10) || 0)));
      if (yInput) yInput.addEventListener('input', () => apply(clamp(parseInt(xInput && xInput.value, 10) || 0), clamp(parseInt(yInput.value, 10) || 0)));
      if (xInput) xInput.addEventListener('change', () => apply(clamp(parseInt(xInput.value, 10) || 0), clamp(parseInt(yInput && yInput.value, 10) || 0), true));
      if (yInput) yInput.addEventListener('change', () => apply(clamp(parseInt(xInput && xInput.value, 10) || 0), clamp(parseInt(yInput.value, 10) || 0), true));
    }

    wrap.querySelectorAll('input[type=color][data-field]').forEach(el => {
      el.addEventListener('input', () => {
        this.setProp(b, el.dataset.field, el.value);
        const twin = wrap.querySelector(`input[data-kind=colortext][data-field=${el.dataset.field}]`);
        if (twin) twin.value = el.value;
        this.renderCanvas();
      });
      el.addEventListener('change', () => this.history.push());
    });
    wrap.querySelectorAll('input[data-kind=colortext]').forEach(el => {
      el.addEventListener('input', () => {
        const typed = el.value.trim();
        const twin = wrap.querySelector(`input[data-kind=color][data-field=${el.dataset.field}]`);
        if (twin && (typed ? /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i.test(typed) : el.dataset.blank)) twin.value = u.toHex(typed || el.dataset.blank);
        this.setProp(b, el.dataset.field, typed);
        this.renderCanvas();
      });
      el.addEventListener('change', () => this.history.push());
    });

    wrap.querySelectorAll('input[type=range][data-field]').forEach(el => {
      el.addEventListener('input', () => {
        const v = parseFloat(el.value);
        this.setProp(b, el.dataset.field, v);
        el.parentElement.querySelector('[data-role=rangeval]').textContent = v;
        this.renderCanvas();
      });
      el.addEventListener('change', () => this.history.push());
    });

    const gradToggle = wrap.querySelector('[data-grad-toggle]');
    if (gradToggle) gradToggle.addEventListener('click', () => {
      b.props.gradient = Object.assign({ enabled: false, from: '#111827', to: '#000000', angle: 180 }, b.props.gradient || {});
      b.props.gradient.enabled = !b.props.gradient.enabled;
      this.renderCanvas();
      this.history.push();
      this.renderSettings();
    });
    wrap.querySelectorAll('[data-grad]').forEach(el => {
      const key = el.dataset.grad;
      el.addEventListener('input', () => {
        if (!b.props.gradient) return;
        b.props.gradient[key] = key === 'angle' ? parseInt(el.value, 10) : el.value;
        if (key === 'angle') { const val = el.parentElement.querySelector('[data-role=gradval]'); if (val) val.textContent = el.value + '°'; }
        else wrap.querySelectorAll(`[data-grad="${key}"]`).forEach(twin => { if (twin !== el && (twin.type !== 'color' || /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i.test(el.value.trim()))) twin.value = twin.type === 'color' ? u.toHex(el.value) : el.value; });
        this.renderCanvas();
      });
      el.addEventListener('change', () => this.history.push());
    });

    if (b.type === 'woo') this.wooPanel.bind(b, wrap);

    const alignGroup = wrap.querySelector('[data-role=align]');
    if (alignGroup) alignGroup.querySelectorAll('button').forEach(btn => {
      btn.addEventListener('click', () => {
        this.setProp(b, 'align', btn.dataset.val);
        alignGroup.querySelectorAll('button').forEach(x => x.classList.remove('active'));
        btn.classList.add('active');
        this.renderCanvas();
        this.history.push();
      });
    });

    const colcount = wrap.querySelector('[data-role=colcount]');
    if (colcount) colcount.querySelectorAll('button').forEach(btn => {
      btn.addEventListener('click', () => {
        const n = parseInt(btn.dataset.val);
        const cur = b.props.columns;
        if (n > cur.length) { while (cur.length < n) cur.push({ width: Math.floor(100 / n), blocks: [] }); }
        else if (n < cur.length) { b.props.columns = cur.slice(0, n); }
        b.props.columns.forEach(c => c.width = Math.floor(100 / n));
        this.history.push();
        this.renderCanvas();
        this.renderSettings();
      });
    });

    const widthMode = wrap.querySelector('[data-role=widthmode]');
    if (widthMode) widthMode.querySelectorAll('button').forEach(btn => {
      btn.addEventListener('click', () => {
        this.setProp(b, 'widthMode', btn.dataset.val);
        widthMode.querySelectorAll('button').forEach(x => x.classList.remove('active'));
        btn.classList.add('active');
        this.renderCanvas();
        this.history.push();
      });
    });

    wrap.querySelectorAll('[data-colwidth]').forEach(el => {
      el.addEventListener('input', () => {
        b.props.columns[parseInt(el.dataset.colwidth)].width = parseInt(el.value);
        el.nextElementSibling.textContent = el.value + '%';
        this.renderCanvas();
      });
      el.addEventListener('change', () => this.history.push());
    });

    const bgToggle = wrap.querySelector('[data-togglebg]');
    if (bgToggle) bgToggle.addEventListener('click', () => {
      if (this.effProps(b).bg === 'transparent') {
        this.setProp(b, 'bg', '#FFFFFF');
        bgToggle.classList.remove('on');
      } else {
        this.setProp(b, 'bg', 'transparent');
        bgToggle.classList.add('on');
      }
      this.renderCanvas();
      this.history.push();
      this.renderSettings();
    });

    wrap.querySelectorAll('[data-togglefield]').forEach(btn => {
      btn.addEventListener('click', () => {
        const f = btn.dataset.togglefield;
        const next = !this.effProps(b)[f];
        this.setProp(b, f, next);
        btn.classList.toggle('on', !!next);
        this.renderCanvas();
        this.history.push();
      });
    });

    const iconList = wrap.querySelector('[data-role="icon-items"]');
    if (iconList) {
      const addBtn = wrap.querySelector('[data-icon-add]');
      if (addBtn) addBtn.addEventListener('click', () => {
        b.props.items = b.props.items || [];
        const item = { id: u.uid('ic'), icon: '✅', text: '' };
        b.props.items.push(item);
        this._openIconId = item.id;
        this.renderCanvas();
        this.history.push();
        this.renderSettings();
      });
      let dragIdx = null;
      iconList.querySelectorAll('.icon-item-row').forEach(row => {
        const idx = parseInt(row.dataset.iconIdx);
        const item = b.props.items[idx];
        const head = row.querySelector('[data-icon-toggle]');
        const dragHandle = row.querySelector('[data-icon-drag]');
        const iconInput = row.querySelector('[data-icon-icon]');
        const iconPicker = row.querySelector('[data-icon-picker]');
        const pickerMark = row.querySelector('[data-icon-picker-mark]');
        const pickerTitle = row.querySelector('[data-icon-picker-title]');
        const textInput = row.querySelector('[data-icon-text]');
        const linkInput = row.querySelector('[data-icon-link]');
        const rem = row.querySelector('[data-icon-remove]');
        const iconPreview = row.querySelector('[data-icon-preview]');
        row.addEventListener('dragstart', (e) => {
          if (dragHandle && e.target !== dragHandle && !dragHandle.contains(e.target)) { e.preventDefault(); return; }
          dragIdx = idx;
          row.classList.add('dragging');
          e.dataTransfer.effectAllowed = 'move';
          try { e.dataTransfer.setData('text/plain', String(idx)); } catch (err) {}
        });
        row.addEventListener('dragend', () => { dragIdx = null; row.classList.remove('dragging'); iconList.querySelectorAll('.icon-item-row').forEach(r => r.classList.remove('drag-over')); });
        row.addEventListener('dragover', (e) => { e.preventDefault(); if (dragIdx !== null && dragIdx !== idx) row.classList.add('drag-over'); });
        row.addEventListener('dragleave', () => row.classList.remove('drag-over'));
        row.addEventListener('drop', (e) => {
          e.preventDefault();
          row.classList.remove('drag-over');
          const from = dragIdx;
          if (from === null || from === idx || !b.props.items[from]) return;
          const [moved] = b.props.items.splice(from, 1);
          b.props.items.splice(idx, 0, moved);
          this._openIconId = moved.id || this._openIconId;
          this.renderCanvas();
          this.history.push();
          this.renderSettings();
        });
        if (head) head.addEventListener('click', (e) => {
          if (e.target.closest('[data-icon-drag]') || e.target.closest('[data-icon-remove]')) return;
          const currentOpenId = this._openIconId === undefined ? (b.props.items[0] && b.props.items[0].id) : this._openIconId;
          this._openIconId = currentOpenId === item.id ? null : item.id;
          this.renderSettings();
        });

        const applyIcon = (icon, rerender = false) => {
          if (!Array.isArray(b.props.items) || !b.props.items[idx]) return;
          b.props.items[idx].icon = icon || '';
          if (iconInput) iconInput.value = (icon || '').startsWith('lucide:') ? '' : (icon || '');
          row.querySelectorAll('[data-icon-preview]').forEach(el => el.innerHTML = u.iconListItemHtml(icon || '', 18));
          const pickBtn = row.querySelector('[data-icon-pick]');
          if (pickBtn) pickBtn.textContent = (icon || '').startsWith('lucide:') ? `Lucide: ${(icon||'').slice(7)}` : __('Choose icon', 'easy-email-builder-lite');
          this.renderCanvas(); this.history.push();
          if (rerender) this.renderSettings();
        };
        const pickBtn = row.querySelector('[data-icon-pick]');
        if (pickBtn) pickBtn.addEventListener('click', (e) => { e.preventDefault(); this.openLucideIconPicker((val) => applyIcon(val, true)); });
        const clearBtn = row.querySelector('[data-icon-clear]');
        if (clearBtn) clearBtn.addEventListener('click', (e) => { e.preventDefault(); applyIcon('', true); });
        if (iconInput) {
          iconInput.addEventListener('input', () => { if(!b.props.items[idx]) return; b.props.items[idx].icon = iconInput.value; row.querySelectorAll('[data-icon-preview]').forEach(el => el.innerHTML = u.iconListItemHtml(iconInput.value,18)); this.renderCanvas(); });
          iconInput.addEventListener('change', () => this.history.push());
        }
        if (textInput) { textInput.addEventListener('input', () => { b.props.items[idx].text = textInput.value; this.renderCanvas(); const t=row.querySelector('[data-icon-title]'); if(t) t.textContent=textInput.value.trim()||`Item ${idx+1}`; }); textInput.addEventListener('change', ()=>this.history.push()); }
        if (linkInput) { linkInput.addEventListener('input', () => { b.props.items[idx].link = linkInput.value; this.renderCanvas(); const s=row.querySelector('[data-icon-summary]'); if(s) s.textContent=linkInput.value||__('No link', 'easy-email-builder-lite'); }); linkInput.addEventListener('change', () => { const result = this.checkLink(linkInput, { allowResetLink: true }); if (result.changed) { b.props.items[idx].link = result.value; this.renderCanvas(); } this.history.push(); }); }
        if (rem) rem.addEventListener('click', (e) => { e.stopPropagation(); b.props.items.splice(idx,1); if(this._openIconId===item.id) this._openIconId=(b.props.items[0]&&b.props.items[0].id)||null; this.renderCanvas(); this.history.push(); this.renderSettings(); });
      });
    }

    const setGalleryAlt = (idx, text) => {
      const alts = Array.isArray(b.props.alts) ? b.props.alts : [];
      b.props.alts = b.props.images.map((src, i) => (i === idx ? text : (alts[i] || '')));
    };
    wrap.querySelectorAll('[data-gallery-alt]').forEach(el => {
      el.addEventListener('input', () => { setGalleryAlt(parseInt(el.dataset.galleryAlt, 10), el.value); });
      el.addEventListener('change', () => this.history.push());
    });
    const galleryAdd = wrap.querySelector('[data-gallery-add]');
    if (galleryAdd) galleryAdd.addEventListener('click', () => {
      if (!Array.isArray(b.props.images)) b.props.images = [];
      b.props.images.push(this.utils.PLACEHOLDER_IMG);
      this.renderCanvas(); this.history.push(); this.renderSettings();
    });
    wrap.querySelectorAll('[data-gallery-remove]').forEach(btn => btn.addEventListener('click', () => {
      if (!Array.isArray(b.props.images)) b.props.images = [];
      b.props.images.splice(parseInt(btn.dataset.galleryRemove,10), 1);
      if (Array.isArray(b.props.alts)) b.props.alts.splice(parseInt(btn.dataset.galleryRemove,10), 1);
      if (!b.props.images.length) b.props.images.push(this.utils.PLACEHOLDER_IMG);
      this.renderCanvas(); this.history.push(); this.renderSettings();
    }));
    wrap.querySelectorAll('[data-gallery-pick]').forEach(btn => btn.addEventListener('click', (e) => {
      e.preventDefault();
      const idx = parseInt(btn.dataset.galleryPick,10);
      if (!window.wp || !window.wp.media) { this.showError(__('WordPress Media Library is not available on this page.', 'easy-email-builder-lite')); return; }
      const frame = window.wp.media({ title: __('Select or upload an image', 'easy-email-builder-lite'), button: { text: __('Use this image', 'easy-email-builder-lite') }, library: { type: 'image' }, multiple: false });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first().toJSON();
        if (!Array.isArray(b.props.images)) b.props.images = [];
        b.props.images[idx] = attachment.url;
        setGalleryAlt(idx, attachment.alt || '');
        this.renderCanvas(); this.history.push(); this.renderSettings();
      });
      frame.open();
    }));

    wrap.querySelectorAll('input[type=text][data-field], textarea[data-field]').forEach(el => {
      const remember = () => {
        this.caret = { blockId: b.id, field: el.dataset.field, inCanvas: false, start: el.selectionStart, end: el.selectionEnd };
      };
      ['keyup', 'click', 'select', 'input', 'blur'].forEach(type => el.addEventListener(type, remember));
    });

    wrap.querySelectorAll('[data-mtag-for]').forEach(sel => {
      sel.addEventListener('change', () => {
        const field = sel.dataset.mtagFor;
        const tag = sel.value;
        if (!tag) return;
        const target = wrap.querySelector(`[data-field="${field}"]`);
        if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA')) {
          const value = target.value;
          const caret = this.caret && this.caret.blockId === b.id && this.caret.field === field ? this.caret : null;
          let next;
          let position = null;
          if (caret && caret.inCanvas) {
            next = this.insertAtTextOffset(value, caret.start, caret.end, tag);
            this.caret = { ...caret, start: caret.start + tag.length, end: caret.start + tag.length };
          } else {
            // No caret placed yet: append rather than prepend.
            const start = caret ? caret.start : value.length;
            const end = caret ? caret.end : value.length;
            next = value.slice(0, start) + tag + value.slice(end);
            position = start + tag.length;
            this.caret = { blockId: b.id, field, inCanvas: false, start: position, end: position };
          }
          target.value = next;
          b.props[field] = next;
          if (position !== null) {
            target.focus();
            target.setSelectionRange(position, position);
          }
          this.renderCanvas();
          this.history.push();
        }
        sel.value = '';
      });
    });

    wrap.querySelectorAll('[data-spacing]').forEach(el => {
      el.addEventListener('input', () => {
        const kind = el.dataset.spacing;
        const side = el.dataset.side;
        const loc = this.state.locate(b.id);
        const nested = !!(loc && loc.list !== this.state.blocks);
        const cur = u.getSpacing(b.type, this.effProps(b), nested);
        let target = b.props;
        if (this.isMobile()) { b.props.mobile = b.props.mobile || {}; target = b.props.mobile; }
        if (!target[kind]) target[kind] = Object.assign({}, cur[kind]);
        const v = parseFloat(el.value);
        target[kind][side] = Number.isFinite(v) ? Math.max(0, Math.min(200, v)) : 0;
        this.renderCanvas();
      });
      el.addEventListener('change', () => this.history.push());
    });

    const resetMobile = wrap.querySelector('[data-reset-mobile]');
    if (resetMobile) resetMobile.addEventListener('click', () => {
      delete b.props.mobile;
      this.history.push();
      this.renderCanvas();
      this.renderSettings();
    });
  }

  bindToolbar() {
    const viewToggle = document.getElementById('viewToggle');
    if (viewToggle) viewToggle.addEventListener('click', e => {
      const btn = e.target.closest('button');
      if (!btn) return;
      viewToggle.querySelectorAll('button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      document.getElementById('canvasShell').classList.toggle('mobile', btn.dataset.view === 'mobile');
      this.applyDesignToUI();
      this.renderCanvas();
      this.renderSettings();
      if (this.state.mode === 'html') setTimeout(() => this.htmlMode.afterLoad(this.htmlMode.frame()), 60);
    });

    const undoBtn = document.getElementById('undoBtn');
    const redoBtn = document.getElementById('redoBtn');
    if (undoBtn) undoBtn.addEventListener('click', () => this.undo());
    if (redoBtn) redoBtn.addEventListener('click', () => this.redo());
    this.updateHistoryButtons();

    const saveBtn = document.getElementById('saveBtn');
    if (saveBtn) saveBtn.addEventListener('click', () => this.saveTemplate());

  }

  undo() {
    if (this.history.undo()) this.refreshAll();
  }
  redo() {
    if (this.history.redo()) this.refreshAll();
  }
  updateHistoryButtons() {
    const undoBtn = document.getElementById('undoBtn');
    const redoBtn = document.getElementById('redoBtn');
    if (undoBtn) undoBtn.disabled = !this.history.canUndo();
    if (redoBtn) redoBtn.disabled = !this.history.canRedo();
  }

  bindKeyboard() {
    document.addEventListener('keydown', e => {
      const activeTag = document.activeElement.tagName;
      const editing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(activeTag) || document.activeElement.getAttribute('contenteditable') === 'true';
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'z' && !e.shiftKey) { e.preventDefault(); this.undo(); }
      if ((e.metaKey || e.ctrlKey) && (e.key.toLowerCase() === 'y' || (e.key.toLowerCase() === 'z' && e.shiftKey))) { e.preventDefault(); this.redo(); }
      if ((e.key === 'Delete' || e.key === 'Backspace') && this.state.selectedId && !editing) { this.deleteBlock(this.state.selectedId); }
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') {
        e.preventDefault();
        const saveBtn = document.getElementById('saveBtn');
        if (saveBtn) saveBtn.click();
      }
    });
  }

  bindModals() {
    document.querySelectorAll('.modal-overlay').forEach(ov => {
      ov.addEventListener('click', e => { if (e.target === ov) ov.classList.remove('open'); });
      ov.querySelectorAll('[data-close]').forEach(btn => btn.addEventListener('click', () => ov.classList.remove('open')));
    });

    this.bindDesignModal();
    this.bindExportAndPreviewModals();
    this.bindHistoryModal();
    this.bindBlockListModal();
  }

  applyDesignToUI() {
    const design = this.state.design;
    const widthEl = document.getElementById('designWidth');
    const fontEl = document.getElementById('designFont');
    const bgEl = document.getElementById('designBg');
    const bgTextEl = document.getElementById('designBgText');
    const shell = document.getElementById('canvasShell');
    const wrap = document.querySelector('.canvas-wrap');
    if (widthEl) widthEl.value = design.width;
    if (fontEl) fontEl.value = design.font;
    if (bgEl) bgEl.value = /^#/.test(design.bg) ? design.bg : '#F0F2F5';
    if (bgTextEl) bgTextEl.value = design.bg;
    if (shell) {
      shell.style.setProperty('--dw', design.width + 'px');
      const htmlMode = this.state.mode === 'html';
      shell.style.width = shell.classList.contains('mobile') ? '375px' : (htmlMode ? '680px' : design.width + 'px');
    }
    if (wrap) wrap.style.backgroundColor = design.bg;
  }

  bindDesignModal() {
    const design = this.state.design;
    const overlay = document.getElementById('designOverlay');
    const designBtn = document.getElementById('designBtn');
    if (designBtn) designBtn.addEventListener('click', () => { this.applyDesignToUI(); overlay.classList.add('open'); });

    const widthEl = document.getElementById('designWidth');
    const fontEl = document.getElementById('designFont');
    const bgEl = document.getElementById('designBg');
    const bgTextEl = document.getElementById('designBgText');

    if (widthEl) widthEl.addEventListener('change', e => { design.width = parseInt(e.target.value); this.applyDesignToUI(); this.history.push(); });
    if (fontEl) fontEl.addEventListener('change', e => { design.font = e.target.value; this.history.push(); });
    if (bgEl) {
      bgEl.addEventListener('input', e => { design.bg = e.target.value; if (bgTextEl) bgTextEl.value = e.target.value; this.applyDesignToUI(); });
      bgEl.addEventListener('change', () => this.history.push());
    }
    if (bgTextEl) {
      bgTextEl.addEventListener('input', e => { design.bg = e.target.value; this.applyDesignToUI(); });
      bgTextEl.addEventListener('change', () => this.history.push());
    }
  }

  bindExportAndPreviewModals() {
    const exportOverlay = document.getElementById('exportOverlay');
    const exportBtn = document.getElementById('exportBtn');
    const exportArea = document.getElementById('exportArea');
    const tplNameEl = document.getElementById('tplName');

    const buildHtml = async () => {
      await this.utils.loadLucideIconData();
      return this.renderer.buildExportHtml(tplNameEl ? tplNameEl.value : __('Email', 'easy-email-builder-lite'));
    };

    if (exportBtn) exportBtn.addEventListener('click', async () => {
      if (exportArea) exportArea.value = await buildHtml();
      exportOverlay.classList.add('open');
    });
    const copyBtn = document.getElementById('copyHtmlBtn');
    if (copyBtn) copyBtn.addEventListener('click', () => {
      exportArea.select();
      navigator.clipboard.writeText(exportArea.value).then(() => this.toast(__('HTML copied', 'easy-email-builder-lite')));
    });
    const downloadBtn = document.getElementById('downloadHtmlBtn');
    if (downloadBtn) downloadBtn.addEventListener('click', async () => {
      const html = await buildHtml();
      const blob = new Blob([html], { type: 'text/html' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      const fname = ((tplNameEl && tplNameEl.value) || 'email-template').trim().replace(/[^a-z0-9\-_]+/gi, '-').toLowerCase();
      a.href = url; a.download = fname + '.html';
      document.body.appendChild(a); a.click(); document.body.removeChild(a);
      URL.revokeObjectURL(url);
      this.toast(__('Download started', 'easy-email-builder-lite'));
    });

    this.bindPreview();
  }

  jsonSafe(value, seen, depth) {
    if (typeof value === 'function' || typeof value === 'symbol') return undefined;
    if (value === null || typeof value !== 'object') return value;
    seen = seen || new WeakSet();
    depth = depth || 0;
    if (depth > 24 || seen.has(value)) return null;
    seen.add(value);
    let out;
    if (Array.isArray(value)) {
      out = value.map(item => this.jsonSafe(item, seen, depth + 1));
    } else {
      out = {};
      Object.keys(value).forEach(key => { out[key] = this.jsonSafe(value[key], seen, depth + 1); });
    }
    seen.delete(value);
    return out;
  }

  currentData() {
    const st = this.state;
    if (st.mode === 'html') return this.jsonSafe({ mode: 'html', html: st.html, blocks: [], design: st.design });
    return this.jsonSafe({ mode: 'blocks', blocks: st.blocks, design: st.design });
  }

  bindPreview() {
    const overlay = document.getElementById('previewOverlay');
    const btn = document.getElementById('previewBtn');
    const source = document.getElementById('previewSource');
    const orderInput = document.getElementById('previewOrderId');
    const refreshBtn = document.getElementById('previewRefreshBtn');
    if (!overlay || !btn) return;

    const wc = this.config.wc || {};
    if (!wc.canOrders) {
      const opt = document.getElementById('previewOrderOption');
      if (opt) opt.remove();
    }
    if (source) source.addEventListener('change', () => {
      orderInput.hidden = source.value !== 'order';
      if (source.value === 'order') orderInput.focus(); else this.refreshPreview();
    });
    if (orderInput) orderInput.addEventListener('keydown', e => { if (e.key === 'Enter') this.refreshPreview(); });
    if (refreshBtn) refreshBtn.addEventListener('click', () => this.refreshPreview());
    const device = document.getElementById('previewDevice');
    if (device) device.addEventListener('click', e => {
      const choice = e.target.closest('[data-device]');
      if (choice) this.setPreviewDevice(choice.dataset.device);
    });
    btn.addEventListener('click', () => {
      this.commitActiveEdit();
      this.setPreviewDevice(this.isMobile() ? 'mobile' : 'desktop');
      overlay.classList.add('open');
      this.refreshPreview();
    });
  }

  // The preview is a frame, so making it phone-width applies the email's own mobile rules.
  setPreviewDevice(name) {
    const device = document.getElementById('previewDevice');
    const frame = document.getElementById('previewFrame');
    if (device) device.querySelectorAll('[data-device]').forEach(b => {
      b.classList.toggle('active', b.dataset.device === name);
      b.setAttribute('aria-pressed', b.dataset.device === name ? 'true' : 'false');
    });
    if (frame) frame.style.width = name === 'mobile' ? '375px' : '100%';
    if (frame) frame.style.maxWidth = '100%';
  }

  async refreshPreview() {
    const frame = document.getElementById('previewFrame');
    const status = document.getElementById('previewStatus');
    const source = document.getElementById('previewSource');
    const orderInput = document.getElementById('previewOrderId');
    const tplNameEl = document.getElementById('tplName');
    const useOrder = source && source.value === 'order';
    const orderId = useOrder ? parseInt(orderInput.value, 10) || 0 : 0;
    if (useOrder && !orderId) { status.textContent = __('Enter an order ID', 'easy-email-builder-lite'); return; }

    status.textContent = __('Rendering…', 'easy-email-builder-lite');
    try {
      const res = await this.api.preview({ data: this.currentData(), title: tplNameEl ? tplNameEl.value : '', order_id: orderId });
      frame.srcdoc = res.html;
      status.textContent = res.source === 'order' ? sprintf(
        /* translators: %d: order number. */
        __('Showing order #%d', 'easy-email-builder-lite'), orderId) : __('Showing sample data', 'easy-email-builder-lite');
    } catch (err) {
      await this.utils.loadLucideIconData();
      frame.srcdoc = this.renderer.buildExportHtml(tplNameEl ? tplNameEl.value : __('Email', 'easy-email-builder-lite'));
      status.textContent = sprintf(
        /* translators: %s: error message. */
        __('Could not render on the server: %s', 'easy-email-builder-lite'), err.message);
    }
  }

  // One save at a time: a second click while the first is running would create a duplicate template.
  async saveTemplate() {
    if (this.saving) return;
    this.saving = true;
    const saveBtn = document.getElementById('saveBtn');
    if (saveBtn) { saveBtn.disabled = true; saveBtn.setAttribute('aria-busy', 'true'); }
    try {
      this.commitActiveEdit();
      await this.storeTemplate();
    } finally {
      this.saving = false;
      if (saveBtn) { saveBtn.disabled = false; saveBtn.removeAttribute('aria-busy'); }
    }
  }

  async storeTemplate() {
    const tplNameEl = document.getElementById('tplName');
    const tplCatEl = document.getElementById('tplCategory');
    const name = (tplNameEl ? tplNameEl.value.trim() : '') || __('Untitled template', 'easy-email-builder-lite');
    const category = tplCatEl ? tplCatEl.value.trim() : '';
    const payload = { name, category, data: this.currentData() };
    const savedTemplateId = Number(this.state.currentTemplateId);
    const isUpdate = Number.isSafeInteger(savedTemplateId) && savedTemplateId > 0;
    if (!isUpdate && this.config.cf7FormId && this.config.cf7MailType) {
      payload.cf7_form_id = this.config.cf7FormId;
      payload.cf7_mail_type = this.config.cf7MailType;
    }
    if (!isUpdate && this.config.wcEmailId) {
      payload.wc_email_id = this.config.wcEmailId;
    }
    if (!isUpdate && this.config.wpSource) {
      payload.wp_source = this.config.wpSource;
    }
    const mark = this.workMark();
    try {
      const res = isUpdate
        ? await this.api.updateTemplate(this.state.currentTemplateId, payload)
        : await this.api.createTemplate(payload);
      this.state.currentTemplateId = res.id;
      if (window.history && window.history.replaceState) {
        const url = new URL(window.location.href);
        url.searchParams.set('template_id', this.state.currentTemplateId);
        url.searchParams.delete('import');
        window.history.replaceState({}, '', url);
      }
      this.savedMark = mark;
      this.toast(__('Template saved', 'easy-email-builder-lite'));
    } catch (err) {
      if (isUpdate && err.status === 404) {
        this.state.currentTemplateId = 0;
        this.toast(__('That template no longer existed — saving as a new one', 'easy-email-builder-lite'));
        return this.storeTemplate();
      }
      const details = err.data && Array.isArray(err.data.errors) ? '\n• ' + err.data.errors.slice(0, 5).map(e => e.message + (e.line ? ' ' + sprintf(
        /* translators: %d: line number. */
        __('(line %d)', 'easy-email-builder-lite'), e.line) : '')).join('\n• ') : '';
      this.showError(sprintf(
        /* translators: %s: error message. */
        __('Could not save: %s', 'easy-email-builder-lite'), err.message) + details);
    }
  }

  bindHistoryModal() {
    const overlay = document.getElementById('historyOverlay');
    const historyBtn = document.getElementById('historyBtn');
    if (historyBtn) historyBtn.addEventListener('click', () => {
      this.renderVersionList();
      overlay.classList.add('open');
    });
  }

  async renderVersionList() {
    const u = this.utils;
    const wrap = document.getElementById('versionList');
    if (!this.state.currentTemplateId) { wrap.innerHTML = `<p class="note">${esc(__('Save this template at least once — revisions appear here after that.', 'easy-email-builder-lite'))}</p>`; return; }
    wrap.innerHTML = `<p class="note">${esc(__('Loading…', 'easy-email-builder-lite'))}</p>`;
    try {
      const list = await this.api.listRevisions(this.state.currentTemplateId);
      if (!list.length) { wrap.innerHTML = `<p class="note">${esc(__('No earlier versions yet. When you change this template and save it, the version from before that save appears here.', 'easy-email-builder-lite'))}</p>`; return; }
      wrap.innerHTML = list.map(v => `
        <div class="lib-row"><div><div class="name">${u.escapeHtml(v.date_display)}</div><div class="meta">${v.title ? u.escapeHtml(v.title) + ' · ' : ''}${esc(sprintf(
        /* translators: %s: user name. */
        __('by %s', 'easy-email-builder-lite'), v.author))}</div></div>
        <div class="lib-actions"><button data-restore="${v.id}">${esc(__('Restore', 'easy-email-builder-lite'))}</button></div></div>`).join('');
      wrap.querySelectorAll('[data-restore]').forEach(btn => btn.addEventListener('click', async () => {
        const ok = await this.confirmDialog(__('Your current unsaved changes will be replaced.', 'easy-email-builder-lite'), { title: __('Restore this version?', 'easy-email-builder-lite') });
        if (!ok) return;
        try {
          const res = await this.api.restoreRevision(this.state.currentTemplateId, btn.dataset.restore);
          const data = res && res.data;
          if (!data || (!Array.isArray(data.blocks) && data.mode !== 'html')) throw new Error(__('Restored version contained no template data', 'easy-email-builder-lite'));
          this.state.restore(data);
          this.state.currentTemplateId = res.id || this.state.currentTemplateId;
          const tplNameEl = document.getElementById('tplName');
          if (tplNameEl) tplNameEl.value = res.name || '';
          this.categoryPicker.set(res.category);
          this.history.push();
          this.refreshAll();
          this.markSaved();
          document.getElementById('historyOverlay').classList.remove('open');
          this.toast(__('Version restored', 'easy-email-builder-lite'));
        } catch (err) {
          this.showError(sprintf(
        /* translators: %s: error message. */
        __('Could not restore: %s', 'easy-email-builder-lite'), err.message));
        }
      }));
    } catch (err) {
      wrap.innerHTML = `<p class="note">${u.escapeHtml(err.message)}</p>`;
    }
  }

  bindBlockListModal() {
    const drawer = document.getElementById('blockListDrawer');
    const backdrop = document.getElementById('blockListBackdrop');
    const btn = document.getElementById('blockListBtn');

    const open = () => {
      this.renderBlockList();
      drawer.classList.add('open');
      backdrop.classList.add('open');
    };
    const close = () => {
      drawer.classList.remove('open');
      backdrop.classList.remove('open');
    };

    if (btn) btn.addEventListener('click', open);
    backdrop.addEventListener('click', close);
    drawer.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', close));

    this.closeBlockListDrawer = close;
  }

  blockListLabel(b) {
    const f = this.factory;
    if (b.type === 'woo') return f.wooLabel(b.props.subtype);
    if (b.type === 'section') return `Section (${b.props.columns.length} column${b.props.columns.length > 1 ? 's' : ''})`;
    return f.labelFor(b.type);
  }
  blockListPreview(b) {
    const p = b.props;
    const text = p.text || p.name || p.label || p.quote || p.code || '';
    if (!text) return '';
    const plain = this.utils.stripTags(text);
    return plain.length > 44 ? plain.slice(0, 44) + '…' : plain;
  }
  blockListIcon(b) {
    const u = this.utils;
    if (b.type === 'woo') return u.icon(b.props.subtype);
    return u.icon(b.type);
  }

  renderBlockList() {
    const content = document.getElementById('blockListContent');
    if (!this.state.blocks.length) { content.innerHTML = `<p class="note">${esc(__('This email is empty — drag a block onto the canvas first.', 'easy-email-builder-lite'))}</p>`; return; }
    content.innerHTML = this.renderBlockListLevel(this.state.blocks, 0);
    this.bindBlockListEvents(content);
  }

  renderBlockListLevel(list, depth) {
    const u = this.utils;
    return list.map((b, i) => {
      const indent = 12 + depth * 20;
      let rows = `<div class="block-list-row" draggable="true" style="padding-left:${indent}px;" data-blid="${b.id}">
        <span class="block-list-drag" title="${esc(__('Drag to reorder', 'easy-email-builder-lite'))}">${u.icon('grip')}</span>
        <span class="block-list-icon">${this.blockListIcon(b)}</span>
        <span class="block-list-label">${u.escapeHtml(this.blockListLabel(b))}</span>
        <span class="block-list-preview">${u.escapeHtml(this.blockListPreview(b))}</span>
        <span class="block-list-actions">
          <button data-bldel title="${esc(__('Delete', 'easy-email-builder-lite'))}" class="danger">${u.icon('trash')}</button>
        </span>
      </div>`;
      if (b.type === 'section') {
        b.props.columns.forEach((col, ci) => {
          rows += `<div class="block-list-col-label" style="padding-left:${indent + 20}px;">${esc(sprintf(
        /* translators: %d: column number. */
        __('Column %d', 'easy-email-builder-lite'), ci + 1))}</div>`;
          rows += this.renderBlockListLevel(col.blocks, depth + 2);
        });
      } else if (b.type === 'group') {
        rows += this.renderBlockListLevel(b.props.blocks, depth + 1);
      }
      return rows;
    }).join('');
  }

  clearBlockListDropIndicators(content) {
    content.querySelectorAll('.drop-before,.drop-after').forEach(el => el.classList.remove('drop-before', 'drop-after'));
  }

  bindBlockListEvents(content) {
    content.querySelectorAll('.block-list-row').forEach(row => {
      const id = row.dataset.blid;

      row.addEventListener('click', (e) => {
        if (e.target.closest('.block-list-actions') || e.target.closest('.block-list-drag')) return;
        this.selectBlock(id);
        if (this.closeBlockListDrawer) this.closeBlockListDrawer();
        this.scrollBlockIntoView(id);
      });

      row.addEventListener('dragstart', (e) => {
        if (e.target.closest('.block-list-actions')) { e.preventDefault(); return; }
        e.stopPropagation();
        this.blockListDragId = id;
        row.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
      });
      row.addEventListener('dragend', () => {
        row.classList.remove('dragging');
        this.clearBlockListDropIndicators(content);
        this.blockListDragId = null;
      });
      row.addEventListener('dragover', (e) => {
        const dragId = this.blockListDragId;
        if (!dragId || dragId === id) return;
        const srcLoc = this.state.locate(dragId);
        const tgtLoc = this.state.locate(id);
        if (!srcLoc || !tgtLoc || srcLoc.list !== tgtLoc.list) return;
        e.preventDefault();
        const rect = row.getBoundingClientRect();
        const before = (e.clientY - rect.top) < rect.height / 2;
        this.clearBlockListDropIndicators(content);
        row.classList.add(before ? 'drop-before' : 'drop-after');
      });
      row.addEventListener('drop', (e) => {
        const dragId = this.blockListDragId;
        if (!dragId || dragId === id) return;
        const srcLoc = this.state.locate(dragId);
        const tgtLoc = this.state.locate(id);
        if (!srcLoc || !tgtLoc || srcLoc.list !== tgtLoc.list) return;
        e.preventDefault();
        e.stopPropagation();
        const rect = row.getBoundingClientRect();
        const before = (e.clientY - rect.top) < rect.height / 2;
        const list = srcLoc.list;
        const targetBlock = tgtLoc.list[tgtLoc.index];
        const [moved] = list.splice(srcLoc.index, 1);
        let newIndex = list.indexOf(targetBlock);
        if (!before) newIndex++;
        list.splice(newIndex, 0, moved);
        this.clearBlockListDropIndicators(content);
        this.history.push();
        this.renderCanvas();
        this.renderSettings();
        this.renderBlockList();
      });

      const delBtn = row.querySelector('[data-bldel]');
      if (delBtn) delBtn.addEventListener('click', async (e) => {
        e.stopPropagation();
        const ok = await this.confirmDialog(__('This block will be removed from the email.', 'easy-email-builder-lite'), { title: __('Delete this block?', 'easy-email-builder-lite'), danger: true, confirmText: __('Yes, delete it', 'easy-email-builder-lite') });
        if (!ok) return;
        this.deleteBlock(id);
        this.renderBlockList();
      });
    });
  }
}
