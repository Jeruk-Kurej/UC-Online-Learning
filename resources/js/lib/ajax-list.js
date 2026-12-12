// --- Filterable list that reloads its results over AJAX ---

export default function ajaxList({
    loadingKey = 'isSubmitting',
    restoreOnBack = true,
    scrollOnPage = true,
    resetForm = true,
    clearFields = 'input, select',
    keep = {},
    clearState = [],
} = {}) {
    return {
        [loadingKey]: false,
        debounceTimer: null,

        init() {
            if (restoreOnBack) {
                window.addEventListener('popstate', () => {
                    this.updateList(window.location.href, false);
                });
            }
        },

        paginate(url) {
            this.updateList(url, true, scrollOnPage);
        },

        updateList(url = null, pushState = true, shouldScroll = false) {
            this[loadingKey] = true;
            if (!url) {
                const form = this.$refs.filterForm;
                if (!form) {
                    console.error('filterForm ref not found!');
                    this[loadingKey] = false;
                    return;
                }
                const params = new URLSearchParams(new FormData(form));
                url = `${form.action}?${params.toString()}`;
            }

            fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then((res) => {
                    if (!res.ok) {
                        console.error('AJAX error:', res.status, res.url);
                    }
                    return res.text();
                })
                .then((html) => {
                    const list = this.$refs.container;
                    if (list) {
                        list.innerHTML = html;
                    }
                    if (pushState) window.history.pushState({}, '', url);
                    this[loadingKey] = false;
                    if (shouldScroll) {
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    }
                })
                .catch((err) => {
                    console.error('Fetch failed:', err);
                    this[loadingKey] = false;
                });
        },

        submitDebounced() {
            if (this.debounceTimer) clearTimeout(this.debounceTimer);
            this.debounceTimer = setTimeout(() => this.updateList(), 500);
        },

        resetFilters() {
            const form = this.$refs.filterForm;
            for (const key of clearState) this[key] = '';
            if (resetForm) form.reset();
            form.querySelectorAll(clearFields).forEach((field) => {
                field.value = Object.hasOwn(keep, field.name) ? this[keep[field.name]] : '';
            });
            this.updateList();
        },
    };
}
