import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';

class EBSettings {
  constructor(root) {
    this.root = root;
    this.bindDeleteConfirm();
    this.bindCategoryAutoSubmit();
    this.bindBulkActions();
  }

  bindDeleteConfirm() {
    this.root.querySelectorAll('[data-confirm]').forEach(el => {
      el.addEventListener('click', async (e) => {
        e.preventDefault();
        const res = await Swal.fire({
          icon: 'warning',
          title: 'Are you sure?',
          text: el.dataset.confirm || 'Are you sure?',
          showCancelButton: true,
          confirmButtonText: 'Yes, continue',
          cancelButtonText: 'Cancel',
          confirmButtonColor: '#D6483F',
          cancelButtonColor: '#6B7280',
          reverseButtons: true,
          focusCancel: true
        });
        if (res.isConfirmed) {
          window.location.href = el.href;
        }
      });
    });
  }

  bindCategoryAutoSubmit() {
    const select = this.root.querySelector('select[name="cat"]');
    if (select && select.form) {
      select.addEventListener('change', () => select.form.submit());
    }
  }

  bindBulkActions() {
    this.root.querySelectorAll('form.eb-bulk-form').forEach(form => {
      const selects = Array.from(form.querySelectorAll('select[name="bulk_action"]'));
      const applyButtons = Array.from(form.querySelectorAll('button.action'));
      const selectAll = form.querySelector('.column-cb input[type="checkbox"]');
      const rowBoxes = () => Array.from(form.querySelectorAll('tbody .check-column input[type="checkbox"]'));

      const syncApply = () => {
        const action = selects[0] ? selects[0].value : '-1';
        const hasSelection = rowBoxes().some(box => box.checked);
        applyButtons.forEach(button => {
          button.disabled = action === '-1' || !hasSelection;
        });
      };

      const syncSelectAll = () => {
        if (!selectAll) return;
        const boxes = rowBoxes();
        const checked = boxes.filter(box => box.checked).length;
        selectAll.checked = boxes.length > 0 && checked === boxes.length;
        selectAll.indeterminate = checked > 0 && checked < boxes.length;
      };

      selects.forEach(select => {
        select.addEventListener('change', () => {
          selects.forEach(other => { other.value = select.value; });
          syncApply();
        });
      });

      if (selectAll) {
        selectAll.addEventListener('change', () => {
          rowBoxes().forEach(box => { box.checked = selectAll.checked; });
          syncApply();
        });
      }

      rowBoxes().forEach(box => {
        box.addEventListener('change', () => {
          syncSelectAll();
          syncApply();
        });
      });

      form.addEventListener('submit', async (e) => {
        const action = selects[0] ? selects[0].value : '-1';
        const count = rowBoxes().filter(box => box.checked).length;
        if (action === '-1' || !count) {
          e.preventDefault();
          return;
        }
        e.preventDefault();
        const option = selects[0].selectedOptions[0];
        const source = option && option.dataset.bulkConfirm
          ? { confirmDelete: option.dataset.bulkConfirm, confirmDeletePlural: option.dataset.bulkConfirmPlural }
          : form.dataset;
        const template = (count === 1 ? source.confirmDelete : (source.confirmDeletePlural || source.confirmDelete)) || 'Are you sure you want to proceed with %d items?';
        const res = await Swal.fire({
          icon: 'warning',
          title: 'Are you sure?',
          text: template.replace('%d', String(count)),
          showCancelButton: true,
          confirmButtonText: 'Yes, continue',
          cancelButtonText: 'Cancel',
          confirmButtonColor: '#D6483F',
          cancelButtonColor: '#6B7280',
          reverseButtons: true,
          focusCancel: true
        });
        if (res.isConfirmed) {
          form.submit();
        }
      });

      syncSelectAll();
      syncApply();
    });
  }
}

document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('.wrap');
  if (!root || !root.querySelector('.wp-list-table')) return;
  new EBSettings(root);
});
