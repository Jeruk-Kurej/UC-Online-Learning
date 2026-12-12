// --- Public business directory: tabs, filters, province → city dropdown, AJAX list ---
// Imported by app.js on pages with [data-business-directory]; Alpine starts after this module has run.
// `state` comes from BusinessController::directoryState(): viewType, isPending, provinceCityMap, selectedProvince,
// selectedCity, availableCities.

import ajaxList from '../lib/ajax-list';

function businessDirectory(state) {
    return {
        ...ajaxList({
            loadingKey: 'isLoading',
            resetForm: false,
            clearFields: 'input[type=search], input[type=text], select',
            clearState: ['selectedProvince', 'selectedCity'],
        }),
        viewType: state.viewType,
        isPending: state.isPending,
        availableCities: state.availableCities,

        // --- Tabs: Entrepreneurs is not highlighted while ?status=pending is open ---
        isActiveTab(type) {
            return this.viewType === type && !(type === 'entrepreneur' && this.isPending);
        },

        // --- Dependent dropdown: cities of the chosen province ---
        provinceCityMap: state.provinceCityMap,
        selectedProvince: state.selectedProvince,
        selectedCity: state.selectedCity,

        get filteredCities() {
            if (!this.selectedProvince) return [];
            return this.provinceCityMap[this.selectedProvince] || [];
        },

        updateType(type, url, pending = false) {
            this.viewType = type;
            this.isPending = pending;
            this.updateList(url);
        },
    };
}

window.Alpine.data('businessDirectory', businessDirectory);
