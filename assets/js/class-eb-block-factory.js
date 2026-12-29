export default class EBBlockFactory {
  constructor(utils, config) {
    this.utils = utils;
    this.config = config || {};

    this.LIB_CONTENT = [
      ['heading', 'Heading'], ['text', 'Text'], ['image', 'Image'], ['button', 'Button'], ['social', 'Social'], ['divider', 'Divider'], ['html', 'HTML'],
      ['video', 'Video'], ['rating', 'Rating'], ['testimonial', 'Quote'], ['iconlist', 'Icon list'], ['table', 'Table'], ['signature', 'Signature'], ['gallery', 'Gallery'], ['progress', 'Progress']
    ];
    this.LIB_STRUCTURE = [['header', 'Header'], ['brandlogo', 'Brand logo'], ['section', 'Section'], ['group', 'Group'], ['spacer', 'Spacer'], ['footer', 'Footer']];
    this.LIB_WOO = [['product', 'Product'], ['order', 'Order'], ['customer', 'Customer'], ['coupon', 'Coupon'], ['shipping', 'Shipping'], ['payment', 'Payment'], ['subscription', 'Subscription'], ['store_address', 'Store address']];

    // Shown in the builder as a preview of the separate Pro plugin. They cannot be added here.
    this.PRO_BLOCKS = new Set(['social', 'video', 'signature', 'testimonial', 'table', 'woo:subscription']);

    this.branding = Object.assign({
      brand_name: 'Your Brand',
      brand_logo: '',
      header_bg: '#0E7C66',
      header_color: '#FFFFFF',
      button_bg: '#0E7C66',
      button_color: '#FFFFFF',
      footer_bg: '#F7F8F9',
      footer_color: '#9AA1AC',
      footer_text: '123 Market Street, Suite 400, San Francisco, CA — You are receiving this because you subscribed.',
      unsub_text: 'Unsubscribe',
      unsub_url: '{{unsubscribe.url}}'
    }, this.config.branding || {});
    this.wcStore = (this.config.wc && this.config.wc.active && this.config.wc.store) ? this.config.wc.store : null;
  }

  isLocked(type) {
    return this.PRO_BLOCKS.has(type);
  }

  // Whether a block already in the email belongs to the separate Pro plugin.
  isBlockLocked(b) {
    return this.isLocked(b.type) || (b.type === 'woo' && this.isLocked('woo:' + b.props.subtype));
  }

  // Copy of a block list without Pro blocks. Used for output.
  withoutLocked(list) {
    return (list || []).filter(b => !this.isBlockLocked(b)).map(b => {
      const props = Object.assign({}, b.props);
      if (Array.isArray(props.blocks)) props.blocks = this.withoutLocked(props.blocks);
      if (Array.isArray(props.columns)) props.columns = props.columns.map(c => Object.assign({}, c, { blocks: this.withoutLocked(c.blocks) }));
      return Object.assign({}, b, { props });
    });
  }

  licenceText() {
    const hidden = 'Until then it is not shown in the preview or in emails.';
    switch ((this.config.licence || {}).state) {
      case 'active': return { short: 'Edit it in Easy Email Builder Pro.', why: 'You can only edit this block in Easy Email Builder Pro. Pro includes it in your emails, but it is not shown in this preview.' };
      case 'expired': return { short: 'Your licence has expired.', why: 'Your licence has expired. Renew it to use this block. ' + hidden, buy: 'Renew licence' };
      case 'inactive': return { short: 'Your licence is not active.', why: 'Your licence is not active. Activate it, or buy a licence, to use this block. ' + hidden, buy: 'Buy a licence' };
      case 'none': return { short: 'It needs an active licence.', why: 'To use this block, buy a licence or activate the one you have. ' + hidden, buy: 'Buy a licence' };
      default: return { short: 'It needs Easy Email Builder Pro.', why: 'To use this block, you need Easy Email Builder Pro with an active licence. ' + hidden, buy: 'Buy a licence' };
    }
  }

  lockedSummaryText(n) {
    const one = n === 1;
    if ((this.config.licence || {}).state === 'active') {
      return `<strong>${one ? '1 Pro block can' : n + ' Pro blocks can'} only be edited in Pro.</strong> Pro includes ${one ? 'it' : 'them'} in your emails, but ${one ? 'it is' : 'they are'} not shown in this preview.`;
    }
    return `<strong>${one ? '1 Pro block needs' : n + ' Pro blocks need'} an active licence.</strong> ${one ? 'It stays' : 'They stay'} saved in this template, but ${one ? 'is' : 'are'} not shown in the preview or in emails.`;
  }

  licenceLinks(templateId) {
    const u = this.utils;
    const pro = this.config.licence || {};
    const link = (url, label, extra) => url ? `<a class="pro-notice-link${extra}" href="${u.escapeAttr(url)}" target="_blank" rel="noopener">${label}</a>` : '';
    if (pro.state === 'active') {
      return `<span class="locked-links">${link(pro.editUrl && templateId ? pro.editUrl + '&template_id=' + templateId : '', 'Edit in Pro', '')}</span>`;
    }
    return `<span class="locked-links">${link(pro.url, 'Activate licence', '')}${link(this.config.upgradeUrl, this.licenceText().buy, pro.url ? ' is-secondary' : '')}</span>`;
  }

  labelFor(type) {
    const m = {
      header: 'Header', heading: 'Heading', text: 'Text', image: 'Image', button: 'Button', divider: 'Divider', spacer: 'Spacer', social: 'Social',
      section: 'Section', footer: 'Footer', html: 'HTML', woo: 'WooCommerce',
      video: 'Video', rating: 'Rating', testimonial: 'Quote', iconlist: 'Icon list', table: 'Table', signature: 'Signature', gallery: 'Gallery', progress: 'Progress',
      group: 'Group', brandlogo: 'Brand logo'
    };
    return m[type] || type;
  }

  wooLabel(subtype) {
    const m = { product: 'Product', order: 'Order', customer: 'Customer', coupon: 'Coupon', shipping: 'Shipping', payment: 'Payment', subscription: 'Subscription', store_address: 'Store address' };
    return m[subtype] || subtype;
  }

  gradientDefaults(from, to, angle) {
    return { enabled: false, from: from || '#111827', to: to || '#000000', angle: angle == null ? 180 : angle };
  }

  defaultProps(type, subtype) {
    const u = this.utils;
    const PLACEHOLDER_IMG = u.PLACEHOLDER_IMG;
    const base = { condition: { enabled: false, expr: '' } };
    let extra = {};
    switch (type) {
      case 'header': extra = { text: this.branding.brand_name, bg: this.branding.header_bg, color: this.branding.header_color, fontSize: 22, align: 'center', padY: 28, bgImage: '', bgPositionX: 50, bgPositionY: 50, overlay: 'rgba(0,0,0,0)', layout: 'text_only', logo: this.branding.brand_logo || PLACEHOLDER_IMG, logoHeight: 40, gradient: this.gradientDefaults(this.branding.header_bg, '#000000', 135) }; break;
      case 'brandlogo': extra = { src: this.branding.brand_logo || PLACEHOLDER_IMG, link: '', width: 40, align: 'center', padY: 16 }; break;
      case 'heading': extra = { text: 'A headline that gets opened', color: '#171B21', bg: 'transparent', fontSize: 26, align: 'left', bold: true, padY: 12, fontFamily: 'inherit', fontWeight: 0, letterSpacing: 0, textTransform: 'none' }; break;
      case 'text': extra = { text: 'Write your message here. Keep paragraphs short — most people skim email on their phones.', color: '#3A4048', bg: 'transparent', fontSize: 15, align: 'left', padY: 10, lineHeight: 1.6, fontFamily: 'inherit', fontWeight: 0, letterSpacing: 0, textTransform: 'none' }; break;
      case 'image': extra = { src: PLACEHOLDER_IMG, alt: 'Image', link: '', align: 'center', padY: 0, radius: 0, width: 100, fullBleed: false }; break;
      case 'button': extra = { text: 'Shop Now', link: 'https://example.com', bg: this.branding.button_bg, color: this.branding.button_color, align: 'center', radius: 6, padY: 20, fontSize: 15, borderWidth: 0, borderColor: this.branding.button_bg, fullWidth: false, uppercase: false, shadow: false }; break;
      case 'divider': extra = { color: '#E2E5EA', bg: 'transparent', thickness: 1, padY: 16 }; break;
      case 'spacer': extra = { height: 24 }; break;
      case 'html': extra = { code: '<p style="font-family:Arial,sans-serif;color:#3A4048;">Custom HTML block — write any raw markup here.</p>' }; break;
      case 'section': extra = { padY: 14, padX: 16, bg: 'transparent', gradient: this.gradientDefaults(), bgImage: '', bgPositionX: 50, bgPositionY: 50, marginY: 0, valign: 'top', stackOnMobile: false, columns: [{ width: 50, blocks: [] }, { width: 50, blocks: [] }] }; break;
      case 'group': extra = { bg: 'transparent', gradient: this.gradientDefaults(), bgImage: '', bgPositionX: 50, bgPositionY: 50, padX: 16, padY: 16, marginY: 0, widthMode: 'container', radius: 0, roundCorners: 'all', blocks: [] }; break;
      case 'rating': extra = { value: 5, max: 5, label: 'Rated 5 out of 5 by 200+ customers', color: '#E8A33D', bg: 'transparent', align: 'center', padY: 14, fontSize: 24 }; break;
      case 'iconlist': extra = {
        items: [
          { id: u.uid('ic'), icon: '✅', text: 'Free shipping on all orders' },
          { id: u.uid('ic'), icon: '✅', text: '30-day money-back guarantee' },
          { id: u.uid('ic'), icon: '✅', text: '24/7 customer support' }
        ], color: '#3A4048', bg: 'transparent', fontSize: 14, fontWeight: 0, padY: 14
      }; break;
      case 'gallery': extra = { images: [PLACEHOLDER_IMG, PLACEHOLDER_IMG, PLACEHOLDER_IMG], columns: 3, bg: 'transparent', padY: 14, radius: 6, gap: 8 }; break;
      case 'progress': extra = { label: 'Loyalty points', percent: 65, color: '#0E7C66', bg: 'transparent', track: '#E2E5EA', padY: 14 }; break;
      case 'footer': extra = { layout: 'none', logo: this.branding.brand_logo || '', logoHeight: 32, brandName: this.branding.brand_name, text: this.branding.footer_text, unsub: this.branding.unsub_text, unsubUrl: this.branding.unsub_url, color: this.branding.footer_color, bg: this.branding.footer_bg, bgImage: '', bgPositionX: 50, bgPositionY: 50, fontSize: 12, padY: 24 }; break;
      case 'woo': extra = this.wooDefaults(subtype); break;
      default: extra = {};
    }
    return Object.assign(base, extra);
  }

  wooDefaults(subtype) {
    const st = this.wcStore;
    switch (subtype) {
      case 'product': return { subtype, source: 'dynamic', productId: 0, image: '{{product.image}}', name: '{{product.name}}', price: '{{product.price}}', description: '{{product.short_description}}', buttonText: 'View product', link: '{{product.url}}', accent: '' };
      case 'order': return { subtype, title: 'Order summary', number: '{{order.number}}', date: '{{order.date}}', items: '{{order.items_html}}', subtotal: '{{order.subtotal}}', shipping: '{{order.shipping_total}}', discount: '{{order.discount_total}}', tax: '{{order.tax_total}}', total: '{{order.total}}', accent: '' };
      case 'customer': return { subtype, title: 'Customer details', name: '{{customer.first_name}} {{customer.last_name}}', email: '{{customer.email}}', phone: '{{customer.phone}}', address: '{{customer.address}}', accent: '' };
      case 'coupon': return { subtype, source: 'dynamic', couponId: 0, title: '', code: '{{coupon.code}}', amount: '{{coupon.amount}}', expiry: '{{coupon.expiry}}', note: 'Use this code at checkout', accent: '' };
      case 'shipping': return { subtype, title: 'Shipping', method: '{{shipping.method}}', address: '{{shipping.address}}', tracking: '{{shipping.tracking_url}}', accent: '' };
      case 'payment': return { subtype, title: 'Payment', method: '{{payment.method}}', last4: '{{payment.last4}}', accent: '' };
      case 'store_address': return st
        ? { subtype, source: 'woocommerce', title: 'Contact us', name: st.name || '{{store.name}}', address: st.address || '{{store.address}}', phone: st.phone || '{{store.phone}}', email: st.email || '{{store.email}}', accent: '' }
        : { subtype, source: 'dynamic', title: 'Contact us', name: '{{store.name}}', address: '{{store.address}}', phone: '{{store.phone}}', email: '{{store.email}}', accent: '' };
      default: return { subtype: subtype || 'product' };
    }
  }

  newBlock(type, subtype) {
    return { id: this.utils.uid(), type, props: this.defaultProps(type, subtype) };
  }

  starterTemplate() {
    return [];
  }

}
