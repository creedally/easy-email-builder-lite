import { __, sprintf, esc } from './eb-i18n.js';

/**
 * Category dropdown in the builder's top bar.
 *
 * Lists the existing categories, filters them while typing, and adds a new one
 * on the spot. The chosen name is kept in the hidden #tplCategory field.
 */
export default class EBCategoryPicker {
  constructor(builder) {
    this.builder = builder;
    this.input = document.getElementById('tplCategory');
    this.box = document.getElementById('categoryPicker');
    this.button = document.getElementById('categoryButton');
    this.items = builder.config.categories || [];
    this.panel = null;
  }

  bind() {
    if (!this.button) return;
    this.button.addEventListener('click', () => (this.panel ? this.close() : this.open()));
    this.button.addEventListener('keydown', e => {
      if (e.key === 'ArrowDown') { e.preventDefault(); this.open(); }
    });
    document.addEventListener('pointerdown', e => {
      if (this.panel && !this.panel.contains(e.target) && !this.box.contains(e.target)) this.close();
    });
    window.addEventListener('resize', () => this.close());
    this.sync();
  }

  hide() {
    if (this.box) this.box.hidden = true;
  }

  set(name) {
    if (this.input) this.input.value = name || '';
    this.sync();
  }

  sync() {
    if (!this.button) return;
    const name = this.input.value;
    this.button.querySelector('.category-value').textContent = name || __('None', 'easy-email-builder-lite');
    this.button.classList.toggle('is-empty', !name);
    this.button.title = name ? sprintf(
        /* translators: %s: category name. */
        __('Category: %s', 'easy-email-builder-lite'), name) : __('Choose a category', 'easy-email-builder-lite');
  }

  open() {
    if (this.panel) return;
    const panel = document.createElement('div');
    panel.className = 'category-panel';
    panel.innerHTML = `
      <div class="category-search"><input type="text" maxlength="100" placeholder="${esc(__('Search or type a new category', 'easy-email-builder-lite'))}" autocomplete="off" spellcheck="false" role="combobox" aria-expanded="true" aria-controls="categoryList" aria-label="${esc(__('Search or add a category', 'easy-email-builder-lite'))}"></div>
      <div class="category-list" id="categoryList" role="listbox" aria-label="${esc(__('Categories', 'easy-email-builder-lite'))}"></div>
      ${this.builder.config.categoriesUrl ? `<a class="category-manage" href="${this.builder.utils.escapeAttr(this.builder.config.categoriesUrl)}" target="_blank" rel="noopener">${esc(__('Manage categories', 'easy-email-builder-lite'))}</a>` : ''}`;
    this.box.closest('.eb-wrap').appendChild(panel);
    this.panel = panel;
    this.search = panel.querySelector('input');
    this.list = panel.querySelector('.category-list');

    const rect = this.button.getBoundingClientRect();
    panel.style.top = (rect.bottom + 6) + 'px';
    panel.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - panel.offsetWidth - 8)) + 'px';
    this.button.setAttribute('aria-expanded', 'true');

    this.search.addEventListener('input', () => this.render());
    this.search.addEventListener('keydown', e => this.key(e));
    this.list.addEventListener('click', e => {
      const row = e.target.closest('.category-option');
      if (row) this.choose(row);
    });
    this.render();
    this.search.focus();
  }

  close(focus) {
    if (!this.panel) return;
    this.panel.remove();
    this.panel = null;
    this.button.setAttribute('aria-expanded', 'false');
    if (focus) this.button.focus();
  }

  render() {
    const u = this.builder.utils;
    const typed = this.search.value.trim();
    const find = typed.toLowerCase();
    const current = this.input.value;
    const found = this.items.filter(c => c.name.toLowerCase().includes(find));
    const exact = this.items.some(c => c.name.toLowerCase() === find);
    const row = (cls, attrs, html, on) => `<button type="button" tabindex="-1" class="category-option ${cls}${on ? ' is-selected' : ''}" role="option" aria-selected="${on ? 'true' : 'false'}" ${attrs}>${html}</button>`;
    const tick = '<svg class="tick" viewBox="0 0 24 24" fill="none" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>';

    let html = typed ? '' : row('is-none', 'data-name=""', `<span>${esc(__('No category', 'easy-email-builder-lite'))}</span>${tick}`, !current);
    html += found.map(c => row('', `data-name="${u.escapeAttr(c.name)}" style="padding-left:${10 + (typed ? 0 : c.depth) * 16}px"`, `<span>${u.escapeHtml(c.name)}</span>${tick}`, c.name === current)).join('');
    if (typed && !exact) html += row('is-add', `data-add="${u.escapeAttr(typed)}"`, `<b aria-hidden="true">+</b><span>${esc(sprintf(
        /* translators: %s: category name. */
        __('Add “%s”', 'easy-email-builder-lite'), typed))}</span>`, false);
    if (!typed && !this.items.length) html += `<p class="category-empty">${esc(__('No categories yet. Type a name above to add one.', 'easy-email-builder-lite'))}</p>`;
    this.list.innerHTML = html;

    const rows = this.rows();
    this.mark(typed ? 0 : Math.max(0, rows.findIndex(r => r.classList.contains('is-selected'))));
  }

  rows() {
    return Array.from(this.list.querySelectorAll('.category-option'));
  }

  mark(index) {
    const rows = this.rows();
    if (!rows.length) return;
    this.index = (index + rows.length) % rows.length;
    rows.forEach((r, i) => r.classList.toggle('is-active', i === this.index));
    rows[this.index].scrollIntoView({ block: 'nearest' });
  }

  key(e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      this.mark(this.index + (e.key === 'ArrowDown' ? 1 : -1));
    } else if (e.key === 'Enter') {
      e.preventDefault();
      const row = this.rows()[this.index];
      if (row) this.choose(row);
    } else if (e.key === 'Escape') {
      e.preventDefault();
      this.close(true);
    } else if (e.key === 'Tab') {
      this.close();
    }
  }

  async choose(row) {
    if (row.dataset.add === undefined) {
      this.set(row.dataset.name);
      this.close(true);
      return;
    }
    if (this.adding) return;
    this.adding = true;
    row.disabled = true;
    try {
      const { name } = await this.builder.api.createCategory(row.dataset.add);
      if (!this.items.some(c => c.name === name)) {
        this.items.push({ name, depth: 0 });
      }
      this.set(name);
      this.close(true);
      this.builder.toast(sprintf(
        /* translators: %s: category name. */
        __('Category “%s” added', 'easy-email-builder-lite'), name));
    } catch (err) {
      row.disabled = false;
      this.builder.showError(err.message, __('The category could not be added', 'easy-email-builder-lite'));
    } finally {
      this.adding = false;
    }
  }
}
