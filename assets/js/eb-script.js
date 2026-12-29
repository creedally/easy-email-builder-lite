import EBBuilder from './class-eb-builder.js';

document.addEventListener('DOMContentLoaded', () => {
  const root = document.getElementById('eb-app');
  if (!root) return;

  const builder = new EBBuilder(window.EEBLITE_DATA || {});
  builder.init();

  window.EEBLiteBuilder = builder;
});
