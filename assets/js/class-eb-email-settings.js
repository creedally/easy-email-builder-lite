import { __ } from './eb-i18n.js';

export default class EBEmailSettings {
constructor(root, config) {
    this.root = root;
    this.config = config || {};
    this.notifications = root.querySelector('.eb-settings__notifications');
    this.saveButton = root.querySelector('#eb-save-settings');
    this.bindPlatformToggles();
    this.bindItemToggles();
    this.bindTemplateSelects();
    this.bindSave();
  }

  bindPlatformToggles() {
    [['#eb-woocommerce-toggle', '#eb-woocommerce-templates'], ['#eb-cf7-toggle', '#eb-cf7-settings']].forEach(([toggleSel, listSel]) => {
      const toggle = this.root.querySelector(toggleSel);
      const list = this.root.querySelector(listSel);
      if (!toggle || !list) return;

      const sync = () => {
        this.setActionsDisabled(list, !toggle.checked);
      };
      toggle.addEventListener('change', sync);
      sync();
    });
  }

  bindItemToggles() {
    this.root.querySelectorAll('.eb-item-toggle').forEach((checkbox) => {
      checkbox.addEventListener('change', () => this.toggleTemplateActions(checkbox));
    });
  }

  toggleTemplateActions(checkbox) {
    const item = checkbox.closest('.eb-template-card');
    const actions = item ? item.querySelector('.eb-template-card__foot') : null;
    if (actions) {
      this.setActionsDisabled(actions, !checkbox.checked);
    }
  }

  setActionsDisabled(actions, disabled) {
    actions.querySelectorAll('.eb-template-select').forEach((select) => {
      select.disabled = disabled;
    });

    actions.querySelectorAll('.eb-settings__button').forEach((button) => {
      button.setAttribute('aria-disabled', disabled ? 'true' : 'false');
      if (disabled) {
        button.setAttribute('tabindex', '-1');
      } else {
        button.removeAttribute('tabindex');
      }
    });
  }

  bindTemplateSelects() {
    this.root.querySelectorAll('.eb-template-select').forEach((select) => {
      select.addEventListener('change', () => this.updateTemplateActionButton(select));
    });
  }

  updateTemplateActionButton(select) {
    const actions = select.closest('.eb-template-card__foot');
    const button = actions ? actions.querySelector('.eb-action-btn') : null;
    if (!button) return;

    if (button.getAttribute('aria-disabled') === 'true') return;

    const baseUrl = button.dataset.baseUrl;
    if (select.value) {
      button.href = baseUrl + (baseUrl.indexOf('?') !== -1 ? '&' : '?') + 'template_id=' + encodeURIComponent(select.value);
      button.textContent = button.dataset.editLabel;
    } else {
      button.href = baseUrl;
      button.textContent = button.dataset.createLabel;
    }
  }

  collect() {
    const isChecked = (selector) => {
      const el = this.root.querySelector(selector);
      return el && el.checked ? 1 : 0;
    };

    const wordpress = {};
    let wordpressEnabled = 0;
    this.root.querySelectorAll('.eb-item-toggle').forEach((checkbox) => {
      const source = checkbox.name.replace(/^eeblite_/, '');
      wordpress[source] = checkbox.checked ? 1 : 0;
      if (checkbox.checked) wordpressEnabled = 1;

      const select = this.root.querySelector('.eb-template-select[data-source="' + source + '"]');
      wordpress[source + '_id'] = select && select.value ? parseInt(select.value, 10) : 0;
    });

    return {
      wordpress_enabled: wordpressEnabled,
      woocommerce_enabled: isChecked('#eb-woocommerce-toggle'),
      cf7_enabled: isChecked('#eb-cf7-toggle'),
      wordpress
    };
  }

  bindSave() {
    if (!this.saveButton) return;
    this.saveButton.addEventListener('click', () => this.save());
  }

  async save() {
    this.saveButton.disabled = true;
    this.saveButton.textContent = __('Saving...', 'easy-email-builder-lite');

    try {
      const response = await fetch(this.config.restUrl + '/settings', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.config.nonce },
        body: JSON.stringify({ settings: this.collect() })
      });

      const body = await response.json().catch(() => ({}));
      if (!response.ok) {
        throw new Error(body.message || __('Something went wrong while saving.', 'easy-email-builder-lite'));
      }

      this.applySaved(body && body.settings);
      this.notify(__('Settings saved.', 'easy-email-builder-lite'));
    } catch (error) {
      this.notify(error.message || __('The request failed.', 'easy-email-builder-lite'), 'error');
    } finally {
      this.saveButton.disabled = false;
      this.saveButton.textContent = __('Save Changes', 'easy-email-builder-lite');
    }
  }

  // Shows what was stored, so a template that no longer exists does not look assigned.
  applySaved(settings) {
    const stored = settings && settings.wordpress;
    if (!stored) return;
    this.root.querySelectorAll('.eb-template-select').forEach((select) => {
      const id = String(stored[select.dataset.source + '_id'] || '');
      if (select.value !== id) {
        select.value = id;
        this.updateTemplateActionButton(select);
      }
    });
  }

  notify(message, type = 'success') {
    if (!this.notifications || !message) return;

    this.notifications.innerHTML = '';
    const notification = document.createElement('div');
    notification.className = 'eb-notification eb-notification--' + type;
    notification.setAttribute('role', type === 'error' ? 'alert' : 'status');
    notification.textContent = message;
    this.notifications.appendChild(notification);
  }
}
