import { __, esc } from './eb-i18n.js';

export default class EBWooPanel {
  constructor(builder) {
    this.b = builder;
    this.debounce = null;
    this.seq = 0;
  }

  get wc() { return (this.b.config.wc) || { active: false }; }

  contentFields(block) {
    const p = block.props;
    const b = this.b;
    const title = (label) => b.textField('title', label || __('Card title', 'easy-email-builder-lite'), p.title || '');
    const dynNote = `<p class="note">${esc(__('Fields with {{tags}} are filled from the order when the email is sent. Type over a tag to use fixed text instead.', 'easy-email-builder-lite'))}</p>`;

    switch (p.subtype) {
      case 'product':
        return this.productSource(p)
          + b.textField('name', __('Product name', 'easy-email-builder-lite'), p.name, true) + b.textField('price', __('Price', 'easy-email-builder-lite'), p.price, true)
          + b.textareaField('description', __('Description', 'easy-email-builder-lite'), p.description, true)
          + b.textField('buttonText', __('Button text (blank = no button)', 'easy-email-builder-lite'), p.buttonText) + b.textField('link', __('Button / product URL', 'easy-email-builder-lite'), p.link, true)
          + b.imageFieldHtml('image', __('Product image', 'easy-email-builder-lite'), p.image)
          + `<p class="note">${esc(__('Keep {{product.image}} to use the product\'s own picture.', 'easy-email-builder-lite'))}</p>`;
      case 'order':
        return title(__('Card title', 'easy-email-builder-lite')) + dynNote
          + b.textField('number', __('Order number', 'easy-email-builder-lite'), p.number, true) + b.textField('date', __('Date', 'easy-email-builder-lite'), p.date, true)
          + b.textField('items', __('Items', 'easy-email-builder-lite'), p.items, true)
          + `<p class="note">${esc(__('With {{order.items_html}} the email shows a styled list of every product (picture, name, quantity, price).', 'easy-email-builder-lite'))}</p>`
          + b.textField('subtotal', __('Subtotal (blank = hide)', 'easy-email-builder-lite'), p.subtotal || '', true) + b.textField('shipping', __('Shipping (blank = hide)', 'easy-email-builder-lite'), p.shipping || '', true)
          + b.textField('discount', __('Discount (blank = hide)', 'easy-email-builder-lite'), p.discount || '', true) + b.textField('tax', __('Tax (blank = hide)', 'easy-email-builder-lite'), p.tax || '', true)
          + b.textField('total', __('Total', 'easy-email-builder-lite'), p.total, true);
      case 'customer':
        return title(__('Card title', 'easy-email-builder-lite')) + dynNote + b.textField('name', __('Name', 'easy-email-builder-lite'), p.name, true) + b.textField('email', __('Email', 'easy-email-builder-lite'), p.email, true)
          + b.textField('phone', __('Phone (blank = hide)', 'easy-email-builder-lite'), p.phone || '', true) + b.textareaField('address', __('Address (blank = hide)', 'easy-email-builder-lite'), p.address || '', true);
      case 'coupon':
        return this.couponSource(p) + title(__('Card title (optional)', 'easy-email-builder-lite'))
          + b.textField('amount', __('Discount amount', 'easy-email-builder-lite'), p.amount, true) + b.textField('code', __('Coupon code', 'easy-email-builder-lite'), p.code, true)
          + b.textField('expiry', __('Expiry (blank = hide)', 'easy-email-builder-lite'), p.expiry || '', true) + b.textField('note', __('Note', 'easy-email-builder-lite'), p.note);
      case 'shipping':
        return title(__('Card title', 'easy-email-builder-lite')) + dynNote + b.textField('method', __('Shipping method', 'easy-email-builder-lite'), p.method, true) + b.textareaField('address', __('Address', 'easy-email-builder-lite'), p.address, true) + b.textField('tracking', __('Tracking URL', 'easy-email-builder-lite'), p.tracking, true);
      case 'payment':
        return title(__('Card title', 'easy-email-builder-lite')) + dynNote + b.textField('method', __('Payment method', 'easy-email-builder-lite'), p.method, true) + b.textField('last4', __('Card ending', 'easy-email-builder-lite'), p.last4, true);
      case 'store_address':
        return this.storeSource(p) + title(__('Card title', 'easy-email-builder-lite')) + b.textField('name', __('Store name', 'easy-email-builder-lite'), p.name, true) + b.textareaField('address', __('Address', 'easy-email-builder-lite'), p.address, true)
          + b.textField('phone', __('Phone', 'easy-email-builder-lite'), p.phone, true) + b.textField('email', __('Email', 'easy-email-builder-lite'), p.email, true);
      default: return '';
    }
  }

