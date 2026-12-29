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
    const title = (label) => b.textField('title', label || 'Card title', p.title || '');
    const dynNote = `<p class="note">Fields with <span class="mtag">{{tags}}</span> are filled from the order when the email is sent. Type over a tag to use fixed text instead.</p>`;

    switch (p.subtype) {
      case 'product':
        return this.productSource(p)
          + b.textField('name', 'Product name', p.name, true) + b.textField('price', 'Price', p.price, true)
          + b.textareaField('description', 'Description', p.description, true)
          + b.textField('buttonText', 'Button text (blank = no button)', p.buttonText) + b.textField('link', 'Button / product URL', p.link, true)
          + b.imageFieldHtml('image', 'Product image', p.image)
          + `<p class="note">Keep <span class="mtag">{{product.image}}</span> to use the product's own picture.</p>`;
      case 'order':
        return title('Card title') + dynNote
          + b.textField('number', 'Order number', p.number, true) + b.textField('date', 'Date', p.date, true)
          + b.textField('items', 'Items', p.items, true)
          + `<p class="note">With <span class="mtag">{{order.items_html}}</span> the email shows a styled list of every product (picture, name, quantity, price).</p>`
          + b.textField('subtotal', 'Subtotal (blank = hide)', p.subtotal || '', true) + b.textField('shipping', 'Shipping (blank = hide)', p.shipping || '', true)
          + b.textField('discount', 'Discount (blank = hide)', p.discount || '', true) + b.textField('tax', 'Tax (blank = hide)', p.tax || '', true)
          + b.textField('total', 'Total', p.total, true);
      case 'customer':
        return title('Card title') + dynNote + b.textField('name', 'Name', p.name, true) + b.textField('email', 'Email', p.email, true)
          + b.textField('phone', 'Phone (blank = hide)', p.phone || '', true) + b.textareaField('address', 'Address (blank = hide)', p.address || '', true);
      case 'coupon':
        return this.couponSource(p) + title('Card title (optional)')
          + b.textField('amount', 'Discount amount', p.amount, true) + b.textField('code', 'Coupon code', p.code, true)
          + b.textField('expiry', 'Expiry (blank = hide)', p.expiry || '', true) + b.textField('note', 'Note', p.note);
      case 'shipping':
        return title('Card title') + dynNote + b.textField('method', 'Shipping method', p.method, true) + b.textareaField('address', 'Address', p.address, true) + b.textField('tracking', 'Tracking URL', p.tracking, true);
      case 'payment':
        return title('Card title') + dynNote + b.textField('method', 'Payment method', p.method, true) + b.textField('last4', 'Card ending', p.last4, true);
      case 'store_address':
        return this.storeSource(p) + title('Card title') + b.textField('name', 'Store name', p.name, true) + b.textareaField('address', 'Address', p.address, true)
          + b.textField('phone', 'Phone', p.phone, true) + b.textField('email', 'Email', p.email, true);
      default: return '';
    }
  }

  styleFields(block) {
    return `<p class="note">Cards use a fixed, email-safe layout. Pick an accent colour to match this email.</p>`
      + this.b.colorField('accent', 'Accent colour (blank = brand colour)', this.b.effProps(block).accent || '', this.b.renderer.accentOf({}));
  }

  notAvailable(what) {
    return `<p class="note woo-warn">WooCommerce is not active, so ${what} can't be looked up. The block still fills itself from the order when the email is sent.</p>`;
  }

  segmented(role, active, options) {
    return `<div class="field"><label>Data source</label><div class="align-group" data-role="${role}">${options.map(([v, l]) => `<button type="button" data-val="${v}" class="${active === v ? 'active' : ''}">${l}</button>`).join('')}</div></div>`;
  }

  productSource(p) {
    const u = this.b.utils;
    const specific = p.source === 'specific';
    let html = this.segmented('woo-source', specific ? 'specific' : 'dynamic', [['dynamic', 'From the order'], ['specific', 'Specific product']]);
    if (!specific) return html + `<p class="note">Shows the product from the order (or the first item). Choose <strong>Specific product</strong> to feature one product of your store.</p>`;
    if (!this.wc.active) return html + this.notAvailable('products');
    const sel = p.productId ? `
      <div class="woo-selected">
        ${p.preview && p.preview.image ? `<img src="${u.escapeAttr(p.preview.image)}" alt="">` : ''}
        <div><strong>${u.escapeHtml((p.preview && p.preview.name) || p.name)}</strong><span>#${p.productId}${p.preview && p.preview.price ? ' · ' + u.escapeHtml(p.preview.price) : ''}</span></div>
        <button type="button" class="btn" data-woo-refresh title="Copy the latest details from WooCommerce again">Refresh</button>
      </div>` : '';
    html += `<div class="field woo-picker" data-picker="product"><label>${p.productId ? 'Change product' : 'Assign a product'}</label>${sel}
      <input type="text" class="woo-search" data-woo-search placeholder="Search products by name or SKU…" autocomplete="off">
      <div class="woo-results" data-woo-results></div>
      <p class="note">Its name, price, description, link and picture are copied into this block from WooCommerce — then edit any of them below.</p></div>`;
    return html;
  }

  couponSource(p) {
    const u = this.b.utils;
    const specific = p.source === 'specific';
    let html = this.segmented('woo-source', specific ? 'specific' : 'dynamic', [['dynamic', 'From the order'], ['specific', 'Specific coupon']]);
    if (!specific) return html + `<p class="note">Shows the coupon used on the order. Choose <strong>Specific coupon</strong> to promote one of your WooCommerce coupons.</p>`;
    if (!this.wc.active) return html + this.notAvailable('coupons');
    if (!this.wc.canCoupons) return html + `<p class="note woo-warn">Assigning coupons needs a Shop manager or Administrator account.</p>`;
    const sel = p.couponId ? `<div class="woo-selected"><div><strong>${u.escapeHtml(p.code)}</strong><span>${u.escapeHtml(p.amount)}</span></div></div>` : '';
    html += `<div class="field woo-picker" data-picker="coupon"><label>${p.couponId ? 'Change coupon' : 'Assign a coupon'}</label>${sel}
      <input type="text" class="woo-search" data-woo-search placeholder="Search coupon codes…" autocomplete="off">
      <div class="woo-results" data-woo-results></div>
      <p class="note">The code, discount and expiry are copied from WooCommerce — then edit any of them below.</p></div>`;
    return html;
  }

  storeSource(p) {
    const fetched = p.source === 'woocommerce';
    if (!this.wc.active) return `<p class="note woo-warn">WooCommerce is not active. The <span class="mtag">{{store.*}}</span> tags use your site name and admin email until it is.</p>`;
    return `<div class="field"><label>Store details</label>
      <div class="woo-store-actions">
        <button type="button" class="btn" data-woo-store="fetch">Fetch from WooCommerce</button>
        <button type="button" class="btn" data-woo-store="tags">Use dynamic tags</button>
      </div>
      <p class="note">${fetched ? 'Filled from WooCommerce → Settings → General. Edit any line below.' : 'Copies the address, phone and email from WooCommerce → Settings → General into this block.'}</p></div>`;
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
        results.innerHTML = '<div class="woo-loading">Searching…</div>';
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
      const ok = await b.confirmDialog('The name, price, description, link and image will be replaced with the latest values from WooCommerce.', { title: 'Refresh from WooCommerce?', confirmText: 'Yes, refresh' });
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
    if (!rows.length) { el.innerHTML = `<div class="woo-loading">No ${kind === 'product' ? 'products' : 'coupons'} found.</div>`; return; }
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
    this.commit(block, 'Product details loaded from WooCommerce');
  }

  applyCoupon(block, c) {
    Object.assign(block.props, { source: 'specific', couponId: c.id, code: c.code, amount: c.amount || '', expiry: c.expiry || '' });
    this.commit(block, 'Coupon details loaded from WooCommerce');
  }

  applyStore(block, store) {
    Object.assign(block.props, { source: 'woocommerce', name: store.name || '', address: store.address || '', phone: store.phone || '', email: store.email || '' });
    this.commit(block, 'Store details loaded from WooCommerce');
  }

  resetStore(block) {
    Object.assign(block.props, { source: 'dynamic', name: '{{store.name}}', address: '{{store.address}}', phone: '{{store.phone}}', email: '{{store.email}}' });
    this.commit(block, 'Using dynamic store tags');
  }
}
