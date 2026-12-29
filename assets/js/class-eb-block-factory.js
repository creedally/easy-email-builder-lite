import { __, _n, sprintf, esc } from './eb-i18n.js';

export default class EBBlockFactory {
  constructor(utils, config) {
    this.utils = utils;
    this.config = config || {};

    this.LIB_CONTENT = [
      ['heading', __('Heading', 'easy-email-builder-lite')], ['text', __('Text', 'easy-email-builder-lite')], ['image', __('Image', 'easy-email-builder-lite')], ['button', __('Button', 'easy-email-builder-lite')], ['social', __('Social', 'easy-email-builder-lite')], ['divider', __('Divider', 'easy-email-builder-lite')], ['html', 'HTML'],
      ['video', __('Video', 'easy-email-builder-lite')], ['rating', __('Rating', 'easy-email-builder-lite')], ['testimonial', __('Quote', 'easy-email-builder-lite')], ['iconlist', __('Icon list', 'easy-email-builder-lite')], ['table', __('Table', 'easy-email-builder-lite')], ['signature', __('Signature', 'easy-email-builder-lite')], ['gallery', __('Gallery', 'easy-email-builder-lite')], ['progress', __('Progress', 'easy-email-builder-lite')]
    ];
    this.LIB_STRUCTURE = [['header', __('Header', 'easy-email-builder-lite')], ['brandlogo', __('Brand logo', 'easy-email-builder-lite')], ['section', __('Section', 'easy-email-builder-lite')], ['group', __('Group', 'easy-email-builder-lite')], ['spacer', __('Spacer', 'easy-email-builder-lite')], ['footer', __('Footer', 'easy-email-builder-lite')]];
    this.LIB_WOO = [['product', __('Product', 'easy-email-builder-lite')], ['order', __('Order', 'easy-email-builder-lite')], ['customer', __('Customer', 'easy-email-builder-lite')], ['coupon', __('Coupon', 'easy-email-builder-lite')], ['shipping', __('Shipping', 'easy-email-builder-lite')], ['payment', __('Payment', 'easy-email-builder-lite')], ['subscription', __('Subscription', 'easy-email-builder-lite')], ['store_address', __('Store address', 'easy-email-builder-lite')]];

    // Shown in the builder as a preview of the separate Pro plugin. They cannot be added here.
    this.PRO_BLOCKS = new Set(['social', 'video', 'signature', 'testimonial', 'table', 'woo:subscription']);

    this.branding = Object.assign({
      brand_name: __('Your Brand', 'easy-email-builder-lite'),
      brand_logo: '',
      header_bg: '#0E7C66',
      header_color: '#FFFFFF',
      button_bg: '#0E7C66',
      button_color: '#FFFFFF',
      footer_bg: '#F7F8F9',
      footer_color: '#9AA1AC',
      footer_text: '',
      unsub_text: '',
      unsub_url: ''
    }, this.config.branding || {});
    this.wcStore = (this.config.wc && this.config.wc.active && this.config.wc.store) ? this.config.wc.store : null;
  }

  isProType(type) {
    return this.PRO_BLOCKS.has(type);
  }

  // Whether a block already in the email belongs to the separate Pro plugin.
  isProBlock(b) {
    return this.PRO_BLOCKS.has(b.type === 'woo' ? 'woo:' + b.props.subtype : b.type);
  }

  // Copy of a block list without Pro blocks. Used for output.
  withoutProBlocks(list) {
    return (list || []).filter(b => !this.isProBlock(b)).map(b => {
      const props = Object.assign({}, b.props);
      if (Array.isArray(props.blocks)) props.blocks = this.withoutProBlocks(props.blocks);
      if (Array.isArray(props.columns)) props.columns = props.columns.map(c => Object.assign({}, c, { blocks: this.withoutProBlocks(c.blocks) }));
      return Object.assign({}, b, { props });
    });
  }

  isProActive() {
    return !!(this.config.pro && this.config.pro.active);
  }

  proNoteText() {
    return this.isProActive()
      ? __('This block was made with Easy Email Builder Pro. You can edit it there. It is included in your emails, but it is not shown in this preview.', 'easy-email-builder-lite')
      : __('This block was made with Easy Email Builder Pro. You can edit it there. It stays saved in this template, but it is not included in emails sent by this plugin.', 'easy-email-builder-lite');
  }

