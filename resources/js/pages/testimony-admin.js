// --- Admin testimonies: AJAX list and the star button that features a testimony on the home page ---
// Imported by app.js on pages with [data-testimony-admin]; Alpine starts after this module has run.
// <button data-testimony-featured-toggle="{toggle URL}">

import ajaxList from '../lib/ajax-list';
import { submitToggle } from '../lib/row-toggle';

function notify(message, type) {
    if (window.showToast) window.showToast(message, type);
    else if (type === 'error') alert(message);
}

const testimonyToggle = {
    counter: { selector: '#stat-featured-testimonies', fallback: NaN },
    requireSuccess: true,
    notify,
    onError(error) {
        console.error('Error toggling featured status:', error);
        notify(error.message || 'An error occurred. Please try again.', 'error');
    },
};

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-testimony-featured-toggle]');
    if (button) submitToggle(button, button.dataset.testimonyFeaturedToggle, testimonyToggle);
});

window.Alpine.data('testimonyAdminList', ajaxList);
