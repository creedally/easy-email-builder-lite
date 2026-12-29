export default class EBState {
  constructor() {
    this.mode = 'blocks';
    this.html = '';
    this.blocks = [];
    this.selectedId = null;
    this.design = { width: 600, font: 'Arial, Helvetica, sans-serif', bg: '#F0F2F5' };
    this.currentTemplateId = 0;
  }

  locate(id, list) {
    list = list || this.blocks;
    for (let i = 0; i < list.length; i++) {
      const b = list[i];
      if (b.id === id) return { list, index: i };
      if (b.type === 'section') {
        for (const col of b.props.columns) {
          const found = this.locate(id, col.blocks);
          if (found) return found;
        }
      } else if (b.type === 'group') {
        const found = this.locate(id, b.props.blocks);
        if (found) return found;
      }
    }
    return null;
  }

  getBlock(id) {
    const l = this.locate(id);
    return l ? l.list[l.index] : null;
  }

  safeClone(value, seen, depth) {
    if (typeof value === 'function' || typeof value === 'symbol') return undefined;
    if (value === null || typeof value !== 'object') return value;
    seen = seen || new WeakSet();
    depth = depth || 0;
    if (depth > 24 || seen.has(value)) return null;
    seen.add(value);
    let out;
    if (Array.isArray(value)) {
      out = value.map(item => this.safeClone(item, seen, depth + 1));
    } else {
      out = {};
      Object.keys(value).forEach(key => { out[key] = this.safeClone(value[key], seen, depth + 1); });
    }
    seen.delete(value);
    return out;
  }

  snapshot() {
    return JSON.stringify(this.safeClone({ mode: this.mode, html: this.html, blocks: this.blocks, design: this.design }));
  }

  restore(dataOrString) {
    const d = typeof dataOrString === 'string' ? JSON.parse(dataOrString) : dataOrString;
    this.mode = d.mode === 'html' ? 'html' : 'blocks';
    this.html = typeof d.html === 'string' ? d.html : '';
    this.blocks = d.blocks || [];
    this.design = Object.assign(this.design, d.design || {});
    this.selectedId = null;
  }

}