  styleFields(block) {
    return `<p class="note">${esc(__('Cards use a fixed, email-safe layout. Pick an accent colour to match this email.', 'easy-email-builder-lite'))}</p>`
      + this.b.colorField('accent', __('Accent colour (blank = brand colour)', 'easy-email-builder-lite'), this.b.effProps(block).accent || '', this.b.renderer.accentOf({}));
  }

  notAvailable(what) {
    const text = what === 'products'
      ? __('WooCommerce is not active, so products can\'t be looked up. The block still fills itself from the order when the email is sent.', 'easy-email-builder-lite')
      : __('WooCommerce is not active, so coupons can\'t be looked up. The block still fills itself from the order when the email is sent.', 'easy-email-builder-lite');
    return `<p class="note woo-warn">${esc(text)}</p>`;
  }

  segmented(role, active, options) {
    return `<div class="field"><label>${esc(__('Data source', 'easy-email-builder-lite'))}</label><div class="align-group" data-role="${role}">${options.map(([v, l]) => `<button type="button" data-val="${v}" class="${active === v ? 'active' : ''}">${esc(l)}</button>`).join('')}</div></div>`;
  }

  productSource(p) {
    const u = this.b.utils;
    const specific = p.source === 'specific';
    let html = this.segmented('woo-source', specific ? 'specific' : 'dynamic', [['dynamic', __('From the order', 'easy-email-builder-lite')], ['specific', __('Specific product', 'easy-email-builder-lite')]]);
    if (!specific) return html + `<p class="note">${esc(__('Shows the product from the order (or the first item). Choose “Specific product” to feature one product of your store.', 'easy-email-builder-lite'))}</p>`;
    if (!this.wc.active) return html + this.notAvailable('products');
    const sel = p.productId ? `
      <div class="woo-selected">
        ${p.preview && p.preview.image ? `<img src="${u.escapeAttr(p.preview.image)}" alt="">` : ''}
        <div><strong>${u.escapeHtml((p.preview && p.preview.name) || p.name)}</strong><span>#${p.productId}${p.preview && p.preview.price ? ' · ' + u.escapeHtml(p.preview.price) : ''}</span></div>
        <button type="button" class="btn" data-woo-refresh title="${esc(__('Copy the latest details from WooCommerce again', 'easy-email-builder-lite'))}">${esc(__('Refresh', 'easy-email-builder-lite'))}</button>
      </div>` : '';
    html += `<div class="field woo-picker" data-picker="product"><label>${p.productId ? esc(__('Change product', 'easy-email-builder-lite')) : esc(__('Assign a product', 'easy-email-builder-lite'))}</label>${sel}
      <input type="text" class="woo-search" data-woo-search placeholder="${esc(__('Search products by name or SKU…', 'easy-email-builder-lite'))}" autocomplete="off">
      <div class="woo-results" data-woo-results></div>
      <p class="note">${esc(__('Its name, price, description, link and picture are copied into this block from WooCommerce — then edit any of them below.', 'easy-email-builder-lite'))}</p></div>`;
    return html;
  }

