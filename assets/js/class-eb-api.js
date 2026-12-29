import { __, sprintf } from './eb-i18n.js';

export default class EBApi {
  constructor(config) {
    this.config = config || {};
  }

  async request(path, opts = {}) {
    opts.headers = Object.assign({ 'Content-Type': 'application/json', 'X-WP-Nonce': this.config.nonce }, opts.headers || {});
		const r = await fetch(this.config.restUrl + path, opts);
    if (!r.ok) {
      const body = await r.json().catch(() => ({}));
      const err = new Error(body.message || sprintf(
        /* translators: %d: HTTP status code. */
        __('Request failed (%d)', 'easy-email-builder-lite'), r.status));
      err.status = r.status;
      err.code = body.code;
      err.data = body.data || null;
      throw err;
    }
    return r.json();
  }

  createTemplate(payload) {
    return this.request('/templates', { method: 'POST', body: JSON.stringify(payload) });
  }

  updateTemplate(id, payload) {
    return this.request('/templates/' + id, { method: 'PUT', body: JSON.stringify(payload) });
  }

  createCategory(name) {
    return this.request('/categories', { method: 'POST', body: JSON.stringify({ name }) });
  }

  listRevisions(templateId) {
    return this.request('/templates/' + templateId + '/revisions');
  }

  restoreRevision(templateId, revisionId) {
    return this.request('/templates/' + templateId + '/revisions/' + revisionId + '/restore', { method: 'POST' });
  }

  validateHtml(html) {
    return this.request('/import/validate', { method: 'POST', body: JSON.stringify({ html }) });
  }

  preview(payload) {
    return this.request('/preview', { method: 'POST', body: JSON.stringify(payload) });
  }

  wcProducts(search) {
    return this.request('/wc/products?search=' + encodeURIComponent(search || ''));
  }

  wcProduct(id) {
    return this.request('/wc/products/' + id);
  }

  wcCoupons(search) {
    return this.request('/wc/coupons?search=' + encodeURIComponent(search || ''));
  }

  wcStore() {
    return this.request('/wc/store');
  }
}
