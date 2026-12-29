import { __, _n, sprintf } from '@wordpress/i18n';

const ENTITIES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

// Escapes a translated text for use inside HTML.
const esc = (text) => String(text).replace(/[&<>"']/g, c => ENTITIES[c]);

export { __, _n, sprintf, esc };
