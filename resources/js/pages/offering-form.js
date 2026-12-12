import { searchableSelect } from '../lib/tom-select';

// --- Price type ---

export default function initOfferingForm() {
    const priceTypeSelect = document.getElementById('price_type');
    const priceInput = document.getElementById('price');

    if (!priceTypeSelect || !priceInput) {
        return;
    }

    const handlePriceTypeChange = (value) => {
        if (value === 'unspecified' || value === 'customize') {
            priceInput.value = '';
            priceInput.disabled = true;
            priceInput.required = false;
            priceInput.placeholder = value === 'unspecified' ? 'No price shown' : 'Depends on the order';
        } else {
            priceInput.disabled = false;
            priceInput.required = true;
            priceInput.placeholder = priceInput.dataset.fixedPlaceholder;
        }
    };

    const ts = searchableSelect(priceTypeSelect, { placeholder: 'Choose one' });

    ts.on('change', (val) => handlePriceTypeChange(val));
    handlePriceTypeChange(ts.getValue());
}
