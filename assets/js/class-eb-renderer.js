import { __, sprintf, esc } from './eb-i18n.js';

export default class EBRenderer {
  constructor(state, factory, utils, canvasEl) {
    this.state = state;
    this.factory = factory;
    this.utils = utils;
    this.canvasEl = canvasEl;
  }

  isMobileView() {
    const shell = document.getElementById('canvasShell');
    return !!(shell && shell.classList.contains('mobile'));
  }

  eff(b) {
    if (!this.isMobileView() || !b.props.mobile) return b;
    return Object.assign({}, b, { props: Object.assign({}, b.props, b.props.mobile) });
  }

  bgCss(p, dflt) {
    const u = this.utils;
    const img = u.safeUrl(p.bgImage, { allowMergeTag: true });
    const g = p.gradient;
    if (img) {
      const base = (g && g.enabled) ? u.safeColor(g.from) : (p.bg && p.bg !== 'transparent' ? u.safeColor(p.bg) : 'transparent');
      const pos = u.bgPos(p);
      return {
        attr: base === 'transparent' ? '' : base,
        image: img,
        css: `background-color:${base};background-image:url('${u.cssUrl(img)}');background-position:${pos.x}% ${pos.y}%;background-repeat:no-repeat;background-size:cover;`
      };
    }
    if (g && g.enabled) {
      return { attr: g.from, image: '', css: `background-color:${g.from};background-image:linear-gradient(${g.angle == null ? 180 : g.angle}deg,${g.from} 0%,${g.to} 100%);` };
    }
    const bg = p.bg || dflt || 'transparent';
    if (bg === 'transparent') return { attr: '', image: '', css: '' };
    return { attr: bg, image: '', css: `background:${bg};` };
  }

  cornerCss(p) {
    const r = parseInt(p.radius, 10) || 0;
    if (!r) return '';
    if (p.roundCorners === 'bottom') return `border-radius:0 0 ${r}px ${r}px;`;
    if (p.roundCorners === 'top') return `border-radius:${r}px ${r}px 0 0;`;
    return `border-radius:${r}px;`;
  }

  fontWeightOf(p, fallback) {
    const weight = parseInt(p.fontWeight, 10);
    return weight > 0 ? weight : (p.bold ? 800 : (fallback || 600));
  }

  plainBgCss(p) {
    return p.bg && p.bg !== 'transparent' ? `background:${this.utils.safeColor(p.bg)};` : '';
  }

  accentOf(p) {
    return p.accent || (this.factory.branding && this.factory.branding.button_bg) || '#0E7C66';
  }

