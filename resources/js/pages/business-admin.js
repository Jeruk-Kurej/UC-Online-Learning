// --- Admin business list: filters and AJAX list, status modal, featured toggle ---
// Imported by app.js on pages with [data-business-admin]; Alpine starts after this module has run.

import ajaxList from '../lib/ajax-list';
import { submitToggle } from '../lib/row-toggle';
import showToast from '../lib/show-toast';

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

// --- Featured toggle ---

const businessToggle = {
    counter: { selector: '.featured-count', fallback: 0 },
    notify: showToast,
    onError(error) {
        showToast(error?.message || 'The change could not be saved. Check your connection and try again.', 'error');
    },
};

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!form.classList.contains('toggle-featured-form')) return;
    event.preventDefault();

    const button = form.querySelector('button');
    if (button) submitToggle(button, form.action, businessToggle);
});

window.Alpine.data('businessAdminList', businessAdminList);
