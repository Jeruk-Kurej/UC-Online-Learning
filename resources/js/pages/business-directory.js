// --- Public business directory: tabs, filters, province → city dropdown, AJAX list ---
// Imported by app.js on pages with [data-business-directory]; Alpine starts after this module has run.
// `state` comes from VentureDirectoryController::directoryState(): viewType, provinceCityMap, selectedProvince, selectedCity,
// availableCities.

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
        availableCities: state.availableCities,

        // --- Tabs ---
        isActiveTab(type) {
            return this.viewType === type;
        },

        // --- Dependent dropdown: cities of the chosen province ---
        provinceCityMap: state.provinceCityMap,
        selectedProvince: state.selectedProvince,
        selectedCity: state.selectedCity,

        get filteredCities() {
            if (!this.selectedProvince) return [];
            return this.provinceCityMap[this.selectedProvince] || [];
        },

        updateType(type, url) {
            this.viewType = type;
            this.updateList(url);
        },
    };
}

window.Alpine.data('businessDirectory', businessDirectory);
