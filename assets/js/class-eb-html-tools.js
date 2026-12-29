import { __ } from './eb-i18n.js';


const FONT_URL = /\.(woff2?|ttf|otf|eot)(\?|#|$)|fonts\.(googleapis|gstatic)\.com/i;

export function decodeEntities(str) {
  if (str == null) return '';
  const t = document.createElement('textarea');
  t.innerHTML = String(str);
  return t.value;
}

function encodeAttrValue(value, quote) {
  let v = String(value).replace(/&/g, '&amp;');
  if (quote === '"') v = v.replace(/"/g, '&quot;');
  else if (quote === "'") v = v.replace(/'/g, '&#39;');
  else v = v.replace(/["'\s<>`=]/g, c => encodeURIComponent(c));
  return v;
}

function encodeCssUrl(value) {
  return String(value).replace(/[()'"\s]/g, c => encodeURIComponent(c));
}

export function urlStatus(url) {
  const u = String(url || '').trim();
  if (!u) return 'empty';
  if (/\{\{/.test(u)) return 'tag';
  if (/^data:image\//i.test(u)) return 'embedded';
  if (/^https:\/\//i.test(u) || /^\/\//.test(u) || /^cid:/i.test(u)) return 'ok';
  if (/^http:\/\//i.test(u)) return 'insecure';
  return 'relative';
}

export function scanImages(html) {
  const out = [];
  const src = String(html || '');

  const comments = [];
  const commentRe = /<!--[\s\S]*?-->/g;
  let m;
  while ((m = commentRe.exec(src))) comments.push([m.index, m.index + m[0].length]);
  const inComment = (i) => comments.some(([a, b]) => i >= a && i < b);

  const push = (o) => { o.id = 'i' + out.length; out.push(o); };

  const tagRe = /<([a-zA-Z][a-zA-Z0-9:_-]*)((?:"[^"]*"|'[^']*'|[^'">])*)>/g;
  while ((m = tagRe.exec(src))) {
    if (inComment(m.index)) continue;
    const name = m[1].toLowerCase();
    const attrsStart = m.index + 1 + m[1].length;
    const attrStr = m[2];
    const attrs = {};
    const attrRe = /([^\s"'>\/=]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'>]+)))?/g;
    let a;
    while ((a = attrRe.exec(attrStr))) {
      let val; let quote = '';
      if (a[2] !== undefined) { val = a[2]; quote = '"'; }
      else if (a[3] !== undefined) { val = a[3]; quote = "'"; }
      else if (a[4] !== undefined) { val = a[4]; quote = ''; }
      else continue;
      const end = attrsStart + a.index + a[0].length - (quote ? 1 : 0);
      attrs[a[1].toLowerCase()] = { val, start: end - val.length, end, quote };
    }

    if (name === 'img' && attrs.src) {
      push({
        kind: 'img', ctx: 'attr', tagStart: m.index,
        url: decodeEntities(attrs.src.val), start: attrs.src.start, end: attrs.src.end, quote: attrs.src.quote,
        alt: attrs.alt ? decodeEntities(attrs.alt.val) : null,
        altAttr: attrs.alt ? { start: attrs.alt.start, end: attrs.alt.end, quote: attrs.alt.quote } : null
      });
    }
    if (attrs.background && attrs.background.val.trim()) {
      const b = attrs.background;
      push({ kind: 'background', ctx: 'attr', tagStart: m.index, url: decodeEntities(b.val), start: b.start, end: b.end, quote: b.quote, alt: null, altAttr: null });
    }
    if (attrs.style && /url\(/i.test(attrs.style.val)) {
      const s = attrs.style;
      const urlRe = /url\(\s*(?:"([^"]*)"|'([^']*)'|([^)\s"']+))\s*\)/gi;
      let u;
      while ((u = urlRe.exec(s.val))) {
        const val = u[1] !== undefined ? u[1] : (u[2] !== undefined ? u[2] : u[3]);
        const decoded = decodeEntities(val);
        if (FONT_URL.test(decoded)) continue;
        const end = s.start + u.index + u[0].lastIndexOf(val) + val.length;
        push({ kind: 'css', ctx: 'attr', tagStart: m.index, url: decoded, start: end - val.length, end, quote: s.quote, alt: null, altAttr: null });
      }
    }
  }

  const styleRe = /<style\b[^>]*>([\s\S]*?)<\/style\s*>/gi;
  while ((m = styleRe.exec(src))) {
    if (inComment(m.index)) continue;
    const base = m.index + m[0].indexOf('>') + 1;
    const css = m[1];
    const urlRe = /url\(\s*(?:"([^"]*)"|'([^']*)'|([^)\s"']+))\s*\)/gi;
    let u;
    while ((u = urlRe.exec(css))) {
      const val = u[1] !== undefined ? u[1] : (u[2] !== undefined ? u[2] : u[3]);
      if (FONT_URL.test(val)) continue;
      const end = base + u.index + u[0].lastIndexOf(val) + val.length;
      push({ kind: 'css', ctx: 'block', tagStart: m.index, url: val, start: end - val.length, end, quote: '', alt: null, altAttr: null });
    }
  }

  out.sort((x, y) => x.start - y.start);
  out.forEach((o, i) => { o.id = 'i' + i; });
  return out;
}

export function setImageUrl(html, occ, newUrl) {
  let enc;
  if (occ.kind === 'css') {
    enc = encodeCssUrl(newUrl);
    if (occ.ctx === 'attr') enc = encodeAttrValue(enc, occ.quote);
  } else {
    enc = encodeAttrValue(newUrl, occ.quote);
  }
  return html.slice(0, occ.start) + enc + html.slice(occ.end);
}

export function setImageAlt(html, occ, alt) {
  if (occ.kind !== 'img') return html;
  if (occ.altAttr) {
    return html.slice(0, occ.altAttr.start) + encodeAttrValue(alt, occ.altAttr.quote || '"') + html.slice(occ.altAttr.end);
  }
  const at = occ.tagStart + 4;
  return html.slice(0, at) + ` alt="${encodeAttrValue(alt, '"')}"` + html.slice(at);
}

export function shortUrl(url, max = 44) {
  const u = String(url || '');
  if (u.startsWith('data:')) return __('embedded image (data URL)', 'easy-email-builder-lite');
  return u.length > max ? u.slice(0, 22) + '…' + u.slice(-(max - 23)) : u;
}

export function nodePath(el, root) {
  const parts = [];
  let cur = el;
  while (cur && cur !== root) {
    const parent = cur.parentElement;
    if (!parent) break;
    const idx = Array.from(parent.children).indexOf(cur);
    parts.unshift(idx);
    cur = parent;
  }
  return parts.join('.');
}

export function nodeByPath(root, path) {
  if (!path && path !== 0) return null;
  const parts = String(path).split('.').filter(p => p !== '');
  let cur = root;
  for (const p of parts) {
    const idx = parseInt(p, 10);
    if (!cur || !cur.children || !cur.children[idx]) return null;
    cur = cur.children[idx];
  }
  return cur;
}

function extractDoctype(html) {
  const m = String(html || '').match(/<!doctype[^>]*>/i);
  return m ? m[0] : '';
}

export function updateHtmlElement(html, path, mutate) {
  const src = String(html || '');
  const doc = new DOMParser().parseFromString(src, 'text/html');
  const target = nodeByPath(doc.body, path);
  if (!target) return src;
  mutate(target, doc);
  const doctype = extractDoctype(src);
  const htmlTag = src.match(/<html\b([^>]*)>/i);
  const bodyTag = src.match(/<body\b([^>]*)>/i);
  const htmlAttrs = htmlTag ? htmlTag[1] : '';
  const bodyAttrs = bodyTag ? bodyTag[1] : '';
  const head = doc.head ? doc.head.innerHTML : '';
  const body = doc.body ? doc.body.innerHTML : '';
  return (doctype ? doctype + '\n' : '') + `<html${htmlAttrs}><head>${head}</head><body${bodyAttrs}>${body}</body></html>`;
}

