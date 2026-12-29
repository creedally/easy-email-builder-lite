import buildTemplates from './class-eb-templates.js';

export default class EBGallery {
  constructor(builder) {
    this.builder = builder;
    this.templates = buildTemplates(builder.factory, builder.config);
    this.filter = 'All';
    this.overlay = document.getElementById('galleryOverlay');
    this.grid = document.getElementById('galleryGrid');
    this.filters = document.getElementById('galleryFilters');
  }

  bind() {
    const btn = document.getElementById('templatesBtn');
    if (btn) btn.addEventListener('click', () => this.open());
  }

  open() {
    if (!this.overlay) return;
    this.render();
    this.overlay.classList.add('open');
  }

  close() {
    if (this.overlay) this.overlay.classList.remove('open');
  }

  render() {
    const u = this.builder.utils;
    const base = (this.builder.config.assetsUrl || '') + 'images/templates/';
    const cats = ['All', ...Array.from(new Set(this.templates.map(t => t.category)))];
    this.filters.innerHTML = cats.map(c => `<button type="button" class="${c === this.filter ? 'active' : ''}" data-filter="${u.escapeAttr(c)}">${u.escapeHtml(c)}</button>`).join('');
    this.filters.querySelectorAll('button').forEach(b => b.addEventListener('click', () => { this.filter = b.dataset.filter; this.render(); }));

    const list = this.templates.filter(t => this.filter === 'All' || t.category === this.filter);
    const cards = list.map(t => `
      <button type="button" class="gallery-card" data-tpl="${t.id}">
        <span class="gallery-thumb ${t.thumb ? '' : 'is-blank'}">${t.thumb ? `<img src="${u.escapeAttr(base + t.thumb)}" alt="" loading="lazy">` : `<span>Blank</span>`}</span>
        <span class="gallery-meta"><strong>${u.escapeHtml(t.name)}</strong><em>${u.escapeHtml(t.category)}</em></span>
        <span class="gallery-desc">${u.escapeHtml(t.description)}</span>
      </button>`).join('');
    const importCard = (this.filter === 'All' || this.filter === 'Basic') ? `
      <button type="button" class="gallery-card gallery-import" data-import="1">
        <span class="gallery-thumb is-blank"><span>&lt;/&gt;</span></span>
        <span class="gallery-meta"><strong>Import HTML</strong><em>Basic</em></span>
        <span class="gallery-desc">Bring your own HTML email. It's checked first, then imported exactly as provided.</span>
      </button>` : '';
    this.grid.innerHTML = cards + importCard;

    this.grid.querySelectorAll('[data-tpl]').forEach(el => el.addEventListener('click', () => {
      const t = this.templates.find(x => x.id === el.dataset.tpl);
      if (t) this.builder.applyTemplate(t);
    }));
    const imp = this.grid.querySelector('[data-import]');
    if (imp) imp.addEventListener('click', () => { this.close(); this.builder.htmlMode.openImport(); });
  }
}