  couponSource(p) {
    const u = this.b.utils;
    const specific = p.source === 'specific';
    let html = this.segmented('woo-source', specific ? 'specific' : 'dynamic', [['dynamic', __('From the order', 'easy-email-builder-lite')], ['specific', __('Specific coupon', 'easy-email-builder-lite')]]);
    if (!specific) return html + `<p class="note">${esc(__('Shows the coupon used on the order. Choose “Specific coupon” to promote one of your WooCommerce coupons.', 'easy-email-builder-lite'))}</p>`;
    if (!this.wc.active) return html + this.notAvailable('coupons');
    if (!this.wc.canCoupons) return html + `<p class="note woo-warn">${esc(__('Assigning coupons needs a Shop manager or Administrator account.', 'easy-email-builder-lite'))}</p>`;
    const sel = p.couponId ? `<div class="woo-selected"><div><strong>${u.escapeHtml(p.code)}</strong><span>${u.escapeHtml(p.amount)}</span></div></div>` : '';
    html += `<div class="field woo-picker" data-picker="coupon"><label>${p.couponId ? esc(__('Change coupon', 'easy-email-builder-lite')) : esc(__('Assign a coupon', 'easy-email-builder-lite'))}</label>${sel}
      <input type="text" class="woo-search" data-woo-search placeholder="${esc(__('Search coupon codes…', 'easy-email-builder-lite'))}" autocomplete="off">
      <div class="woo-results" data-woo-results></div>
      <p class="note">${esc(__('The code, discount and expiry are copied from WooCommerce — then edit any of them below.', 'easy-email-builder-lite'))}</p></div>`;
    return html;
  }

  storeSource(p) {
    const fetched = p.source === 'woocommerce';
    if (!this.wc.active) return `<p class="note woo-warn">${esc(__('WooCommerce is not active. The {{store.*}} tags use your site name and admin email until it is.', 'easy-email-builder-lite'))}</p>`;
    return `<div class="field"><label>${esc(__('Store details', 'easy-email-builder-lite'))}</label>
      <div class="woo-store-actions">
        <button type="button" class="btn" data-woo-store="fetch">${esc(__('Fetch from WooCommerce', 'easy-email-builder-lite'))}</button>
        <button type="button" class="btn" data-woo-store="tags">${esc(__('Use dynamic tags', 'easy-email-builder-lite'))}</button>
      </div>
      <p class="note">${fetched ? esc(__('Filled from WooCommerce → Settings → General. Edit any line below.', 'easy-email-builder-lite')) : esc(__('Copies the address, phone and email from WooCommerce → Settings → General into this block.', 'easy-email-builder-lite'))}</p></div>`;
  }

  bind(block, wrap) {
    const b = this.b;
    const p = block.props;

    const src = wrap.querySelector('[data-role="woo-source"]');
    if (src) src.querySelectorAll('button').forEach(btn => btn.addEventListener('click', () => this.setSource(block, btn.dataset.val)));

    const picker = wrap.querySelector('.woo-picker');
    if (picker) {
      const kind = picker.dataset.picker;
      const input = picker.querySelector('[data-woo-search]');
      const results = picker.querySelector('[data-woo-results]');
      const run = async () => {
        const seq = ++this.seq;
        results.innerHTML = `<div class="woo-loading">${esc(__('Searching…', 'easy-email-builder-lite'))}</div>`;
        try {
          const rows = kind === 'product' ? await b.api.wcProducts(input.value.trim()) : await b.api.wcCoupons(input.value.trim());
          if (seq === this.seq) this.renderResults(results, rows, kind, block);
        } catch (err) {
          if (seq === this.seq) results.innerHTML = `<div class="woo-loading">${b.utils.escapeHtml(err.message)}</div>`;
        }
      };
      input.addEventListener('input', () => { clearTimeout(this.debounce); this.debounce = setTimeout(run, 260); });
      input.addEventListener('focus', () => { if (!results.children.length) run(); });
    }

    const refresh = wrap.querySelector('[data-woo-refresh]');
    if (refresh) refresh.addEventListener('click', async () => {
      const ok = await b.confirmDialog(__('The name, price, description, link and image will be replaced with the latest values from WooCommerce.', 'easy-email-builder-lite'), { title: __('Refresh from WooCommerce?', 'easy-email-builder-lite'), confirmText: __('Yes, refresh', 'easy-email-builder-lite') });
      if (!ok) return;
      try { this.applyProduct(block, await b.api.wcProduct(p.productId)); } catch (err) { b.showError(err.message); }
    });

    wrap.querySelectorAll('[data-woo-store]').forEach(btn => btn.addEventListener('click', async () => {
      if (btn.dataset.wooStore === 'tags') { this.resetStore(block); return; }
      try {
        this.applyStore(block, await b.api.wcStore());
      } catch (err) {
        if (this.wc.store) this.applyStore(block, this.wc.store); else b.showError(err.message);
      }
    }));
  }

