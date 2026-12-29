import EBEmailSettings from './class-eb-email-settings.js';

document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('.eb-settings');
  if (!root) return;

  new EBEmailSettings(root, window.EEBLITE_EMAIL_SETTINGS || {});
});
