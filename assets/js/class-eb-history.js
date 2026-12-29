export default class EBHistory {
  constructor(state, maxEntries = 60) {
    this.state = state;
    this.maxEntries = maxEntries;
    this.stack = [];
    this.index = -1;
    this.onChange = null;
  }

  push() {
    const snapshot = this.state.snapshot();
    if (snapshot === this.stack[this.index]) return;
    this.stack = this.stack.slice(0, this.index + 1);
    this.stack.push(snapshot);
    if (this.stack.length > this.maxEntries) this.stack.shift();
    this.index = this.stack.length - 1;
    if (this.onChange) this.onChange();
  }

  canUndo() { return this.index > 0; }
  canRedo() { return this.index < this.stack.length - 1; }

  undo() {
    if (!this.canUndo()) return false;
    this.index--;
    this.state.restore(this.stack[this.index]);
    if (this.onChange) this.onChange();
    return true;
  }

  redo() {
    if (!this.canRedo()) return false;
    this.index++;
    this.state.restore(this.stack[this.index]);
    if (this.onChange) this.onChange();
    return true;
  }
}
