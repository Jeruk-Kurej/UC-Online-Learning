// --- Admin business list: filters and AJAX list, status modal, featured toggle ---
// Imported by app.js on pages with [data-business-admin]; Alpine starts after this module has run.

import ajaxList from '../lib/ajax-list';
import showFeatured from '../lib/featured-button';
import { readJsonOrThrow, sendJson } from '../lib/json-request';

function businessAdminList() {
    return {
        ...ajaxList({ restoreOnBack: false, keep: { type: 'viewType' } }),
        showImportModal: false,
        viewType: '',

        // --- Status dialog: row data travels as JSON to avoid inline JavaScript ---
        showStatusModal: false,
        review: {},
        openStatusModal(payload) {
            this.review = JSON.parse(payload);
            this.review.reason ||= '';
            this.showStatusModal = true;
        },
        switchType(type) {
            this.viewType = type;
            const typeInput = this.$refs.filterForm.querySelector('[name=type]');
            if (typeInput) typeInput.value = type;
            const searchInput = this.$refs.filterForm.querySelector('[name=search]');
            if (searchInput) searchInput.value = '';
            this.updateList();
        },
    };
}

// --- Featured toggle over AJAX: one request at a time per button, the new state comes from the server ---
function notify(message, type) {
    window.dispatchEvent(new CustomEvent('notify', { detail: { message, type } }));
}

document.addEventListener('submit', function (e) {
    const form = e.target;
    if (!form || !form.classList.contains('toggle-featured-form')) return;
    e.preventDefault();

    const button = form.querySelector('button');
    if (!button || button.disabled) return;
    button.disabled = true;

    sendJson(form.action, 'POST', undefined, { 'X-Requested-With': 'XMLHttpRequest' })
        .then(readJsonOrThrow)
        .then((data) => {
            showFeatured(button, data.is_featured);

            const countEl = document.querySelector('.featured-count');
            if (countEl) {
                const currentCount = parseInt(countEl.textContent, 10) || 0;
                countEl.textContent = data.is_featured ? currentCount + 1 : Math.max(0, currentCount - 1);
            }

            notify(data.message, 'success');
        })
        .catch((error) => {
            notify(error?.message || 'The change could not be saved. Check your connection and try again.', 'error');
        })
        .finally(() => {
            button.disabled = false;
        });
});

window.Alpine.data('businessAdminList', businessAdminList);
