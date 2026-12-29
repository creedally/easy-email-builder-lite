import { __ } from './eb-i18n.js';

const START_DISTANCE = 5;
const SCROLL_EDGE = 60;
const NO_DRAG = 'button, input, textarea, select, [contenteditable="true"]';

/**
 * Mouse dragging for every draggable item in the builder.
 *
 * Browsers always show their own arrow during built-in drag and drop, so the
 * closed hand is only possible when the page follows the mouse itself. The usual
 * drag events are still sent, so items and drop areas listen for them as normal.
 * Touch screens keep the browser's own dragging.
 */
export default class EBDrag {
  constructor(root, onCancel) {
    this.root = root;
    this.onCancel = onCancel;
    this.source = null;
    this.active = false;
    this.touch = false;
  }

  bind() {
    this.root.addEventListener('pointerdown', e => this.press(e), true);
    this.root.addEventListener('dragstart', e => {
      if (!e.isTrusted || this.touch || !e.target.closest) return;
      if (e.target.closest('[draggable="true"]')) { e.preventDefault(); e.stopPropagation(); }
    }, true);
    document.addEventListener('pointermove', e => this.move(e));
    document.addEventListener('pointerup', e => this.release(e));
    document.addEventListener('pointercancel', () => this.finish(false));
    window.addEventListener('blur', () => this.finish(false));
    document.addEventListener('selectstart', e => { if (this.source) e.preventDefault(); });
    document.addEventListener('keydown', e => {
      if (this.active && e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); this.finish(false); }
    }, true);
  }

  press(e) {
    this.touch = e.pointerType === 'touch';
    if (this.touch || e.button !== 0 || e.target.closest(NO_DRAG)) return;
    this.source = e.target.closest('[draggable="true"]');
    this.x = this.startX = e.clientX;
    this.y = this.startY = e.clientY;
  }

  send(type, target) {
    return target.dispatchEvent(new DragEvent(type, {
      bubbles: true, cancelable: true, clientX: this.x, clientY: this.y, dataTransfer: this.data
    }));
  }

  move(e) {
    if (!this.source) return;
    if (e.pointerType === 'mouse' && !(e.buttons & 1)) { this.finish(false); return; }
    this.x = e.clientX;
    this.y = e.clientY;
    if (!this.active) {
      if (Math.hypot(this.x - this.startX, this.y - this.startY) < START_DISTANCE) return;
      if (!this.start()) return;
    }
    this.over();
  }

  start() {
    this.data = new DataTransfer();
    if (!this.send('dragstart', this.source)) { this.source = null; return false; }
    this.active = true;
    document.body.classList.add('eeblite-dragging');
    const name = this.source.querySelector('.block-label, .block-chip > span, .block-list-label');
    this.ghost = document.createElement('div');
    this.ghost.className = 'drag-ghost';
    this.ghost.textContent = (name && name.firstChild ? name.firstChild.textContent.trim() : '') || __('Move', 'easy-email-builder-lite');
    this.root.appendChild(this.ghost);
    this.scroll();
    return true;
  }

  over() {
    this.ghost.style.transform = `translate(${this.x + 14}px, ${this.y + 14}px)`;
    this.target = document.elementFromPoint(this.x, this.y);
    this.accepted = !!this.target && !this.send('dragover', this.target);
    if (!this.accepted) this.onCancel();
  }

  // Scrolls the email or block list while an item is held near its top or bottom edge.
  scroll() {
    if (!this.active) return;
    const box = this.target && this.target.closest('.canvas-wrap, .eb-drawer-body');
    if (box) {
      const rect = box.getBoundingClientRect();
      const up = this.y - rect.top;
      const down = rect.bottom - this.y;
      const step = up < SCROLL_EDGE ? -10 : (down < SCROLL_EDGE ? 10 : 0);
      const before = box.scrollTop;
      if (step) box.scrollTop += step;
      if (box.scrollTop !== before) this.over();
    }
    requestAnimationFrame(() => this.scroll());
  }

  release(e) {
    if (this.active) {
      this.x = e.clientX;
      this.y = e.clientY;
      this.over();
      // The click that follows a drag must not also select or add a block.
      const stop = c => { c.preventDefault(); c.stopPropagation(); };
      window.addEventListener('click', stop, { capture: true, once: true });
      setTimeout(() => window.removeEventListener('click', stop, true), 0);
    }
    this.finish(true);
  }

  finish(drop) {
    const { source, active, target, accepted } = this;
    this.source = null;
    this.target = null;
    this.active = false;
    if (!active) return;
    document.body.classList.remove('eeblite-dragging');
    this.ghost.remove();
    if (drop && accepted && target) this.send('drop', target);
    this.send('dragend', source);
    this.onCancel();
  }
}
