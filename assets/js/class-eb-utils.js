import { __, esc } from './eb-i18n.js';

const ICONS = {
  lock:'<rect x="5" y="11" width="14" height="9" rx="1.5"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
  social:'<circle cx="6" cy="12" r="3"/><circle cx="18" cy="6" r="3"/><circle cx="18" cy="18" r="3"/><path d="M8.6 10.6l6.8-3.2M8.6 13.4l6.8 3.2"/>',
  video:'<circle cx="12" cy="12" r="9"/><path d="M10 8l6 4-6 4Z"/>',
  testimonial:'<path d="M4 5h16v10H8l-4 4Z"/>',
  table:'<rect x="3" y="4" width="18" height="16" rx="1"/><path d="M3 10h18M3 16h18M9 4v16"/>',
  signature:'<path d="M4 20h4L18 10l-4-4L4 16Z"/><path d="M14 6l4 4"/>',
  subscription:'<path d="M4 4v6h6M20 20v-6h-6"/><path d="M4.5 15a8 8 0 0 0 14.7 2.5M19.5 9A8 8 0 0 0 4.8 6.5"/>',
  heading:'<path d="M6 4v16M18 4v16M6 12h12"/>',
  text:'<path d="M4 6h16M4 12h10M4 18h13"/>',
  image:'<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="M21 15l-5-5-9 9"/>',
  button:'<rect x="4" y="9" width="16" height="6" rx="3"/>',
  divider:'<path d="M4 12h16"/>',
  spacer:'<path d="M12 4v16M8 8l4-4 4 4M8 16l4 4 4-4"/>',
  section:'<rect x="3" y="4" width="8" height="16" rx="1"/><rect x="13" y="4" width="8" height="16" rx="1"/>',
  group:'<rect x="4" y="4" width="16" height="16" rx="2" stroke-dasharray="3 2.5"/><rect x="8" y="8" width="8" height="8" rx="1"/>',
  brandlogo:'<circle cx="12" cy="10" r="5"/><path d="M7 20c0-3 2-5 5-5s5 2 5 5"/>',
  header:'<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M7 15h4M7 18h7"/>',
  footer:'<path d="M4 6h16M4 10h16"/><rect x="3" y="14" width="18" height="6" rx="1"/>',
  html:'<path d="M8 4 3 12l5 8M16 4l5 8-5 8"/>',
  rating:'<path d="M12 3l2.6 5.9L21 9.6l-4.8 4.2L17.5 21 12 17.6 6.5 21l1.3-7.2L3 9.6l6.4-.7Z"/>',
  iconlist:'<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
  gallery:'<rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="8" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/><rect x="13" y="13" width="8" height="8" rx="1"/>',
  progress:'<rect x="3" y="10" width="18" height="4" rx="2"/>',
  product:'<path d="M20 7 12 3 4 7v10l8 4 8-4Z"/><path d="M4 7l8 4 8-4M12 11v10"/>',
  order:'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
  customer:'<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
  coupon:'<path d="M4 10a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v1a2 2 0 0 0 0 4v1a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-1a2 2 0 0 0 0-4Z"/><path d="M9 8v8"/>',
  shipping:'<rect x="2" y="8" width="13" height="9" rx="1"/><path d="M15 11h3l3 3v3h-6"/><circle cx="6.5" cy="18.5" r="1.5"/><circle cx="17.5" cy="18.5" r="1.5"/>',
  payment:'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/>',
  store_address:'<path d="M3 9l1.5-5h15L21 9"/><path d="M4 9v10a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1V9"/><path d="M9 20v-6h6v6"/>',
  duplicate:'<rect x="9" y="9" width="11" height="11" rx="1.5"/><path d="M5 15V5a1 1 0 0 1 1-1h10"/>',
  trash:'<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
  up:'<path d="M12 19V5M5 12l7-7 7 7"/>',
  down:'<path d="M12 5v14M5 12l7 7 7-7"/>',
  left:'<path d="M4 6h16M4 12h10M4 18h16"/>',
  center:'<path d="M4 6h16M7 12h10M4 18h16"/>',
  right:'<path d="M4 6h16M10 12h10M4 18h16"/>',
  bold:'<path d="M6 4h7a3.5 3.5 0 0 1 0 7H6zM6 11h8a3.5 3.5 0 0 1 0 7H6z"/>',
  globe:'<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18Z"/>',
  grip:'<circle cx="9" cy="6" r="1.3"/><circle cx="15" cy="6" r="1.3"/><circle cx="9" cy="12" r="1.3"/><circle cx="15" cy="12" r="1.3"/><circle cx="9" cy="18" r="1.3"/><circle cx="15" cy="18" r="1.3"/>',
  design:'<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82A1.65 1.65 0 0 0 3 13.09H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
  eye:'<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
  download:'<path d="M4 15v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/>',
  save:'<path d="M5 3h11l5 5v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M7 21v-8h10v8"/><path d="M7 3v5h9"/>'
};



