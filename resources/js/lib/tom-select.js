// --- Searchable select: the Tom Select settings every select of the site shares ---
// searchableSelect(element, { placeholder, ...more }) returns the TomSelect instance.

import TomSelect from 'tom-select/dist/js/tom-select.complete.js';

export function searchableSelect(element, options = {}) {
    return new TomSelect(element, { create: false, searchField: ['text'], ...options });
}
