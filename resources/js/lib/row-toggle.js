// --- Admin list buttons that change one row in place: a form with data-row-toggle="status" or "featured" posts over fetch ---
// Without scripts the same form posts normally and the page reloads. The row is the closest [data-user-row]; it carries data-visible.

import showFeatured from './featured-button';
import { readJsonOrThrow, sendJson } from './json-request';

function showVisibility(row, visible) {
    row.dataset.visible = visible ? '1' : '0';

    const badge = row.querySelector('[data-visibility-badge]');
    if (badge) {
        badge.textContent = visible ? 'Visible' : 'Hidden';
        badge.classList.toggle('badge-success', visible);
        badge.classList.toggle('badge-neutral', !visible);
    }

    const button = row.querySelector('[data-status-button]');
    if (button) {
        button.textContent = visible ? 'Hide' : 'Show';
        button.classList.toggle('btn-danger-outline', visible);
        button.classList.toggle('btn-secondary', !visible);
    }
}

function showFeaturedAvailability(row) {
    const button = row.querySelector('[data-featured-button]');
    if (!button) return;

    const visible = row.dataset.visible === '1';
    button.disabled = !visible;
    if (visible) {
        button.removeAttribute('title');
    } else {
        button.title = 'Only visible records can be featured';
    }
}

function updateCounter({ selector, fallback }, featured) {
    const counter = document.querySelector(selector);
    if (!counter) return;

    const count = parseInt(counter.textContent, 10);
    const current = Number.isNaN(count) ? fallback : count;
    counter.textContent = featured ? current + 1 : Math.max(0, current - 1);
}

const userToggle = {
    notify: (message, type) => window.showToast(message, type),
    onError(error) {
        window.showToast(
            typeof error?.message === 'string' && error.success === false
                ? error.message
                : 'Could not save the change. Try again.',
            'error',
        );
    },
};

export async function submitToggle(button, url, { counter, notify, onError, requireSuccess }, row = null) {
    if (!row && button.disabled) return;
    button.disabled = true;

    try {
        const data = await readJsonOrThrow(
            await sendJson(url, 'POST', undefined, { 'X-Requested-With': 'XMLHttpRequest' }),
        );
        if (requireSuccess && !data.success) {
            notify(data.message || 'An error occurred.', 'error');
            return;
        }

        const changesVisibility = button.hasAttribute('data-status-button');
        if (changesVisibility) showVisibility(row, data.is_visible);
        const feature = row ? row.querySelector('[data-featured-button]') : button;
        if (feature) showFeatured(feature, data.is_featured);
        if (changesVisibility) showFeaturedAvailability(row);
        if (counter) updateCounter(counter, data.is_featured);
        notify(data.message, 'success');
        if (row) window.dispatchEvent(new CustomEvent('ajax-update-stats'));
    } catch (error) {
        onError(error);
    } finally {
        button.disabled = false;
        if (row) showFeaturedAvailability(row);
    }
}

export default function registerRowToggles() {
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (form instanceof HTMLFormElement && form.dataset.rowToggle) {
            event.preventDefault();
            submitToggle(form.querySelector('button'), form.action, userToggle, form.closest('[data-user-row]'));
        }
    });
}