  canvasImg(value, fallback) {
    return (!value || /\{\{/.test(value)) ? (fallback || this.utils.PLACEHOLDER_IMG) : value;
  }

  sanitizeState() {
    const u = this.utils;
    const design = this.state.design;
    const fonts = [
      'Arial, Helvetica, sans-serif',
      "Georgia, 'Times New Roman', serif",
      "'Trebuchet MS', Tahoma, sans-serif",
      'Verdana, Geneva, sans-serif',
      'Tahoma, Geneva, sans-serif'
    ];
    const colorKeys = ['bg', 'color', 'borderColor', 'track', 'overlay', 'accent', 'from', 'to'];
    const richKeys = ['text', 'unsub', 'caption', 'label', 'quote', 'name', 'role', 'title', 'company', 'phone', 'email', 'price', 'description', 'buttonText', 'amount', 'code', 'note', 'expiry', 'address', 'number', 'date', 'subtotal', 'shipping', 'discount', 'tax', 'total', 'method', 'last4', 'plan', 'next', 'status'];
    const urlKeys = ['src', 'link', 'bgImage', 'logo', 'thumb', 'photo', 'image', 'image1', 'image2', 'image3', 'unsubUrl', 'tracking'];
    const numberRanges = {
      angle: [0, 360], borderWidth: [0, 12], fontSize: [8, 96], fontWeight: [0, 900], height: [0, 500],
      letterSpacing: [-10, 30], lineHeight: [0.8, 3], logoHeight: [1, 200], marginY: [0, 100], max: [1, 10],
      padX: [0, 100], padY: [0, 100], percent: [0, 100], radius: [0, 80], thickness: [1, 12], value: [0, 10]
    };

    design.width = u.safeNumber(design.width, 320, 700, 600);
    design.bg = u.safeColor(design.bg, '#F0F2F5');
    design.font = fonts.includes(design.font) ? design.font : fonts[0];

    const walk = (blocks) => (blocks || []).forEach((block) => {
      if (!block || typeof block !== 'object' || !block.props || typeof block.props !== 'object') return;
      block.id = String(block.id || '').replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 64);
      const props = block.props;
      colorKeys.forEach((key) => {
        if (!Object.prototype.hasOwnProperty.call(props, key)) return;
        // A blank accent means "use the brand colour"; turning it into black would hide that choice.
        props[key] = key === 'accent' && !String(props[key] || '').trim() ? '' : u.safeColor(props[key]);
      });
      urlKeys.forEach((key) => {
        if (!Object.prototype.hasOwnProperty.call(props, key)) return;
        props[key] = u.safeUrl(props[key], { allowMergeTag: true, allowResetLink: ['link', 'unsubUrl', 'tracking'].includes(key) });
      });
      richKeys.forEach((key) => {
        if (!Object.prototype.hasOwnProperty.call(props, key)) return;
        props[key] = u.sanitizeRich(props[key] == null ? '' : String(props[key]));
      });
      if (block.type === 'iconlist' && !Array.isArray(props.items)) {
        props.items = u.iconListItems(props);
        if (!props.items.length) {
          props.items = [
            { id: u.uid('ic'), icon: '✅', text: __('Free shipping on all orders', 'easy-email-builder-lite') },
            { id: u.uid('ic'), icon: '✅', text: __('30-day money-back guarantee', 'easy-email-builder-lite') },
            { id: u.uid('ic'), icon: '✅', text: __('24/7 customer support', 'easy-email-builder-lite') }
          ];
        }
      }
      Object.entries(numberRanges).forEach(([key, range]) => {
        if (Object.prototype.hasOwnProperty.call(props, key)) props[key] = u.safeNumber(props[key], range[0], range[1], range[0]);
      });
      if (Object.prototype.hasOwnProperty.call(props, 'width')) {
        const range = block.type === 'image' ? [10, 100] : [1, 1200];
        props.width = u.safeNumber(props.width, range[0], range[1], range[1]);
      }
      ['padding', 'margin'].forEach((k) => {
        if (props[k] && typeof props[k] === 'object') {
          ['top', 'right', 'bottom', 'left'].forEach((s) => { props[k][s] = u.safeNumber(props[k][s], 0, 200, 0); });
        } else if (props[k] !== undefined) {
          delete props[k];
        }
      });
      if (props.alt) props.alt = String(props.alt).replace(/\{\{\s*user\.reset_password_link\s*(?:\|[^{}]*)?\}\}/ig, '');
      if (props.fontFamily && props.fontFamily !== 'inherit' && !fonts.includes(props.fontFamily)) props.fontFamily = 'inherit';
      if (props.align && !['left', 'center', 'right'].includes(props.align)) props.align = 'left';
      if (props.textTransform && !['none', 'uppercase', 'capitalize', 'lowercase'].includes(props.textTransform)) props.textTransform = 'none';
      if (props.gradient && typeof props.gradient === 'object') {
        props.gradient.from = u.safeColor(props.gradient.from, '#111827');
        props.gradient.to = u.safeColor(props.gradient.to, '#000000');
        props.gradient.angle = u.safeNumber(props.gradient.angle, 0, 360, 180);
        props.gradient.enabled = !!props.gradient.enabled;
      }
      if (Array.isArray(props.columns)) {
        props.columns = props.columns.slice(0, 4);
        props.columns.forEach((column) => {
          column.width = u.safeNumber(column.width, 1, 100, 50);
          walk(column.blocks);
        });
      }
      if (Array.isArray(props.blocks)) walk(props.blocks);
      if (block.type === 'woo' && typeof props.items === 'string') props.items = u.sanitizeRich(props.items);
      if (Array.isArray(props.items)) props.items.forEach((item) => {
        if (!item || typeof item !== 'object') return;
        if (item.id !== undefined) item.id = String(item.id || '').replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 64);
        if (item.label) item.label = String(item.label).replace(/\{\{\s*user\.reset_password_link\s*(?:\|[^{}]*)?\}\}/ig, '');
        if (typeof item.text === 'string') item.text = u.sanitizeRich(item.text);
        if (item.url) item.url = u.safeUrl(item.url, { allowMergeTag: true, allowResetLink: true });
        if (item.link) item.link = u.safeUrl(item.link, { allowMergeTag: true, allowResetLink: true });
        if (item.icon !== undefined) {
          const icon = String(item.icon || '').trim();
          item.icon = /^(https?:|data:image\/|\/\/|\{\{)/i.test(icon)
            ? u.safeUrl(icon, { allowMergeTag: true })
            : icon.replace(/[<>"'`]/g, '').slice(0, 32);
        }
      });
      if (block.type === 'html') props.code = u.sanitizeHtml(props.code);
            if (props.mobile && typeof props.mobile === 'object' && !Array.isArray(props.mobile)) {
        walk([{ id: 'm', type: block.type, props: props.mobile }]);
      } else if (props.mobile !== undefined) {
        delete props.mobile;
      }
    });

    walk(this.state.blocks);
  }

  renderCanvas() {
    this.sanitizeState();
    const { blocks } = this.state;
    if (blocks.length === 0) {
      this.canvasEl.innerHTML = `<div class="empty-canvas"><div class="big">${esc(__('This email is empty', 'easy-email-builder-lite'))}</div><div class="small">${esc(__('Drag a block from the left panel to get started', 'easy-email-builder-lite'))}</div></div>`;
      return;
    }
    this.canvasEl.innerHTML = blocks.map(b => this.renderBlockWrapper(b)).join('');
  }

  renderBlockWrapper(b0) {
    const u = this.utils, f = this.factory;
    const b = this.eff(b0);
    const hasCond = b.props.condition?.enabled;
    const isPro = f.isProBlock(b);
    const loc = this.state.locate(b.id);
    const first = !loc || loc.index === 0;
    const last = !loc || loc.index === loc.list.length - 1;
    const marginStyle = b.props.margin
      ? ` style="display:flow-root;${u.boxCss('margin', u.getSpacing(b.type, b.props).margin)}"`
      : '';
    return `<div class="block ${this.state.selectedId === b.id ? 'selected' : ''} ${hasCond ? 'has-condition' : ''}" data-id="${b.id}" draggable="true"${marginStyle}>
        <div class="block-label ${b.type === 'woo' ? 'woo-label' : ''}">${b.type === 'woo' ? f.wooLabel(b.props.subtype) : f.labelFor(b.type)}${hasCond ? `<span class="badge-mini">${esc(__('IF', 'easy-email-builder-lite'))}</span>` : ''}</div>
        <div class="block-toolbar">
          <button type="button" data-move="-1" title="${esc(__('Move up', 'easy-email-builder-lite'))}" aria-label="${esc(__('Move up', 'easy-email-builder-lite'))}"${first ? ' disabled' : ''}>${u.icon('up')}</button>
          <button type="button" data-move="1" title="${esc(__('Move down', 'easy-email-builder-lite'))}" aria-label="${esc(__('Move down', 'easy-email-builder-lite'))}"${last ? ' disabled' : ''}>${u.icon('down')}</button>
          ${isPro ? '' : `<button class="dup-btn" title="${esc(__('Duplicate', 'easy-email-builder-lite'))}">${u.icon('duplicate')}</button>`}
          <button class="del-btn danger" title="${esc(__('Delete', 'easy-email-builder-lite'))}">${u.icon('trash')}</button>
        </div>
        <div class="block-inner${isPro ? ' is-pro-item' : ''}">${this.spacedInner(b)}</div>
      </div>`;
  }

  // Shown in place of a block of the separate Pro plugin.
  proBlockHtml(b) {
    const u = this.utils;
    return `<div class="pro-item-block">
      <span class="pro-item-icon">${u.icon('lock')}</span>
      <span class="pro-item-copy"><strong>${esc(this.proBlockName(b))}</strong><small>${esc(__('Made with Easy Email Builder Pro.', 'easy-email-builder-lite'))}</small></span>
      <span class="pro-item-tag">PRO</span>
    </div>`;
  }

  // Full note for the settings panel.
  proPanelHtml(b) {
    const u = this.utils, f = this.factory;
    return `<div class="pro-item-panel">
      <span class="pro-item-icon">${u.icon('lock')}</span>
      <strong>${esc(this.proBlockName(b))}</strong>
      <p>${esc(f.proNoteText())}</p>
      ${f.proLink(this.state.currentTemplateId)}
    </div>`;
  }

  proBlockName(b) {
    return b.type === 'woo' ? this.factory.wooLabel(b.props.subtype) : this.factory.labelFor(b.type);
  }

  spacedInner(b) {
    if (this.factory.isProBlock(b)) return this.proBlockHtml(b);
    const u = this.utils;
    let html = this.blockInnerHTML(b);
    if (!html || b.type === 'section' || b.type === 'group') return html;
    if (b.props.padding && b.type !== 'spacer' && !(b.type === 'woo' && /^\s*$/.test(html))) {
      const sp = u.getSpacing(b.type, b.props);
      html = html.replace(/padding:[^;"]*;/, u.boxCss('padding', sp.padding));
    }
    return html;
  }
  blockInnerHTML(b) {
    const u = this.utils;
    const p = b.props;
    const ff = (p.fontFamily && p.fontFamily !== 'inherit') ? `font-family:${p.fontFamily};` : '';
    const ls = p.letterSpacing ? `letter-spacing:${p.letterSpacing}px;` : '';
    const tt = p.textTransform && p.textTransform !== 'none' ? `text-transform:${p.textTransform};` : '';
    switch (b.type) {
      case 'header': {
        const bgc = this.bgCss(p, '#0E7C66');
        const bgUrl = u.safeUrl(p.bgImage, { allowMergeTag: true });
        const hpos = u.bgPos(p);
        const bgStyle = bgUrl ? `background-color:${u.safeColor(p.bg)};background-image:url('${u.cssUrl(bgUrl)}');background-position:${hpos.x}% ${hpos.y}%;background-repeat:no-repeat;background-size:cover;` : (bgc.css || `background: ${u.safeColor(p.bg)};`);
        const logoImg = `<img src="${u.escapeAttr(this.brandLogoUrl(p) || u.PLACEHOLDER_IMG)}" alt="" style="height:${p.logoHeight}px;width:auto;vertical-align:middle;" ${u.onerr()}>`;
        const textSpan = `<span class="editable" data-field="text" data-fallback="brand_name" style="vertical-align:middle;">${u.rich(this.ownOrBrandText(p.text, 'brand_name'))}</span>`;
        const content = this.logoName(p.layout || 'text_only', logoImg, textSpan, '<span style="display:inline-block;width:10px;"></span>');
        return `<div style="${bgStyle}color:${p.color};font-size:${p.fontSize}px;font-weight:700;text-align:${p.align};padding:${p.padY}px 24px;letter-spacing:.2px;">
          ${content}
        </div>`;
      }
      case 'brandlogo': {
        const img = `<img src="${u.escapeAttr(p.src)}" alt="${esc(__('Logo', 'easy-email-builder-lite'))}" style="height:${p.width}px;width:auto;border-radius:4px;" ${u.onerr()}>`;
        return `<div style="padding:${p.padY}px 24px;text-align:${p.align};">${img}</div>`;
      }
      case 'heading':
        return `<div style="padding:${p.padY}px 24px 0;${this.plainBgCss(p)}">
          <div class="editable" data-field="text" style="color:${p.color};font-size:${p.fontSize}px;font-weight:${this.fontWeightOf(p)};text-align:${p.align};line-height:1.3;${ff}${ls}${tt}">${u.rich(p.text)}</div>
        </div>`;
      case 'text':
        return `<div style="padding:${p.padY}px 24px;${this.plainBgCss(p)}">
          <div class="editable" data-field="text" style="color:${p.color};font-size:${p.fontSize}px;font-weight:${this.fontWeightOf(p, 400)};text-align:${p.align};line-height:${p.lineHeight};${ff}${ls}${tt}">${u.richMd(p.text)}</div>
        </div>`;
      case 'image':
        return `<div style="padding:${p.padY}px ${p.fullBleed ? 0 : 24}px;text-align:${p.align};line-height:0;">
          <img src="${u.escapeAttr(p.src)}" alt="${u.escapeAttr(p.alt)}" style="width:${p.width || 100}%;max-width:100%;border-radius:${p.radius}px;display:inline-block;" ${u.onerr()}>
        </div>`;
      case 'button': {
        const border = p.borderWidth ? `border:${p.borderWidth}px solid ${p.borderColor};` : '';
        const shadow = p.shadow ? `box-shadow:0 4px 10px rgba(0,0,0,.18);` : '';
        const w = p.fullWidth ? 'display:block;width:100%;' : 'display:inline-block;';
        return `<div style="padding:${p.padY}px 24px;text-align:${p.align};">
          <span style="${w}background:${p.bg};color:${p.color};font-size:${p.fontSize}px;font-weight:700;padding:12px 26px;border-radius:${p.radius}px;text-align:center;${border}${shadow}${p.uppercase ? 'text-transform:uppercase;' : ''}">
            <span class="editable" data-field="text" style="color:${p.color};">${u.rich(p.text)}</span>
          </span>
        </div>`;
      }
      case 'divider':
        return `<div style="padding:${p.padY}px 24px;${this.plainBgCss(p)};"><div style="border-top:${p.thickness}px solid ${p.color};"></div></div>`;
      case 'spacer':
        return `<div style="height:${p.height}px;"></div>`;
      case 'html':
        return `<div style="padding:10px 24px;">${u.sanitizeHtml(p.code)}</div>`;
      case 'section':
        return this.sectionHtml(b);
      case 'group':
        return this.groupHtml(b);
      case 'footer': {
        const fbgStyle = this.bgCss(p, '#F7F8F9').css;
        const fLogo = `<img src="${u.escapeAttr(this.brandLogoUrl(p) || u.PLACEHOLDER_IMG)}" alt="" style="height:${p.logoHeight || 32}px;width:auto;vertical-align:middle;" ${u.onerr()}>`;
        const fName = `<span class="editable" data-field="brandName" data-fallback="brand_name" style="vertical-align:middle;font-weight:700;">${u.rich(this.ownOrBrandText(p.brandName, 'brand_name'))}</span>`;
        const fBrand = this.logoName(p.layout || 'none', fLogo, fName);
        return `<div style="${fbgStyle}padding:${p.padY}px 24px;text-align:center;">
          ${fBrand ? `<div style="margin-bottom:12px;color:${p.color};font-size:${p.fontSize}px;">${fBrand}</div>` : ''}
          <div class="editable" data-field="text" data-fallback="footer_text" style="color:${p.color};font-size:${p.fontSize}px;line-height:1.6;">${u.rich(this.ownOrBrandText(p.text, 'footer_text'))}</div>
          ${this.hasFooterLink(p) ? `<div style="margin-top:6px;"><span class="editable" data-field="unsub" style="color:${p.color};font-size:${p.fontSize}px;text-decoration:underline;">${u.rich(p.unsub)}</span></div>` : ''}
        </div>`;
      }
      case 'woo':
        return this.wooCanvasHtml(b);
      case 'rating':
        return `<div style="padding:${p.padY}px 24px;${this.plainBgCss(p)}text-align:${p.align};">
          <div style="font-size:${p.fontSize}px;color:${p.color};letter-spacing:3px;">${u.starString(p.value, p.max)}</div>
          <div class="editable" data-field="label" style="margin-top:6px;font-size:13px;color:#6B7280;">${u.rich(p.label)}</div>
        </div>`;
      case 'iconlist':
        return `<div style="padding:${p.padY}px 24px;${this.plainBgCss(p)}">
          <div style="font-size:${p.fontSize}px;color:${p.color};line-height:1.5;">${this.iconListPreview(p)}</div>
        </div>`;
      case 'gallery': {
        const imgs = this.galleryImages(p);
        const cols = Math.max(1, Math.min(4, parseInt(p.columns,10) || Math.min(imgs.length,3) || 3));
        const gap = Math.max(0, p.gap == null ? 8 : parseInt(p.gap, 10) || 0);
        return `<div style="padding:${p.padY}px 24px;${this.plainBgCss(p)}"><div style="display:grid;grid-template-columns:repeat(${cols},1fr);gap:${gap}px;">${imgs.map(src => `<img src="${u.escapeAttr(src)}" style="width:100%;border-radius:${p.radius}px;object-fit:cover;display:block;" ${u.onerr()}>`).join('')}</div></div>`;
      }
      case 'progress':
        return `<div style="padding:${p.padY}px 24px;${this.plainBgCss(p)}">
          <div class="editable" data-field="label" style="font-size:13px;font-weight:600;color:#171B21;margin-bottom:6px;">${u.rich(p.label)}</div>
          <div style="background:${p.track};border-radius:20px;height:12px;overflow:hidden;"><div style="background:${p.color};width:${p.percent}%;height:12px;"></div></div>
          <div style="font-size:11.5px;color:#6B7280;margin-top:4px;">${p.percent}%</div>
        </div>`;
      default: return '';
    }
  }

  brandLogoUrl(p) {
    const own = String(p.logo || '');
    if (own && !this.utils.isPlaceholder(own)) return own;
    return (this.factory.branding && this.factory.branding.brand_logo) || '';
  }

  // The footer link is shown only when it has both a label and an address.
  hasFooterLink(p) {
    const url = String(p.unsubUrl || '').trim();
    return !!String(p.unsub || '').trim() && !!url && url !== '#';
  }

  ownOrBrandText(own, brandKey) {
    const plain = String(own || '').replace(/<[^>]*>|&nbsp;/g, ' ').trim();
    return plain ? own : ((this.factory.branding && this.factory.branding[brandKey]) || '');
  }

  logoName(layout, logo, name, gap = '&nbsp;&nbsp;') {
    if (layout === 'logo_only') return logo;
    if (layout === 'text_only') return name;
    if (layout === 'logo_text') return logo + (logo && name ? gap : '') + name;
    return '';
  }

  iconListExportRows(p, padding, width) {
    const u = this.utils;
    const color = p.color || '#3A4048';
    return u.iconListItems(p).map(it => {
      const text = it.link ? `<a href="${u.escapeAttr(it.link)}" style="color:${color};text-decoration:underline;">${u.rich(it.text || '')}</a>` : u.rich(it.text || '');
      const icon = it.icon.startsWith('lucide:') ? (u.listIconSvg(it.icon, 16, color) || '&#8226;') : u.escapeHtml(it.icon || '•');
      return `<tr><td valign="top" style="padding:${padding}px 8px ${padding}px 0;width:${width}px;line-height:1.4;">${icon}</td><td valign="top" style="padding:${padding}px 0;font-weight:${this.fontWeightOf(p, 400)};">${text}</td></tr>`;
    }).join('');
  }

  iconListPreview(p) {
    const u = this.utils;
    return u.iconListItems(p).map(it => {
      const text = it.link ? `<a href="${u.escapeAttr(it.link)}" style="color:inherit;text-decoration:underline;">${u.rich(it.text || '')}</a>` : `<span>${u.rich(it.text || '')}</span>`;
      return `<div style="display:flex;gap:8px;align-items:flex-start;margin-bottom:6px;"><span style="width:18px;flex:0 0 18px;line-height:1.4;display:inline-flex;justify-content:center;">${u.iconListItemHtml(it.icon || '•', 16, p.color || 'currentColor')}</span><span style="font-weight:${this.fontWeightOf(p, 400)};line-height:1.4;">${text}</span></div>`;
    }).join('');
  }



  sectionHtml(b) {
    const p = b.props;
    const u = this.utils;
    const colsHtml = p.columns.map((col, ci) => `
      <div class="section-col" data-secid="${b.id}" data-col="${ci}">
        <div class="section-col-head"><span>${esc(sprintf(
          /* translators: 1: column number. 2: column width in percent. */
          __('Column %1$d · %2$s%%', 'easy-email-builder-lite'), ci + 1, col.width))}</span></div>
        ${col.blocks.map((nb, ni) => this.nestedBlockHtml(b, ci, nb, ni, col.blocks.length)).join('')}
        <button class="add-nested-btn" data-addnested="${b.id}:${ci}">${esc(__('+ Add block', 'easy-email-builder-lite'))}</button>
      </div>`).join('');
    const bgStyle = this.bgCss(p).css;
    const sp = u.getSpacing('section', p);
    const pad = p.padding ? sp.padding : Object.assign({}, sp.padding, { bottom: 6 });
    const outer = p.margin ? '' : u.boxCss('margin', sp.margin);
    return `<div style="${outer}"><div class="section-block" style="${bgStyle}${u.boxCss('padding', pad)}border-radius:6px;"><div class="section-cols">${colsHtml}</div></div></div>`;
  }

  nestedBlockHtml(section, colIndex, nb0, ni, total) {
    const u = this.utils;
    const nb = this.eff(nb0);
    const selected = this.state.selectedId === nb.id;
    return `<div class="nested-block ${selected ? 'selected' : ''}" data-nested="${nb.id}">
      <div class="nested-block-inner">${this.factory.isProBlock(nb) ? this.proBlockHtml(nb) : u.wrapSpacing(nb.type, nb.props, this.miniRender(nb), true)}</div>
      <div class="nested-toolbar">
        <button data-nmove="up" ${ni === 0 ? 'disabled style="opacity:.3"' : ''} title="${esc(__('Move up', 'easy-email-builder-lite'))}">${u.icon('up')}</button>
        <button data-nmove="down" ${ni === total - 1 ? 'disabled style="opacity:.3"' : ''} title="${esc(__('Move down', 'easy-email-builder-lite'))}">${u.icon('down')}</button>
        ${this.factory.isProBlock(nb) ? '' : `<button data-ndup title="${esc(__('Duplicate', 'easy-email-builder-lite'))}">${u.icon('duplicate')}</button>`}
        <button data-ndel title="${esc(__('Delete', 'easy-email-builder-lite'))}">${u.icon('trash')}</button>
      </div>
    </div>`;
  }

  miniRender(nb) {
    const u = this.utils, f = this.factory;
    const p = nb.props;
    switch (nb.type) {
      case 'heading': return `<div style="font-weight:${this.fontWeightOf(p)};font-size:${Math.min(p.fontSize, 20)}px;line-height:1.25;color:${p.color};text-align:${p.align};${p.letterSpacing ? `letter-spacing:${p.letterSpacing}px;` : ''}${p.textTransform && p.textTransform !== 'none' ? `text-transform:${p.textTransform};` : ''}">${u.rich(p.text)}</div>`;
      case 'text': return `<div style="font-size:12.5px;color:${p.color};text-align:${p.align};">${u.richMd(p.text)}</div>`;
      case 'image': return `<img src="${u.escapeAttr(p.src)}" style="max-width:100%;border-radius:${p.radius}px;" ${u.onerr()}>`;
      case 'button': return `<div style="text-align:${p.align};"><span style="display:inline-block;background:${p.bg};color:${p.color};font-size:12px;font-weight:700;padding:7px 14px;border-radius:${p.radius}px;">${u.rich(p.text)}</span></div>`;
      case 'divider': return `<div style="border-top:${p.thickness}px solid ${p.color};"></div>`;
      case 'spacer': return `<div style="height:${Math.min(p.height, 20)}px;"></div>`;
      case 'html': return `<div style="font-size:11px;color:var(--ink-faint);">${u.escapeHtml(p.code.slice(0, 60))}…</div>`;
      case 'rating': return `<div style="font-size:14px;color:${p.color};letter-spacing:1px;">${u.starString(p.value, p.max)}</div><div style="font-size:10.5px;color:var(--ink-faint);">${u.rich(p.label)}</div>`;
      case 'iconlist': return `<div style="font-size:11px;line-height:1.6;">${this.iconListPreview(p)}</div>`;
      case 'gallery': return this.galleryPreviewHtml(p);
      case 'progress': return `<div style="font-size:11px;font-weight:600;margin-bottom:3px;">${u.rich(p.label)}</div><div style="background:${p.track};border-radius:20px;height:8px;overflow:hidden;"><div style="background:${p.color};width:${p.percent}%;height:8px;"></div></div>`;
      case 'woo': return this.wooMini(nb);
      default: return f.labelFor(nb.type);
    }
  }

    groupHtml(b) {
    const p = b.props;
    const u = this.utils;
    const bgStyle = this.bgCss(p).css;
    const isFull = p.widthMode === 'full';
    const radius = isFull ? 'border-radius:0;' : (this.cornerCss(p) || 'border-radius:6px;');
    const sp = u.getSpacing('group', p);
    const inner = p.blocks.map(nb => this.renderBlockWrapper(nb)).join('') || `<div class="group-empty">${esc(__('Drag blocks here', 'easy-email-builder-lite'))}</div>`;
    const outer = p.margin ? '' : u.boxCss('margin', sp.margin);
    return `<div style="${outer}">
      <div class="group-block" data-group-container="${b.id}" style="${bgStyle}${u.boxCss('padding', sp.padding)}${radius}">${inner}</div>
    </div>`;
  }

  wooRow(label, field, value, bold) {
    const u = this.utils;
    return `<div class="wc-row"><span class="wc-label">${esc(label)}</span><span class="editable wc-val${bold ? ' b' : ''}" data-field="${field}">${u.rich(value)}</span></div>`;
  }

  wooCard(p, defaultTitle, inner, extraCls) {
    const u = this.utils;
    const title = p.title !== undefined && p.title !== null ? p.title : defaultTitle;
    return `<div style="padding:14px 24px;"><div class="woo-card ${extraCls || ''}" style="--wc-accent:${this.accentOf(p)};">
      ${title ? `<div class="hd">${u.escapeHtml(u.stripTags(title))}</div>` : ''}<div class="wc-body">${inner}</div></div></div>`;
  }

  wooCanvasHtml(b) {
    const u = this.utils;
    const p = b.props;
    const has = (k) => p[k] !== undefined;
    switch (p.subtype) {
      case 'product': {
        const img = this.canvasImg(p.image, p.preview && p.preview.image);
        return `<div style="padding:14px 24px;"><div class="woo-card" style="--wc-accent:${this.accentOf(p)};"><div class="wc-body wc-product">
          <img src="${u.escapeAttr(img)}" style="width:110px;height:110px;object-fit:cover;border-radius:10px;flex:none;" ${u.onerr()}>
          <div style="min-width:0;">
            ${p.source === 'specific' && p.productId ? `<span class="wc-assigned">${esc(__('Assigned product', 'easy-email-builder-lite'))}</span>` : ''}
            <div class="editable" data-field="name" style="font-weight:800;font-size:16px;color:#111827;">${u.rich(p.name)}</div>
            <div class="editable" data-field="price" style="color:var(--wc-accent);font-weight:700;margin:5px 0;">${u.rich(p.price)}</div>
            <div class="editable" data-field="description" style="font-size:12.5px;color:#6B7280;line-height:1.5;">${u.rich(p.description)}</div>
            ${p.buttonText ? `<span class="wc-btn">${u.rich(p.buttonText)}</span>` : ''}
          </div></div></div></div>`;
      }
      case 'order':
        return this.wooCard(p, __('Order summary', 'easy-email-builder-lite'), `
          ${this.wooRow(__('Order number', 'easy-email-builder-lite'), 'number', p.number, true)}${this.wooRow(__('Date', 'easy-email-builder-lite'), 'date', p.date)}
          ${/^\{\{\s*order\.items_(table|html)\s*\}\}$/.test((p.items || '').trim())
            ? `<div class="wc-items-note editable" data-field="items">${u.rich(p.items)}<small>${esc(__('Styled item list — image, name, quantity and price for every product — is filled in when the email is sent.', 'easy-email-builder-lite'))}</small></div>`
            : this.wooRow(__('Items', 'easy-email-builder-lite'), 'items', p.items)}
          ${has('subtotal') ? this.wooRow(__('Subtotal', 'easy-email-builder-lite'), 'subtotal', p.subtotal) : ''}${has('shipping') ? this.wooRow(__('Shipping', 'easy-email-builder-lite'), 'shipping', p.shipping) : ''}
          ${has('discount') ? this.wooRow(__('Discount', 'easy-email-builder-lite'), 'discount', p.discount) : ''}${has('tax') ? this.wooRow(__('Tax', 'easy-email-builder-lite'), 'tax', p.tax) : ''}
          <div class="wc-row wc-total"><span class="wc-label">${esc(__('Total', 'easy-email-builder-lite'))}</span><span class="editable wc-val" data-field="total" style="color:var(--wc-accent);">${u.rich(p.total)}</span></div>`);
      case 'customer':
        return this.wooCard(p, __('Customer details', 'easy-email-builder-lite'), `
          <div class="editable" data-field="name" style="font-weight:700;font-size:14.5px;">${u.rich(p.name)}</div>
          <div class="editable" data-field="email" style="color:#6B7280;font-size:12.5px;">${u.rich(p.email)}</div>
          ${has('phone') ? `<div class="editable" data-field="phone" style="color:#6B7280;font-size:12.5px;">${u.rich(p.phone)}</div>` : ''}
          ${has('address') ? `<div class="editable" data-field="address" style="color:#374151;font-size:12.5px;margin-top:6px;">${u.rich(p.address)}</div>` : ''}`);
      case 'coupon':
        return this.wooCard(p, '', `<div style="text-align:center;">
          <div class="editable" data-field="amount" style="font-size:22px;font-weight:800;margin-bottom:10px;">${u.rich(p.amount)}</div>
          <div class="editable wc-code" data-field="code">${u.rich(p.code)}</div>
          <div class="editable" data-field="note" style="font-size:12.5px;color:#374151;margin-top:10px;">${u.rich(p.note)}</div>
          ${has('expiry') ? `<div class="editable" data-field="expiry" style="font-size:11.5px;color:#9CA3AF;margin-top:4px;">${u.rich(p.expiry)}</div>` : ''}</div>`, 'wc-coupon');
      case 'shipping':
        return this.wooCard(p, __('Shipping', 'easy-email-builder-lite'), `${this.wooRow(__('Method', 'easy-email-builder-lite'), 'method', p.method)}${this.wooRow(__('Address', 'easy-email-builder-lite'), 'address', p.address)}${this.wooRow(__('Tracking', 'easy-email-builder-lite'), 'tracking', p.tracking)}`);
      case 'payment':
        return this.wooCard(p, __('Payment', 'easy-email-builder-lite'), `${this.wooRow(__('Method', 'easy-email-builder-lite'), 'method', p.method)}${this.wooRow(__('Card ending', 'easy-email-builder-lite'), 'last4', p.last4)}`);
      case 'store_address':
        return this.wooCard(p, __('Contact us', 'easy-email-builder-lite'), `
          <div class="editable" data-field="name" style="font-weight:700;font-size:14.5px;">${u.rich(p.name)}</div>
          <div class="editable" data-field="address" style="margin-top:4px;color:#374151;font-size:12.5px;">${u.rich(p.address)}</div>
          <div style="margin-top:8px;color:#6B7280;font-size:12px;"><span class="editable" data-field="phone">${u.rich(p.phone)}</span> · <span class="editable" data-field="email">${u.rich(p.email)}</span></div>`);
      default: return '';
    }
  }

  galleryImages(p) {
    const u = this.utils;
    let imgs = Array.isArray(p.images) ? p.images.filter(Boolean).slice() : [];
    if (!imgs.length) imgs = [p.image1, p.image2, p.image3, p.image4].filter(v => typeof v === 'string' && v);
    if (!imgs.length) imgs = [u.PLACEHOLDER_IMG];
    return imgs;
  }

  galleryPreviewHtml(p) {
    const u = this.utils;
    const imgs = this.galleryImages(p).slice(0, 4);
    const cols = Math.max(1, Math.min(4, parseInt(p.columns, 10) || imgs.length || 3));
    return `<div style="display:grid;grid-template-columns:repeat(${cols},1fr);gap:4px;">${imgs.map(src => `<img src="${u.escapeAttr(src)}" style="width:100%;min-width:0;border-radius:4px;display:block;" ${u.onerr()}>`).join('')}</div>`;
  }

  galleryExportHtml(p, compact) {
    const u = this.utils;
    const imgs = this.galleryImages(p).map((src, i) => ({ src, alt: u.stripTags((p.alts || [])[i]) })).filter(img => u.outputImage(img.src));
    if (!imgs.length) return '';
    const cols = Math.max(1, Math.min(4, parseInt(p.columns, 10) || Math.min(imgs.length, 3) || 3));
    const gap = Math.max(0, p.gap == null ? 8 : parseInt(p.gap, 10) || 0);
    const radius = parseInt(p.radius, 10) || 0;
    const width = compact ? 100 : Math.floor(552 / cols);
    const rows = [];
    for (let i = 0; i < imgs.length; i += cols) rows.push(imgs.slice(i, i + cols));
    return `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="${!compact ? '' : ''}border-collapse:separate;">${rows.map((row, ri) => `<tr>${row.map(({ src, alt }, ci) => {
      const padTop = ri === 0 ? 0 : Math.floor(gap / 2);
      const padBottom = ri === rows.length - 1 ? 0 : Math.ceil(gap / 2);
      const padLeft = ci === 0 ? 0 : Math.floor(gap / 2);
      const padRight = ci === row.length - 1 ? 0 : Math.ceil(gap / 2);
      return `<td width="${Math.floor(100 / cols)}%" style="padding:${padTop}px ${padRight}px ${padBottom}px ${padLeft}px;vertical-align:top;"><img src="${u.escapeAttr(src)}" alt="${u.escapeAttr(alt)}" width="${width}" style="width:100%;max-width:100%;height:auto;border-radius:${radius}px;display:block;"></td>`;
    }).join('')}${row.length < cols ? `<td width="${Math.floor(100 / cols) * (cols - row.length)}%" style="padding:0;"></td>` : ''}</tr>`).join('')}</table>`;
  }

  wooMini(b) {
    const u = this.utils, f = this.factory;
    const p = b.props;
    return `<div style="font-size:11px;font-weight:700;color:#6D5BD0;">${u.escapeHtml(f.wooLabel(p.subtype))}</div><div style="font-size:11.5px;">${u.escapeHtml(u.stripTags(p.name || p.number || p.code || p.method || p.plan || ''))}</div>`;
  }

  fontOrTheme(ff) {
    return (!ff || ff === 'inherit') ? this.state.design.font : ff;
  }

  wrapCondition(b, innerRow) {
    const u = this.utils;
    if (b.props.condition && b.props.condition.enabled && b.props.condition.expr) {
      return `          <!-- IF ${u.escapeHtml(b.props.condition.expr)} -->\n${innerRow}\n          <!-- ENDIF -->`;
    }
    return innerRow;
  }

  buildExportHtml(title) {
    this.sanitizeState();
    if (this.state.mode === 'html') return this.state.html;
    const u = this.utils;
    const design = this.state.design;
    const mobileCssRules = [];
    let rows = '';
    u.exporting = true;
    try {
      rows = this.factory.withoutProBlocks(this.state.blocks).map(b => this.exportRow(b, mobileCssRules)).filter(Boolean).join('\n');
    } finally {
      u.exporting = false;
    }
    return `<!DOCTYPE html>
    <html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>${u.escapeHtml(title || __('Email', 'easy-email-builder-lite'))}</title>
    <!--[if mso]>
    <noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
    <![endif]-->
    <style>
      body,table,td,a{ -webkit-text-size-adjust:100%; -ms-text-size-adjust:100%; }
      table,td{ mso-table-lspace:0pt; mso-table-rspace:0pt; }
      img{ -ms-interpolation-mode:bicubic; border:0; height:auto; line-height:100%; outline:none; text-decoration:none; }
      body{ height:100% !important; margin:0 !important; padding:0 !important; width:100% !important; background:${design.bg}; font-family:${design.font}; }
      a[x-apple-data-detectors]{ color:inherit !important; text-decoration:none !important; }
      .hide-on-mobile{ }
      .hide-on-desktop{ display:none !important; }
      @media screen and (max-width:600px){
        .email-container{ width:100% !important; }
        .hide-on-mobile{ display:none !important; }
            .hide-on-desktop{ display:table-cell !important; }
        .eb-stack{ display:block !important; width:100% !important; box-sizing:border-box; }
        ${mobileCssRules.join('\n    ')}
      }
    </style>
    </head>
    <body style="margin:0;padding:0;background:${design.bg};">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:${design.bg};">
        <tr>
          <td align="center" style="padding:24px 12px;">
            <table role="presentation" class="email-container" width="${design.width}" cellpadding="0" cellspacing="0" border="0" style="width:${design.width}px;max-width:${design.width}px;background:#FFFFFF;color:#171B21;font-family:${design.font};">
    ${rows}
            </table>
          </td>
        </tr>
      </table>
    </body>
    </html>`;
  }

  hasMobileDeep(b) {
    if (!b || !b.props) return false;
    const p = b.props;
    if (p.mobile && Object.keys(p.mobile).length) return true;
    if (Array.isArray(p.blocks) && p.blocks.some(x => this.hasMobileDeep(x))) return true;
    if (Array.isArray(p.columns) && p.columns.some(c => (c.blocks || []).some(x => this.hasMobileDeep(x)))) return true;
    return false;
  }

  effMobile(b) {
    if (!b.props.mobile) return b;
    return Object.assign({}, b, { props: Object.assign({}, b.props, b.props.mobile) });
  }

  exportRow(b, mobileCssRules) {
    if (!this.hasMobileDeep(b)) return this.exportRowCore(b, mobileCssRules, '');
    const desktop = this.exportRowCore(b, mobileCssRules, 'hide-on-mobile');
    this._mobileExport = true;
    let mobile;
    try { mobile = this.exportRowCore(this.effMobile(b), mobileCssRules, 'hide-on-desktop'); } finally { this._mobileExport = false; }
    return [desktop, mobile].filter(Boolean).join('\n');
  }

  exportRowCore(b, mobileCssRules, extraCls) {
    const u = this.utils;
    const p = b.props;
    const cls = extraCls;
    const clsAttr = cls ? ` class="${cls}"` : '';
    let inner = '';
    switch (b.type) {
      case 'header': {
        const hbg = this.bgCss(p, '#0E7C66');
        const bgUrl = u.safeUrl(p.bgImage, { allowMergeTag: true });
        const hpos2 = u.bgPos(p);
        const bgStyle = bgUrl ? `background-color:${u.safeColor(p.bg)};background-image:url('${u.cssUrl(bgUrl)}');background-position:${hpos2.x}% ${hpos2.y}%;background-repeat:no-repeat;background-size:cover;` : (hbg.css || `background: ${u.safeColor(p.bg)};`);
        const logoUrl = this.brandLogoUrl(p);
        const logoImg = logoUrl ? `<img src="${u.escapeAttr(logoUrl)}" alt="" height="${p.logoHeight}" style="height:${p.logoHeight}px;width:auto;vertical-align:middle;">` : '';
        const headerText = this.ownOrBrandText(p.text, 'brand_name');
        const textSpan = headerText ? `<span style="vertical-align:middle;">${u.rich(headerText)}</span>` : '';
        const content = this.logoName(p.layout || 'text_only', logoImg, textSpan);
        inner = `<td align="${p.align}"${bgUrl ? ` background="${u.escapeAttr(bgUrl)}"` : ''}${clsAttr} style="${bgStyle}color:${p.color};font-family:Arial,Helvetica,sans-serif;font-size:${p.fontSize}px;font-weight:700;padding:${p.padY}px 24px;">${content}</td>`;
        break;
      }
      case 'brandlogo': {
        const margin = p.align === 'center' ? '0 auto' : (p.align === 'right' ? '0 0 0 auto' : '0');
        const src = u.outputImage(p.src) || this.brandLogoUrl({});
        if (!src) return '';
        const img = `<img src="${u.escapeAttr(src)}" alt="${esc(__('Logo', 'easy-email-builder-lite'))}" height="${p.width}" style="height:${p.width}px;width:auto;display:block;margin:${margin};">`;
        inner = `<td align="${p.align}"${clsAttr} style="padding:${p.padY}px 24px;">${p.link ? `<a href="${u.escapeAttr(p.link)}" target="_blank">${img}</a>` : img}</td>`;
        break;
      }
      case 'heading':
        inner = `<td align="${p.align}"${clsAttr} style="${this.plainBgCss(p)}padding:${p.padY}px 24px 0;font-family:${this.fontOrTheme(p.fontFamily)};font-size:${p.fontSize}px;font-weight:${this.fontWeightOf(p)};color:${p.color};line-height:1.3;${p.letterSpacing ? `letter-spacing:${p.letterSpacing}px;` : ''}${p.textTransform && p.textTransform !== 'none' ? `text-transform:${p.textTransform};` : ''}">${u.rich(p.text)}</td>`;
        break;
      case 'text':
        inner = `<td align="${p.align}"${clsAttr} style="${this.plainBgCss(p)}padding:${p.padY}px 24px;font-family:${this.fontOrTheme(p.fontFamily)};font-size:${p.fontSize}px;font-weight:${this.fontWeightOf(p, 400)};color:${p.color};line-height:${p.lineHeight};${p.letterSpacing ? `letter-spacing:${p.letterSpacing}px;` : ''}${p.textTransform && p.textTransform !== 'none' ? `text-transform:${p.textTransform};` : ''}">${u.rich(p.text)}</td>`;
        break;
      case 'image': {
        if (!u.outputImage(p.src)) return '';
        const imgW = Math.round((this.state.design.width - (p.fullBleed ? 0 : 48)) * (p.width || 100) / 100);
        const imgTag = `<img src="${u.escapeAttr(p.src)}" alt="${u.escapeAttr(p.alt)}" width="${imgW}" style="width:${imgW}px;max-width:100%;border-radius:${p.radius}px;display:block;margin:${p.align === 'center' ? '0 auto' : (p.align === 'right' ? '0 0 0 auto' : '0')};">`;
        const wrapped = p.link ? `<a href="${u.escapeAttr(p.link)}" target="_blank">${imgTag}</a>` : imgTag;
        inner = `<td align="${p.align}"${clsAttr} style="padding:${p.padY}px ${p.fullBleed ? 0 : 24}px;font-size:0;line-height:0;">${wrapped}</td>`;
        break;
      }
      case 'button': {
        const border = p.borderWidth ? `border:${p.borderWidth}px solid ${p.borderColor};` : '';
        const shadow = p.shadow ? `box-shadow:0 4px 10px rgba(0,0,0,.18);` : '';
        inner = `<td align="${p.align}"${clsAttr} style="padding:${p.padY}px 24px;">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="${p.fullWidth ? 'width:100%;' : ''}margin:${p.align === 'center' ? '0 auto' : (p.align === 'right' ? '0 0 0 auto' : '0')};">
              <tr><td align="center" style="background:${p.bg};border-radius:${p.radius}px;${border}${shadow}">
                <a href="${u.escapeAttr(p.link)}" target="_blank" style="display:inline-block;padding:12px 26px;font-family:Arial,Helvetica,sans-serif;font-size:${p.fontSize}px;font-weight:700;color:${p.color};text-decoration:none;border-radius:${p.radius}px;${p.uppercase ? 'text-transform:uppercase;' : ''}">${u.rich(p.text)}</a>
              </td></tr>
            </table>
          </td>`;
        break;
      }
      case 'divider':
        inner = `<td${clsAttr} style="${this.plainBgCss(p)}padding:${p.padY}px 24px;"><div style="border-top:${p.thickness}px solid ${p.color};line-height:0;font-size:0;">&nbsp;</div></td>`;
        break;
      case 'spacer':
        inner = `<td${clsAttr} style="font-size:0;line-height:${p.height}px;">&nbsp;</td>`;
        break;
      case 'html':
        inner = `<td${clsAttr} style="padding:10px 24px;">${u.sanitizeHtml(p.code)}</td>`;
        break;
      case 'section': {
        const sp = u.getSpacing('section', p);
        const colsInner = p.columns.map(col => `
              <td${p.stackOnMobile ? ' class="eb-stack"' : ''} width="${col.width}%" valign="${p.valign || 'top'}" style="padding:0 8px 14px;">
                ${col.blocks.map(nb => this.exportNested(nb)).join('\n                ')}
              </td>`).join('');
        const sbg = this.bgCss(p);
        const secBg = (sbg.attr || sbg.image) ? `${sbg.attr ? ` bgcolor="${sbg.attr}"` : ''}${sbg.image ? ` background="${u.escapeAttr(sbg.image)}"` : ''}${sbg.css ? ` style="${sbg.css}"` : ''}` : '';
        inner = `<td${clsAttr} style="${u.boxCss('padding', sp.margin)}">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"${secBg}><tr><td style="${u.boxCss('padding', sp.padding)}">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>${colsInner}
            </tr></table>
            </td></tr></table>
          </td>`;
        break;
      }
      case 'group': {
        const sp = u.getSpacing('group', p);
        const gbg = this.bgCss(p);
        const grpRadius = `${p.widthMode === 'full' ? '' : this.cornerCss(p)}${p.radius && p.widthMode !== 'full' ? 'border-collapse:separate;' : ''}`;
        const grpBg = (gbg.attr || gbg.image) ? `${gbg.attr ? ` bgcolor="${gbg.attr}"` : ''}${gbg.image ? ` background="${u.escapeAttr(gbg.image)}"` : ''} style="${gbg.css}${grpRadius}"` : (p.radius && p.widthMode !== 'full' ? ` style="${this.cornerCss(p)}border-collapse:separate;"` : '');
        const children = p.blocks.map(nb => this.exportNested(nb)).join('\n              ');
        inner = `<td${clsAttr} style="${u.boxCss('padding', sp.margin)}">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"${grpBg}><tr><td style="${u.boxCss('padding', sp.padding)}">
              ${children}
            </td></tr></table>
          </td>`;
        break;
      }
      case 'footer': {
        const fbg = this.bgCss(p, '#F7F8F9');
        const fbgAttrs = `${fbg.attr ? ` bgcolor="${fbg.attr}"` : ''}${fbg.image ? ` background="${u.escapeAttr(fbg.image)}"` : ''}`;
        const logoUrl = this.brandLogoUrl(p);
        const logoImg = logoUrl ? `<img src="${u.escapeAttr(logoUrl)}" alt="" height="${p.logoHeight || 32}" style="height:${p.logoHeight || 32}px;width:auto;vertical-align:middle;border:0;">` : '';
        const name = this.ownOrBrandText(p.brandName, 'brand_name');
        const brandRow = this.logoName(p.layout || 'none', logoImg, name ? `<span style="vertical-align:middle;font-weight:700;">${u.rich(name)}</span>` : '');
        inner = `<td align="center"${fbgAttrs}${clsAttr} style="${fbg.css}padding:${p.padY}px 24px;font-family:Arial,Helvetica,sans-serif;font-size:${p.fontSize}px;color:${p.color};line-height:1.6;">
            ${brandRow ? `<div style="margin-bottom:12px;">${brandRow}</div>` : ''}${u.rich(this.ownOrBrandText(p.text, 'footer_text'))}${this.hasFooterLink(p) ? `<br><a href="${u.escapeAttr(p.unsubUrl)}" style="color:${p.color};text-decoration:underline;">${u.rich(p.unsub)}</a>` : ''}
          </td>`;
        break;
      }
      case 'woo':
        inner = `<td${clsAttr} style="padding:14px 24px;">${this.wooExportHtml(p)}</td>`;
        break;
      case 'rating':
        inner = `<td align="${p.align}"${clsAttr} style="${this.plainBgCss(p)}padding:${p.padY}px 24px;">
            <div style="font-size:${p.fontSize}px;color:${p.color};letter-spacing:3px;">${u.starString(p.value, p.max)}</div>
            <div style="margin-top:6px;font-family:Arial,sans-serif;font-size:13px;color:#6B7280;">${u.rich(p.label)}</div>
          </td>`;
        break;
      case 'iconlist':
        inner = `<td${clsAttr} style="${this.plainBgCss(p)}padding:${p.padY}px 24px;font-family:Arial,sans-serif;font-size:${p.fontSize}px;color:${p.color};">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            ${this.iconListExportRows(p, 4, 22)}
            </table>
          </td>`;
        break;
      case 'gallery':
        if (!this.galleryExportHtml(p, false)) return '';
        inner = `<td${clsAttr} style="${this.plainBgCss(p)}padding:${p.padY}px 24px;">${this.galleryExportHtml(p, false)}</td>`;
        break;
      case 'progress':
        inner = `<td${clsAttr} style="${this.plainBgCss(p)}padding:${p.padY}px 24px;font-family:Arial,sans-serif;">
            <div style="font-size:13px;font-weight:600;color:#171B21;margin-bottom:6px;">${u.rich(p.label)}</div>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:${p.track};border-radius:20px;"><tr><td style="background:${p.color};width:${p.percent}%;height:12px;border-radius:20px;font-size:0;line-height:0;">&nbsp;</td><td></td></tr></table>
            <div style="font-size:11.5px;color:#6B7280;margin-top:4px;">${p.percent}%</div>
          </td>`;
        break;
    }
    const isContainer = b.type === 'section' || b.type === 'group';
    const sp = u.getSpacing(b.type, p);
    if (!isContainer && p.padding && b.type !== 'spacer') {
      inner = inner.replace(/padding:[^;"]*;/, u.boxCss('padding', sp.padding));
    }
    if (!isContainer && p.margin) {
      inner = `<td${cls ? ` class="${cls}"` : ''} style="${u.boxCss('padding', sp.margin)}"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>${inner}</tr></table></td>`;
    }
    const row = `          <tr>\n            ${inner}\n          </tr>`;
    return this.wrapCondition(b, row);
  }



  exportNested(nb0) {
    const nb = this._mobileExport ? this.effMobile(nb0) : nb0;
    return this.utils.wrapSpacing(nb.type, nb.props, this.exportNestedInner(nb), true);
  }
  exportNestedInner(nb) {
    const u = this.utils;
    const p = nb.props;
    switch (nb.type) {
      case 'heading': return `<div style="${this.plainBgCss(p)}font-family:${this.fontOrTheme(p.fontFamily)};font-weight:${this.fontWeightOf(p)};font-size:${p.fontSize}px;color:${p.color};text-align:${p.align};padding-bottom:8px;">${u.rich(p.text)}</div>`;
      case 'text': return `<div style="${this.plainBgCss(p)}font-family:${this.fontOrTheme(p.fontFamily)};font-size:${p.fontSize}px;color:${p.color};text-align:${p.align};line-height:${p.lineHeight};padding-bottom:8px;">${u.rich(p.text)}</div>`;
      case 'image': {
        if (!u.outputImage(p.src)) return '';
        const img = `<img src="${u.escapeAttr(p.src)}" alt="${u.escapeAttr(p.alt)}" style="width:${p.width || 100}%;max-width:100%;border-radius:${p.radius}px;display:block;margin:${p.align === 'center' ? '0 auto' : (p.align === 'right' ? '0 0 0 auto' : '0')};margin-bottom:8px;">`;
        return p.link ? `<a href="${u.escapeAttr(p.link)}" target="_blank">${img}</a>` : img;
      }
      case 'button': return `<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:8px;"><tr><td align="center" style="background:${p.bg};border-radius:${p.radius}px;"><a href="${u.escapeAttr(p.link)}" style="display:inline-block;padding:10px 18px;font-family:Arial,sans-serif;font-size:${p.fontSize}px;font-weight:700;color:${p.color};text-decoration:none;">${u.rich(p.text)}</a></td></tr></table>`;
      case 'divider': return `<div style="${this.plainBgCss(p)}border-top:${p.thickness}px solid ${p.color};margin-bottom:8px;"></div>`;
      case 'html': return u.sanitizeHtml(p.code);
      case 'rating': return `<div style="${this.plainBgCss(p)}margin-bottom:8px;"><div style="font-size:${Math.min(p.fontSize || 20, 20)}px;color:${p.color};letter-spacing:2px;">${u.starString(p.value, p.max)}</div><div style="font-family:Arial,sans-serif;font-size:11px;color:#6B7280;margin-top:2px;">${u.rich(p.label)}</div></div>`;
      case 'iconlist': return `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="${this.plainBgCss(p)}margin-bottom:8px;font-family:Arial,sans-serif;font-size:${p.fontSize || 13}px;color:${p.color};">${this.iconListExportRows(p, 3, 20)}</table>`;
      case 'gallery': return this.galleryExportHtml(p, true);
      case 'progress': return `<div style="${this.plainBgCss(p)}margin-bottom:8px;font-family:Arial,sans-serif;"><div style="font-size:12px;font-weight:600;color:#171B21;margin-bottom:4px;">${u.rich(p.label)}</div><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:${p.track};border-radius:20px;"><tr><td style="background:${p.color};width:${p.percent}%;height:8px;border-radius:20px;font-size:0;line-height:0;">&nbsp;</td><td></td></tr></table></div>`;
      case 'spacer': return `<div style="height:${p.height}px;line-height:${p.height}px;font-size:0;">&nbsp;</div>`;
      case 'brandlogo': { const margin = p.align === 'center' ? '0 auto' : (p.align === 'right' ? '0 0 0 auto' : '0'); const src = u.outputImage(p.src) || this.brandLogoUrl({}); if (!src) return ''; const img = `<img src="${u.escapeAttr(src)}" alt="${esc(__('Logo', 'easy-email-builder-lite'))}" style="height:${p.width}px;width:auto;display:block;margin:${margin};">`; return `<div style="margin-bottom:8px;">${p.link ? `<a href="${u.escapeAttr(p.link)}">${img}</a>` : img}</div>`; }
      case 'section': {
        const nsb = this.bgCss(p);
        const secBg = `${nsb.attr ? ` bgcolor="${nsb.attr}"` : ''}${nsb.image ? ` background="${u.escapeAttr(nsb.image)}"` : ''}`;
        const cols = p.columns.map(col => `<td${p.stackOnMobile ? ' class="eb-stack"' : ''} width="${col.width}%" valign="${p.valign || 'top'}" style="padding:0 6px;">${col.blocks.map(cnb => this.exportNested(cnb)).join('')}</td>`).join('');
        return `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:8px;${nsb.css}"${secBg}><tr><td style="padding:${p.padY}px 8px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>${cols}</tr></table></td></tr></table>`;
      }
      case 'group': {
        const ngb = this.bgCss(p);
        const grpBg = `${ngb.attr ? ` bgcolor="${ngb.attr}"` : ''}${ngb.image ? ` background="${u.escapeAttr(ngb.image)}"` : ''}`;
        return `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:8px;${ngb.css}"${grpBg}><tr><td style="padding:${p.padY}px ${p.padX}px;">${p.blocks.map(gnb => this.exportNested(gnb)).join('')}</td></tr></table>`;
      }
      case 'woo': return this.wooExportHtml(p);
      default: return '';
    }
  }

  wooExportHtml(p) {
    const u = this.utils;
    const accent = this.accentOf(p);
    const title = p.title !== undefined && p.title !== null ? p.title : null;
    const card = (defTitle, inner, dashed) => {
      const t = title === null ? defTitle : title;
      return `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:${dashed ? '2px dashed ' + accent : '1px solid #E5E7EB'};border-radius:12px;border-collapse:separate;background:#FFFFFF;">${t ? `<tr><td style="padding:16px 20px 0;font-family:Arial,sans-serif;font-size:11px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:${accent};">${u.escapeHtml(u.stripTags(t))}</td></tr>` : ''}<tr><td style="padding:12px 20px 18px;">${inner}</td></tr></table>`;
    };
    const row = (label, val, bold) => (val === undefined || val === '') ? '' : `<tr><td valign="top" style="padding:6px 0;font-family:Arial,sans-serif;font-size:13px;color:#6B7280;">${esc(label)}</td><td valign="top" align="right" style="padding:6px 0 6px 16px;font-family:Arial,sans-serif;font-size:13px;color:#111827;text-align:right;${bold ? 'font-weight:700;' : ''}">${u.rich(val)}</td></tr>`;
    const kv = (...rows) => `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">${rows.join('')}</table>`;
    switch (p.subtype) {
      case 'product':
        return `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E5E7EB;border-radius:12px;border-collapse:separate;"><tr>
          <td width="136" valign="middle" style="padding:16px 0 16px 16px;">${u.outputImage(p.image) ? `<img src="${u.escapeAttr(p.image)}" width="120" alt="${u.escapeAttr(u.stripTags(p.name))}" style="display:block;border-radius:10px;">` : ''}</td>
          <td valign="middle" style="padding:16px 20px;font-family:Arial,sans-serif;">
            <div style="font-size:17px;font-weight:700;color:#111827;">${u.rich(p.name)}</div>
            <div style="font-size:16px;font-weight:700;color:${accent};margin-top:6px;">${u.rich(p.price)}</div>
            <div style="font-size:13px;line-height:1.55;color:#6B7280;margin-top:8px;">${u.rich(p.description)}</div>
            ${p.buttonText ? `<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:12px;"><tr><td bgcolor="${accent}" style="background:${accent};border-radius:8px;"><a href="${u.escapeAttr(p.link || '')}" style="display:inline-block;padding:10px 18px;font-size:13px;font-weight:700;color:#FFFFFF;text-decoration:none;">${u.rich(p.buttonText)}</a></td></tr></table>` : ''}
          </td></tr></table>`;
      case 'order':
        return card(__('Order summary', 'easy-email-builder-lite'), kv(row(__('Order number', 'easy-email-builder-lite'), p.number, true), row(__('Date', 'easy-email-builder-lite'), p.date), row(__('Items', 'easy-email-builder-lite'), p.items), row(__('Subtotal', 'easy-email-builder-lite'), p.subtotal), row(__('Shipping', 'easy-email-builder-lite'), p.shipping), row(__('Discount', 'easy-email-builder-lite'), p.discount), row(__('Tax', 'easy-email-builder-lite'), p.tax), row(__('Total', 'easy-email-builder-lite'), p.total, true)));
      case 'customer':
        return card(__('Customer details', 'easy-email-builder-lite'), `<div style="font-family:Arial,sans-serif;"><div style="font-weight:700;font-size:15px;">${u.rich(p.name)}</div><div style="color:#6B7280;font-size:13px;">${u.rich(p.email)}</div>${p.phone ? `<div style="color:#6B7280;font-size:13px;">${u.rich(p.phone)}</div>` : ''}${p.address ? `<div style="color:#374151;font-size:13px;margin-top:6px;">${u.rich(p.address)}</div>` : ''}</div>`);
      case 'coupon':
        return card('', `<div style="text-align:center;font-family:Arial,sans-serif;"><div style="font-size:24px;font-weight:800;margin-bottom:14px;">${u.rich(p.amount)}</div><div style="display:inline-block;border:2px dashed ${accent};border-radius:10px;padding:12px 26px;font-family:'Courier New',monospace;font-size:22px;font-weight:700;letter-spacing:3px;color:${accent};">${u.rich(p.code)}</div><div style="font-size:13px;color:#374151;margin-top:14px;">${u.rich(p.note)}</div>${p.expiry ? `<div style="font-size:12px;color:#9CA3AF;margin-top:6px;">${u.rich(p.expiry)}</div>` : ''}</div>`, true);
      case 'shipping':
        return card(__('Shipping', 'easy-email-builder-lite'), kv(row(__('Method', 'easy-email-builder-lite'), p.method), row(__('Address', 'easy-email-builder-lite'), p.address), row(__('Tracking', 'easy-email-builder-lite'), p.tracking)));
      case 'payment':
        return card(__('Payment', 'easy-email-builder-lite'), kv(row(__('Method', 'easy-email-builder-lite'), p.method), row(__('Card ending', 'easy-email-builder-lite'), p.last4)));
      case 'store_address':
        return card(__('Contact us', 'easy-email-builder-lite'), `<div style="font-family:Arial,sans-serif;"><div style="font-weight:700;font-size:15px;">${u.rich(p.name)}</div><div style="margin-top:4px;color:#374151;font-size:13px;">${u.rich(p.address)}</div><div style="margin-top:8px;color:#6B7280;font-size:12.5px;">${u.rich(p.phone)} · ${u.rich(p.email)}</div></div>`);
      default: return '';
    }
  }
}