  proSummaryText(n) {
    const count = sprintf(
      /* translators: %d: number of blocks. */
      _n('%d block in this template was made with Easy Email Builder Pro.', '%d blocks in this template were made with Easy Email Builder Pro.', n, 'easy-email-builder-lite'),
      n
    );
    const note = this.isProActive()
      ? __('Pro blocks are included in your emails, but not shown in this preview.', 'easy-email-builder-lite')
      : __('Pro blocks stay saved in this template, but are not included in emails sent by this plugin.', 'easy-email-builder-lite');
    return `<strong>${esc(count)}</strong> ${esc(note)}`;
  }

  // Link to the same template in Pro when that plugin is active on this site, otherwise to the Pro website.
  proLink(templateId) {
    const link = (url, label) => url ? `<span class="pro-item-links"><a class="pro-notice-link" href="${this.utils.escapeAttr(url)}" target="_blank" rel="noopener">${esc(label)}</a></span>` : '';
    if (this.isProActive()) {
      return link(this.config.pro.editUrl && templateId ? this.config.pro.editUrl + '&template_id=' + templateId : '', __('Edit in Pro', 'easy-email-builder-lite'));
    }
    return link(this.config.upgradeUrl, __('Upgrade to Pro', 'easy-email-builder-lite'));
  }

  labelFor(type) {
    const m = {
      header: __('Header', 'easy-email-builder-lite'), heading: __('Heading', 'easy-email-builder-lite'), text: __('Text', 'easy-email-builder-lite'), image: __('Image', 'easy-email-builder-lite'), button: __('Button', 'easy-email-builder-lite'), divider: __('Divider', 'easy-email-builder-lite'), spacer: __('Spacer', 'easy-email-builder-lite'), social: __('Social', 'easy-email-builder-lite'),
      section: __('Section', 'easy-email-builder-lite'), footer: __('Footer', 'easy-email-builder-lite'), html: 'HTML', woo: __('WooCommerce', 'easy-email-builder-lite'),
      video: __('Video', 'easy-email-builder-lite'), rating: __('Rating', 'easy-email-builder-lite'), testimonial: __('Quote', 'easy-email-builder-lite'), iconlist: __('Icon list', 'easy-email-builder-lite'), table: __('Table', 'easy-email-builder-lite'), signature: __('Signature', 'easy-email-builder-lite'), gallery: __('Gallery', 'easy-email-builder-lite'), progress: __('Progress', 'easy-email-builder-lite'),
      group: __('Group', 'easy-email-builder-lite'), brandlogo: __('Brand logo', 'easy-email-builder-lite')
    };
    return m[type] || type;
  }