const LIST_ICONS = [
  { value: 'lucide:check', label: __('Check', 'easy-email-builder-lite'), svg: '<path d="M20 6 9 17l-5-5"/>' },
  { value: 'lucide:check-circle', label: __('Check circle', 'easy-email-builder-lite'), svg: '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>' },
  { value: 'lucide:star', label: __('Star', 'easy-email-builder-lite'), svg: '<path d="m12 2 3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01Z"/>' },
  { value: 'lucide:heart', label: __('Heart', 'easy-email-builder-lite'), svg: '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>' },
  { value: 'lucide:truck', label: __('Truck', 'easy-email-builder-lite'), svg: '<path d="M14 18V6a2 2 0 0 0-2-2H4v14h10Z"/><path d="M14 9h4l3 4v5h-7"/><circle cx="7.5" cy="18.5" r="2.5"/><circle cx="17.5" cy="18.5" r="2.5"/>' },
  { value: 'lucide:package', label: __('Package', 'easy-email-builder-lite'), svg: '<path d="m16 16 2 2 4-4"/><path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l2-1.14"/><path d="m7.5 4.27 9 5.15"/><path d="M3.29 7 12 12l8.71-5"/><path d="M12 22V12"/>' },
  { value: 'lucide:shield-check', label: __('Shield check', 'easy-email-builder-lite'), svg: '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1Z"/><path d="m9 12 2 2 4-4"/>' },
  { value: 'lucide:phone', label: __('Phone', 'easy-email-builder-lite'), svg: '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.15 12.81 19.79 19.79 0 0 1 1.09 4.14 2 2 0 0 1 3.07 2h3a2 2 0 0 1 2 1.72c.13 1 .37 1.98.72 2.92a2 2 0 0 1-.45 2.11L7.09 10a16 16 0 0 0 6.91 6.91l1.27-1.27a2 2 0 0 1 2.11-.45c.94.35 1.92.59 2.92.72A2 2 0 0 1 22 16.92Z"/>' },
  { value: 'lucide:mail', label: __('Mail', 'easy-email-builder-lite'), svg: '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>' },
  { value: 'lucide:message-circle', label: __('Message', 'easy-email-builder-lite'), svg: '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>' },
  { value: 'lucide:gift', label: __('Gift', 'easy-email-builder-lite'), svg: '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5A4.8 8 0 0 1 12 8a4.8 8 0 0 1 4.5-5 2.5 2.5 0 0 1 0 5"/>' },
  { value: 'lucide:clock', label: __('Clock', 'easy-email-builder-lite'), svg: '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>' },
  { value: 'lucide:map-pin', label: __('Location', 'easy-email-builder-lite'), svg: '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>' },
  { value: 'lucide:zap', label: __('Zap', 'easy-email-builder-lite'), svg: '<path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14Z"/>' },
  { value: 'lucide:badge-check', label: __('Badge check', 'easy-email-builder-lite'), svg: '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/><path d="m9 12 2 2 4-4"/>' },
  { value: 'lucide:arrow-right', label: __('Arrow right', 'easy-email-builder-lite'), svg: '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>' }
];