  commit(block, message) {
    const b = this.b;
    b.history.push();
    b.renderCanvas();
    b.renderSettings();
    if (message) b.toast(message);
  }

  setSource(block, value) {
    const p = block.props;
    const d = this.b.factory.wooDefaults(p.subtype);
    if (p.subtype === 'product') {
      if (value === 'dynamic') {
        Object.assign(p, { source: 'dynamic', productId: 0, name: d.name, price: d.price, description: d.description, link: d.link, image: d.image });
        delete p.preview;
      } else {
        p.source = 'specific';
      }
    } else if (p.subtype === 'coupon') {
      if (value === 'dynamic') Object.assign(p, { source: 'dynamic', couponId: 0, code: d.code, amount: d.amount, expiry: d.expiry });
      else p.source = 'specific';
    }
    this.commit(block);
  }

  renderResults(el, rows, kind, block) {
    const u = this.b.utils;
    if (!rows.length) { el.innerHTML = `<div class="woo-loading">${kind === 'product' ? esc(__('No products found.', 'easy-email-builder-lite')) : esc(__('No coupons found.', 'easy-email-builder-lite'))}</div>`; return; }
    el.innerHTML = rows.map((r, i) => kind === 'product'
      ? `<button type="button" class="woo-result" data-i="${i}">${r.image ? `<img src="${u.escapeAttr(r.image)}" alt="">` : '<span class="ph"></span>'}<span><strong>${u.escapeHtml(r.name)}</strong><em>${u.escapeHtml(r.price || '')}${r.sku ? ' · ' + u.escapeHtml(r.sku) : ''}</em></span></button>`
      : `<button type="button" class="woo-result" data-i="${i}"><span class="ph code">%</span><span><strong>${u.escapeHtml(r.code)}</strong><em>${u.escapeHtml(r.amount || '')}${r.expiry ? ' · ' + u.escapeHtml(r.expiry) : ''}</em></span></button>`).join('');
    el.querySelectorAll('.woo-result').forEach(btn => btn.addEventListener('click', () => {
      const r = rows[parseInt(btn.dataset.i, 10)];
      if (kind === 'product') this.applyProduct(block, r); else this.applyCoupon(block, r);
    }));
  }

  applyProduct(block, prod) {
    Object.assign(block.props, {
      source: 'specific', productId: prod.id,
      name: prod.name, price: prod.price, description: prod.short_description || '', link: prod.url, image: prod.image,
      preview: { name: prod.name, price: prod.price, image: prod.image }
    });
    this.commit(block, __('Product details loaded from WooCommerce', 'easy-email-builder-lite'));
  }

  applyCoupon(block, c) {
    Object.assign(block.props, { source: 'specific', couponId: c.id, code: c.code, amount: c.amount || '', expiry: c.expiry || '' });
    this.commit(block, __('Coupon details loaded from WooCommerce', 'easy-email-builder-lite'));
  }

  applyStore(block, store) {
    Object.assign(block.props, { source: 'woocommerce', name: store.name || '', address: store.address || '', phone: store.phone || '', email: store.email || '' });
    this.commit(block, __('Store details loaded from WooCommerce', 'easy-email-builder-lite'));
  }

  resetStore(block) {
    Object.assign(block.props, { source: 'dynamic', name: '{{store.name}}', address: '{{store.address}}', phone: '{{store.phone}}', email: '{{store.email}}' });
    this.commit(block, __('Using dynamic store tags', 'easy-email-builder-lite'));
  }
}