  wooLabel(subtype) {
    const m = { product: __('Product', 'easy-email-builder-lite'), order: __('Order', 'easy-email-builder-lite'), customer: __('Customer', 'easy-email-builder-lite'), coupon: __('Coupon', 'easy-email-builder-lite'), shipping: __('Shipping', 'easy-email-builder-lite'), payment: __('Payment', 'easy-email-builder-lite'), subscription: __('Subscription', 'easy-email-builder-lite'), store_address: __('Store address', 'easy-email-builder-lite') };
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
      case 'heading': extra = { text: __('A headline that gets opened', 'easy-email-builder-lite'), color: '#171B21', bg: 'transparent', fontSize: 26, align: 'left', bold: true, padY: 12, fontFamily: 'inherit', fontWeight: 0, letterSpacing: 0, textTransform: 'none' }; break;
      case 'text': extra = { text: __('Write your message here. Keep paragraphs short — most people skim email on their phones.', 'easy-email-builder-lite'), color: '#3A4048', bg: 'transparent', fontSize: 15, align: 'left', padY: 10, lineHeight: 1.6, fontFamily: 'inherit', fontWeight: 0, letterSpacing: 0, textTransform: 'none' }; break;
      case 'image': extra = { src: PLACEHOLDER_IMG, alt: __('Image', 'easy-email-builder-lite'), link: '', align: 'center', padY: 0, radius: 0, width: 100, fullBleed: false }; break;
      case 'button': extra = { text: __('Shop Now', 'easy-email-builder-lite'), link: 'https://example.com', bg: this.branding.button_bg, color: this.branding.button_color, align: 'center', radius: 6, padY: 20, fontSize: 15, borderWidth: 0, borderColor: this.branding.button_bg, fullWidth: false, uppercase: false, shadow: false }; break;
      case 'divider': extra = { color: '#E2E5EA', bg: 'transparent', thickness: 1, padY: 16 }; break;
      case 'spacer': extra = { height: 24 }; break;
      case 'html': extra = { code: `<p style="font-family:Arial,sans-serif;color:#3A4048;">${esc(__('Custom HTML block — write any raw markup here.', 'easy-email-builder-lite'))}</p>` }; break;
      case 'section': extra = { padY: 14, padX: 16, bg: 'transparent', gradient: this.gradientDefaults(), bgImage: '', bgPositionX: 50, bgPositionY: 50, marginY: 0, valign: 'top', stackOnMobile: false, columns: [{ width: 50, blocks: [] }, { width: 50, blocks: [] }] }; break;
      case 'group': extra = { bg: 'transparent', gradient: this.gradientDefaults(), bgImage: '', bgPositionX: 50, bgPositionY: 50, padX: 16, padY: 16, marginY: 0, widthMode: 'container', radius: 0, roundCorners: 'all', blocks: [] }; break;
      case 'rating': extra = { value: 5, max: 5, label: __('Rated 5 out of 5 by 200+ customers', 'easy-email-builder-lite'), color: '#E8A33D', bg: 'transparent', align: 'center', padY: 14, fontSize: 24 }; break;
      case 'iconlist': extra = {
        items: [
          { id: u.uid('ic'), icon: '✅', text: __('Free shipping on all orders', 'easy-email-builder-lite') },
          { id: u.uid('ic'), icon: '✅', text: __('30-day money-back guarantee', 'easy-email-builder-lite') },
          { id: u.uid('ic'), icon: '✅', text: __('24/7 customer support', 'easy-email-builder-lite') }
        ], color: '#3A4048', bg: 'transparent', fontSize: 14, fontWeight: 0, padY: 14
      }; break;
      case 'gallery': extra = { images: [PLACEHOLDER_IMG, PLACEHOLDER_IMG, PLACEHOLDER_IMG], columns: 3, bg: 'transparent', padY: 14, radius: 6, gap: 8 }; break;
      case 'progress': extra = { label: __('Loyalty points', 'easy-email-builder-lite'), percent: 65, color: '#0E7C66', bg: 'transparent', track: '#E2E5EA', padY: 14 }; break;
      case 'footer': extra = { layout: 'none', logo: this.branding.brand_logo || '', logoHeight: 32, brandName: this.branding.brand_name, text: this.branding.footer_text, unsub: this.branding.unsub_text, unsubUrl: this.branding.unsub_url, color: this.branding.footer_color, bg: this.branding.footer_bg, bgImage: '', bgPositionX: 50, bgPositionY: 50, fontSize: 12, padY: 24 }; break;
      case 'woo': extra = this.wooDefaults(subtype); break;
      default: extra = {};
    }
    return Object.assign(base, extra);
  }

  wooDefaults(subtype) {
    const st = this.wcStore;
    switch (subtype) {
      case 'product': return { subtype, source: 'dynamic', productId: 0, image: '{{product.image}}', name: '{{product.name}}', price: '{{product.price}}', description: '{{product.short_description}}', buttonText: __('View product', 'easy-email-builder-lite'), link: '{{product.url}}', accent: '' };
      case 'order': return { subtype, title: __('Order summary', 'easy-email-builder-lite'), number: '{{order.number}}', date: '{{order.date}}', items: '{{order.items_html}}', subtotal: '{{order.subtotal}}', shipping: '{{order.shipping_total}}', discount: '{{order.discount_total}}', tax: '{{order.tax_total}}', total: '{{order.total}}', accent: '' };
      case 'customer': return { subtype, title: __('Customer details', 'easy-email-builder-lite'), name: '{{customer.first_name}} {{customer.last_name}}', email: '{{customer.email}}', phone: '{{customer.phone}}', address: '{{customer.address}}', accent: '' };
      case 'coupon': return { subtype, source: 'dynamic', couponId: 0, title: '', code: '{{coupon.code}}', amount: '{{coupon.amount}}', expiry: '{{coupon.expiry}}', note: __('Use this code at checkout', 'easy-email-builder-lite'), accent: '' };
      case 'shipping': return { subtype, title: __('Shipping', 'easy-email-builder-lite'), method: '{{shipping.method}}', address: '{{shipping.address}}', tracking: '{{shipping.tracking_url}}', accent: '' };
      case 'payment': return { subtype, title: __('Payment', 'easy-email-builder-lite'), method: '{{payment.method}}', last4: '{{payment.last4}}', accent: '' };
      case 'store_address': return st
        ? { subtype, source: 'woocommerce', title: __('Contact us', 'easy-email-builder-lite'), name: st.name || '{{store.name}}', address: st.address || '{{store.address}}', phone: st.phone || '{{store.phone}}', email: st.email || '{{store.email}}', accent: '' }
        : { subtype, source: 'dynamic', title: __('Contact us', 'easy-email-builder-lite'), name: '{{store.name}}', address: '{{store.address}}', phone: '{{store.phone}}', email: '{{store.email}}', accent: '' };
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