let idCounter = 1;

export default class EBUtils {
  constructor(config) {
    this.config = config || {};

    this.PLACEHOLDER_IMG = this.config.placeholderImage || ('data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(
      `<svg xmlns="http://www.w3.org/2000/svg" width="600" height="260"><rect width="100%" height="100%" fill="#EEF1F4"/><text x="50%" y="50%" font-family="Arial, sans-serif" font-size="18" fill="#9AA1AC" text-anchor="middle" dominant-baseline="middle">${esc(__('Click "Choose Image" to set a real image', 'easy-email-builder-lite'))}</text></svg>`
    ));
    this.BROKEN_IMG = this.config.brokenImage || ('data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(
      `<svg xmlns="http://www.w3.org/2000/svg" width="600" height="200"><rect width="100%" height="100%" fill="#FBEAE9"/><text x="50%" y="50%" font-family="Arial, sans-serif" font-size="15" fill="#D6483F" text-anchor="middle" dominant-baseline="middle">${esc(__('Image failed to load — check the URL', 'easy-email-builder-lite'))}</text></svg>`
    ));

    this.MERGE_TAGS = (this.config.mergeTags && this.config.mergeTags.length)
      ? this.config.mergeTags.map(g => ({ group: g.group, tags: g.tags }))
      : [
        { group: __('Customer', 'easy-email-builder-lite'), tags: [['{{customer.first_name}}', __('First name', 'easy-email-builder-lite')], ['{{customer.last_name}}', __('Last name', 'easy-email-builder-lite')], ['{{customer.email}}', __('Email', 'easy-email-builder-lite')]] },
        { group: __('Site', 'easy-email-builder-lite'), tags: [['{{site.name}}', __('Site name', 'easy-email-builder-lite')], ['{{site.url}}', __('Site URL', 'easy-email-builder-lite')]] }
      ];

    this.LIST_ICONS = LIST_ICONS;
    this._listIconMap = new Map(LIST_ICONS.map(i => [i.value, i]));
  }

  static get ICONS() { return ICONS; }

  uid(prefix) {
    return (prefix || 'b') + (idCounter++) + '_' + Math.random().toString(36).slice(2, 6);
  }

  icon(name, extra) {
    return `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" ${extra || ''}>${ICONS[name] || ''}</svg>`;
  }

  onerr() {
    return `onerror="this.onerror=null;this.src='${this.BROKEN_IMG}';"`;
  }

  escapeHtml(s) {
    return (s == null ? '' : String(s)).replace(/[&<>]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));
  }

  escapeAttr(s) {
    return this.escapeHtml(s).replace(/"/g, '&quot;');
  }

  hasMarkup(s) {
    return /<[a-z][^>]*>/i.test(String(s == null ? '' : s));
  }

  // Plain-text form of a value without tags. Older saves hold encoded entities ("Tom &amp; Jerry"); text is
  // kept decoded and escaped once when it is shown. Text that would decode into a tag stays encoded.
  plainText(s) {
    const value = String(s == null ? '' : s);
    const decoded = this.decodeEntities(value);
    return this.hasMarkup(decoded) ? value : decoded;
  }

  decodeEntities(value) {
    if (!value.includes('&')) return value;
    const holder = document.createElement('textarea');
    holder.innerHTML = value;
    return holder.value;
  }

  // Any stored text value (plain or with inline HTML) as plain text, for alt attributes and summaries.
  stripTags(s) {
    return this.plainText(String(s == null ? '' : s).replace(/<br\s*\/?>/gi, ' ').replace(/<[^>]+>/g, '').replace(/\*\*/g, '')).replace(/\s+/g, ' ').trim();
  }

  // Only text that contains tags needs HTML cleaning; cleaning plain text would encode its "&" and "<".
  sanitizeRich(s) {
    return this.hasMarkup(s) ? this.sanitizeHtml(s) : this.plainText(s);
  }

  isPlaceholder(url) {
    const value = String(url || '').trim();
    return value === this.PLACEHOLDER_IMG || /assets\/images\/(?:placeholder|broken)\.svg|^data:image\/svg/i.test(value);
  }

  // Image address for email output: the "Choose Image" placeholder counts as no image.
  outputImage(url) {
    return this.isPlaceholder(url) ? '' : String(url || '').trim();
  }

  cssUrl(s) {
    return (s == null ? '' : String(s)).replace(/"/g, '%22').replace(/'/g, '%27').replace(/[\r\n]/g, '');
  }

  bgPosition(v) {
    return ['center', 'top', 'bottom', 'left', 'right'].includes(v) ? v : 'center';
  }

  bgPos(p) {
    const clamp = (value, fallback) => {
      const n = Number(value);
      return Number.isFinite(n) ? Math.max(0, Math.min(100, Math.round(n))) : fallback;
    };
    if (p && (p.bgPositionX != null || p.bgPositionY != null)) {
      return { x: clamp(p.bgPositionX, 50), y: clamp(p.bgPositionY, 50) };
    }
    const map = { center: [50, 50], top: [50, 0], bottom: [50, 100], left: [0, 50], right: [100, 50] };
    const pair = (p && map[p.bgPosition]) || map.center;
    return { x: pair[0], y: pair[1] };
  }

  safeColor(value, fallback = '#000000') {
    const color = String(value || '').trim();
    if (/^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(color) || color === 'transparent') return color;
    const rgb = /^rgba?\(\s*(\d+(?:\.\d+)?)(%)?\s*,\s*(\d+(?:\.\d+)?)(%)?\s*,\s*(\d+(?:\.\d+)?)(%)?(?:\s*,\s*(0|1|0?\.\d+))?\s*\)$/i.exec(color);
    if (rgb) {
      for (const index of [1, 3, 5]) {
        const max = rgb[index + 1] ? 100 : 255;
        if (Number(rgb[index]) > max) return fallback;
      }
      if (rgb[7] !== undefined && Number(rgb[7]) > 1) return fallback;
      return color;
    }
    return fallback;
  }

  safeNumber(value, min, max, fallback = min) {
    const number = Number(value);
    return Number.isFinite(number) ? Math.min(max, Math.max(min, number)) : fallback;
  }

  safeUrl(value, { allowMergeTag = true, allowResetLink = false } = {}) {
    const url = String(value || '').trim();
    if (!url || url === '#') return url;
    const tag = /^\{\{\s*([a-zA-Z0-9_]+)\.([a-zA-Z0-9_]+)(?:\|[^{}]*)?\s*\}\}$/.exec(url);
    if (tag && allowMergeTag) {
      if (tag[1].toLowerCase() === 'user' && tag[2].toLowerCase() === 'reset_password_link' && !allowResetLink) return '';
      return url;
    }
    const anyTag = /\{\{\s*[a-zA-Z0-9_]+\.[a-zA-Z0-9_]+\s*(?:\|[^{}]*)?\}\}|\[[a-zA-Z_][0-9a-zA-Z:._-]*\]/g;
    if (allowMergeTag && anyTag.test(url)) {
      if (/\{\{\s*user\.reset_password_link\b/i.test(url)) return '';
      // Tags may sit anywhere in an address: {{site.url}}/page, https://example.com/?n=[your-name].
      const masked = url.replace(anyTag, 'tag');
      if (/[\s<>"'`\\{}]/.test(masked)) return '';
      const startsWithTag = url.search(anyTag) === 0;
      try {
        const parsed = new URL(startsWithTag ? 'https://' + masked : masked);
        return ['http:', 'https:', 'mailto:', 'tel:'].includes(parsed.protocol) ? url : '';
      } catch {
        return '';
      }
    }
    try {
      const parsed = new URL(url);
      return ['http:', 'https:', 'mailto:', 'tel:'].includes(parsed.protocol) ? url : '';
    } catch {
      return '';
    }
  }

  // Browsers write colours as rgb() and decorations as CSS. Email output needs hex, <u> and <s>.
  normalizeInlineFormatting(root) {
    const doc = root.ownerDocument;
    const hex = (match, r, g, b, a) => {
      if (a !== undefined && Number(a) === 0) return 'transparent';
      if (a !== undefined && Number(a) < 1) return match;
      return '#' + [r, g, b].map(n => Math.min(255, Number(n)).toString(16).padStart(2, '0')).join('').toUpperCase();
    };
    const wrap = (el, tag) => {
      const node = doc.createElement(tag);
      while (el.firstChild) node.appendChild(el.firstChild);
      el.appendChild(node);
    };
    Array.from(root.querySelectorAll('strike')).forEach((el) => {
      const s = doc.createElement('s');
      while (el.firstChild) s.appendChild(el.firstChild);
      Array.from(el.attributes).forEach(at => s.setAttribute(at.name, at.value));
      el.replaceWith(s);
    });
    Array.from(root.querySelectorAll('[style]')).forEach((el) => {
      let style = el.getAttribute('style').replace(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+)\s*)?\)/gi, hex);
      if (el.tagName !== 'A') {
        const found = (style.match(/(?:^|;)\s*text-decoration(?:-line)?\s*:[^;]*/gi) || []).join(' ');
        if (/underline|line-through/i.test(found)) {
          style = style.replace(/(^|;)\s*text-decoration(?:-line)?\s*:[^;]*/gi, '$1').replace(/^[;\s]+/, '');
          if (/line-through/i.test(found)) wrap(el, 's');
          if (/underline/i.test(found)) wrap(el, 'u');
        }
      }
      if (style.replace(/[;\s]/g, '')) el.setAttribute('style', style);
      else el.removeAttribute('style');
      if (el.tagName === 'SPAN' && !el.attributes.length) el.replaceWith(...Array.from(el.childNodes));
    });
  }

  sanitizeInlineStyle(value) {
    const allowed = new Set([
      'align-items', 'background', 'background-color', 'background-image', 'background-position', 'background-repeat', 'background-size',
      'border', 'border-bottom', 'border-collapse', 'border-color', 'border-radius', 'border-top', 'box-shadow', 'color', 'display',
      'flex', 'flex-direction', 'font-family', 'font-size', 'font-style', 'font-weight', 'gap', 'height', 'justify-content',
      'letter-spacing', 'line-height', 'margin', 'margin-bottom', 'margin-top', 'max-height', 'max-width', 'min-height', 'min-width',
      'object-fit', 'opacity', 'overflow', 'padding', 'padding-bottom', 'padding-left', 'padding-right', 'padding-top', 'position',
      'text-align', 'text-decoration', 'text-transform', 'top', 'transform', 'vertical-align', 'white-space', 'width', 'z-index'
    ]);
    const result = [];
    String(value || '').split(';').forEach((declaration) => {
      const split = declaration.indexOf(':');
      if (split < 1) return;
      const property = declaration.slice(0, split).trim().toLowerCase();
      let content = declaration.slice(split + 1).trim();
      if (!allowed.has(property) || !content || /[<>\\{}]|expression\s*\(|behavior\s*:|-moz-binding|javascript\s*:|vbscript\s*:|data\s*:/i.test(content)) return;
      let invalidUrl = false;
      content = content.replace(/url\(\s*(?:(["'])(.*?)\1|([^)]*))\s*\)/gi, (match, quote, quoted, unquoted) => {
        const safe = this.safeUrl(quoted !== undefined ? quoted : unquoted, { allowMergeTag: false });
        if (!safe || !/^https?:\/\//i.test(safe)) {
          invalidUrl = true;
          return '';
        }
        return `url("${safe.replace(/"/g, '%22')}")`;
      });
      if (!invalidUrl) result.push(`${property}:${content}`);
    });
    return result.join(';');
  }

  sanitizeHtml(value) {
    const source = String(value || '');
    if (source.length > 1048576 || typeof DOMParser === 'undefined') return this.escapeHtml(source);
    const doc = new DOMParser().parseFromString(source, 'text/html');
    const allowedTags = new Set(['a', 'abbr', 'address', 'b', 'blockquote', 'br', 'center', 'cite', 'code', 'dd', 'del', 'div', 'dl', 'dt', 'em', 'font', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'img', 'li', 'ol', 'p', 'pre', 's', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul']);
    const urlAttributes = new Set(['href', 'src', 'background']);
    const globalAttributes = new Set(['align', 'alt', 'bgcolor', 'border', 'cellpadding', 'cellspacing', 'class', 'colspan', 'dir', 'height', 'id', 'lang', 'rel', 'role', 'rowspan', 'scope', 'style', 'target', 'title', 'valign', 'width']);

    Array.from(doc.body.querySelectorAll('*')).forEach((element) => {
      const tag = element.tagName.toLowerCase();
      if (element.namespaceURI !== 'http://www.w3.org/1999/xhtml') {
        element.remove();
        return;
      }
      if (['script', 'iframe', 'object', 'embed', 'base', 'form', 'meta', 'link', 'style'].includes(tag)) {
        element.remove();
        return;
      }
      if (!allowedTags.has(tag)) {
        element.replaceWith(...Array.from(element.childNodes));
        return;
      }
      Array.from(element.attributes).forEach((attribute) => {
        const name = attribute.name.toLowerCase();
        const resetLink = /\{\{\s*user\.reset_password_link\s*(?:\|[^{}]*)?\}\}/i.test(attribute.value);
        if (name.startsWith('on') || (!globalAttributes.has(name) && !urlAttributes.has(name))) {
          element.removeAttribute(attribute.name);
        } else if (resetLink && !(tag === 'a' && name === 'href' && /^\{\{\s*user\.reset_password_link\s*\}\}$/i.test(attribute.value.trim()))) {
          element.removeAttribute(attribute.name);
        } else if (name === 'style') {
          const safe = this.sanitizeInlineStyle(attribute.value);
          if (safe) element.setAttribute('style', safe); else element.removeAttribute('style');
        } else if (urlAttributes.has(name)) {
          const safe = this.safeUrl(attribute.value, { allowMergeTag: true, allowResetLink: tag === 'a' && name === 'href' });
          if (safe) element.setAttribute(name, safe); else element.removeAttribute(name);
        }
      });
    });
    return doc.body.innerHTML;
  }

  highlightTags(escaped) {
    if (this.exporting) return escaped;
    return escaped.replace(/\{\{\s*[a-zA-Z0-9_]+\.[a-zA-Z0-9_]+\s*(?:\|[^{}]*)?\}\}/g, m => `<span class="mtag">${m}</span>`);
  }

  rich(s) {
    const raw = String(s == null ? '' : s);
    if (!this.hasMarkup(raw)) {
      const html = this.highlightTags(this.escapeHtml(this.decodeEntities(raw))).replace(/\*\*(.+?)\*\*/gs, '<strong>$1</strong>');
      return this.exporting ? html.replace(/\r\n?|\n/g, '<br>') : html;
    }
    if (typeof DOMParser === 'undefined') return this.escapeHtml(raw);
    const doc = new DOMParser().parseFromString(this.sanitizeHtml(raw), 'text/html');
    if (this.exporting) return doc.body.innerHTML.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
    const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT);
    const nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    const tagPattern = /\{\{\s*[a-zA-Z0-9_]+\.[a-zA-Z0-9_]+\s*(?:\|[^{}]*)?\}\}/g;
    nodes.forEach((node) => {
      const value = node.nodeValue || '';
      if (!tagPattern.test(value)) return;
      tagPattern.lastIndex = 0;
      const fragment = doc.createDocumentFragment();
      let last = 0;
      let match;
      while ((match = tagPattern.exec(value)) !== null) {
        fragment.appendChild(doc.createTextNode(value.slice(last, match.index)));
        const tag = doc.createElement('span');
        tag.className = 'mtag';
        tag.textContent = match[0];
        fragment.appendChild(tag);
        last = match.index + match[0].length;
      }
      fragment.appendChild(doc.createTextNode(value.slice(last)));
      node.parentNode.replaceChild(fragment, node);
    });
    return doc.body.innerHTML.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
  }

  richMd(s) {
    return this.rich(s);
  }

  mergeTagSelect(field) {
    const opts = this.MERGE_TAGS.map(g => `<optgroup label="${esc(g.group)}">${g.tags.map(([tag, label]) => `<option value="${tag}">${esc(label)}</option>`).join('')}</optgroup>`).join('');
    return `<select class="mtag-select" data-mtag-for="${field}"><option value="">${esc(__('{ } tag', 'easy-email-builder-lite'))}</option>${opts}</select>`;
  }

  starString(value, max) {
    const m = Math.max(1, parseInt(max, 10) || 5);
    const v = Math.max(0, Math.min(m, parseInt(value, 10) || 0));
    let s = '';
    for (let i = 1; i <= m; i++) s += i <= v ? '★' : '☆';
    return s;
  }

  toHex(v) {
    const value = String(v || '').trim();
    if (/^#[0-9a-f]{6}$/i.test(value)) return value;
    if (/^#[0-9a-f]{3}$/i.test(value)) return '#' + value.slice(1).split('').map(c => c + c).join('');
    return '#000000';
  }

  iconListItems(p) {
    if (Array.isArray(p.items)) {
      const items = p.items.map(it => ({
        icon: String((it && it.icon) || '').trim(),
        text: String((it && it.text) || ''),
        link: String((it && it.link) || '')
      })).filter(it => it.icon || it.text || it.link);
      if (items.length) return items;
    }
    return (p.raw || '').split('\n').filter(Boolean).map(line => {
      const [ic, ...rest] = line.split('|');
      return { icon: (ic || '•').trim(), text: (rest.join('|') || '').trim(), link: '' };
    });
  }

  lucideSvgFromData(inner, size = 18, color = 'currentColor') {
    if (!inner) return '';
    return `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="${this.escapeAttr(color)}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${inner}</svg>`;
  }

  async loadLucideIconNames() {
    if (this._lucideNames) return this._lucideNames;
    if (!this._lucideNamesPromise) {
      const url = (this.config.assetsUrl || '').replace(/\/$/, '') + '/data/lucide-icon-names.json';
      this._lucideNamesPromise = fetch(url).then(r => r.ok ? r.json() : []).then(names => {
        this._lucideNames = Array.isArray(names) ? names : [];
        return this._lucideNames;
      }).catch(() => { this._lucideNamesPromise = null; return []; });
    }
    return this._lucideNamesPromise;
  }

  async loadLucideIconData() {
    if (this._lucideData) return this._lucideData;
    if (!this._lucideDataPromise) {
      const url = (this.config.assetsUrl || '').replace(/\/$/, '') + '/data/lucide-icons.json';
      this._lucideDataPromise = fetch(url).then(r => r.ok ? r.json() : {}).then(data => {
        this._lucideData = (data && typeof data === 'object') ? data : {};
        return this._lucideData;
      }).catch(() => { this._lucideDataPromise = null; return {}; });
    }
    return this._lucideDataPromise;
  }

  async loadLucideIconSvgMap(names) {
    const data = await this.loadLucideIconData();
    const out = {};
    (names || []).forEach(n => { out[n] = data[n] || ''; });
    return out;
  }

  listIconSvg(value, size = 18, color = 'currentColor') {
    const name = typeof value === 'string' && value.startsWith('lucide:') ? value.slice(7) : '';
    if (!name) return '';
    const data = this._lucideData;
    if (data && data[name]) return this.lucideSvgFromData(data[name], size, color);
    // fallback to small built-in set
    const icon = this._listIconMap && this._listIconMap.get(value);
    if (icon) return this.lucideSvgFromData(icon.svg, size, color);
    return '';
  }

  iconListItemHtml(value, size = 18, color = 'currentColor') {
    if (typeof value === 'string' && value.startsWith('lucide:')) {
      const svg = this.listIconSvg(value, size, color);
      if (svg) return svg;
      // not loaded yet; trigger async load and return placeholder
      const name = value.slice(7);
      this._ensureLucideForRender();
      return `<span data-lucide-pending="${this.escapeAttr(name)}" style="display:inline-block;width:${size}px;height:${size}px;"></span>`;
    }
    if (typeof value === 'string' && value.startsWith('si:')) return this.escapeHtml('•');
    return this.escapeHtml(value || '•');
  }

  _ensureLucideForRender() {
    if (this._lucideData || this._lucideRenderPending) return;
    this._lucideRenderPending = true;
    this.loadLucideIconData().then(() => {
      this._lucideRenderPending = false;
      // rerender any pending placeholders
      document.querySelectorAll('[data-lucide-pending]').forEach(el => {
        const name = el.getAttribute('data-lucide-pending');
        const inner = this._lucideData && this._lucideData[name];
        if (inner) {
          el.outerHTML = this.lucideSvgFromData(inner, parseInt(el.style.width,10)||18, 'currentColor');
        }
      });
      // also trigger canvas refresh if builder exists
      if (window.EEBLiteBuilder && window.EEBLiteBuilder.renderCanvas) window.EEBLiteBuilder.renderCanvas();
    });
  }

  iconListTitle(value) {
    if (typeof value === 'string' && value.startsWith('lucide:')) return value.slice(7);
    const icon = this._listIconMap && this._listIconMap.get(value);
    return icon ? icon.label : '';
  }

  getSpacing(type, p, nested) {
    p = p || {};
    const n = (v, d) => { const x = Number(v); return Number.isFinite(x) ? x : d; };
    const box = (t, r, b, l) => ({ top: t, right: r, bottom: b, left: l });
    const padY = n(p.padY, 0);
    let pad = box(0, 0, 0, 0);
    let mar = box(0, 0, 0, 0);

    if (!nested) {
      switch (type) {
        case 'heading': pad = box(padY, 24, 0, 24); break;
        case 'image': { const s = p.fullBleed ? 0 : 24; pad = box(padY, s, padY, s); break; }
        case 'spacer': pad = box(0, 0, 0, 0); break;
        case 'html': pad = box(10, 24, 10, 24); break;
        case 'woo': pad = box(14, 24, 14, 24); break;
        case 'section': {
          const x = n(p.padX, 16), my = n(p.marginY, 0);
          pad = box(n(p.padY, 14), x, 0, x);
          mar = box(my, 0, my, 0);
          break;
        }
        case 'group': {
          const my = n(p.marginY, 0), side = p.widthMode === 'full' ? 0 : 24;
          pad = box(n(p.padY, 16), n(p.padX, 16), n(p.padY, 16), n(p.padX, 16));
          mar = box(my, side, my, side);
          break;
        }
        default: pad = box(padY, 24, padY, 24);
      }
    }

    const merge = (def, cur) => (cur && typeof cur === 'object')
      ? box(n(cur.top, def.top), n(cur.right, def.right), n(cur.bottom, def.bottom), n(cur.left, def.left))
      : def;
    return { padding: merge(pad, p.padding), margin: merge(mar, p.margin) };
  }

  boxCss(prop, v) {
    return `${prop}:${v.top}px ${v.right}px ${v.bottom}px ${v.left}px;`;
  }

  wrapSpacing(type, p, html, nested) {
    if (!html || !p || (!p.padding && !p.margin)) return html;
    const sp = this.getSpacing(type, p, nested);
    let out = html;
    if (p.padding) out = `<div style="${this.boxCss('padding', sp.padding)}">${out}</div>`;
    if (p.margin) out = `<div style="${this.boxCss('margin', sp.margin)}">${out}</div>`;
    return out;
  }
}
