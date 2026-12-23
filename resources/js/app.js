import './bootstrap';
import { LedgerMotion } from './bank/LedgerMotion';
import { RequestFeedback } from './bank/RequestFeedback';

document.addEventListener('alpine:init', () => LedgerMotion.register(window.Alpine));
document.addEventListener('livewire:init', () => RequestFeedback.register(window.Livewire));

window.maskPhoneNumber = function (value) {
    return value.replace(/[^0-9]/g, '').length > 10 ? '(99) 99999-9999' : '(99) 9999-9999';
}

window.addEventListener('open-document', (event) => {
    const link = document.createElement('a');
    link.href = event.detail[0].url;
    // link.download = '';
    link.target = '_blank';
    link.click();
});

window.documentMask = function (value) {
    const cleanValue = value.toString().replace(/[^\d]/g, '');

    const limitedValue = cleanValue.slice(0, 14);

    if (limitedValue.length <= 11) {
        if (limitedValue.length <= 3) {
            return limitedValue;
        } else if (limitedValue.length <= 6) {
            return limitedValue.replace(/^(\d{3})(\d{0,3})/, '$1.$2');
        } else if (limitedValue.length <= 9) {
            return limitedValue.replace(/^(\d{3})(\d{3})(\d{0,3})/, '$1.$2.$3');
        } else {
            return limitedValue.replace(/^(\d{3})(\d{3})(\d{3})(\d{0,2})/, '$1.$2.$3-$4');
        }
    } else {
        if (limitedValue.length <= 2) {
            return limitedValue;
        } else if (limitedValue.length <= 5) {
            return limitedValue.replace(/^(\d{2})(\d{0,3})/, '$1.$2');
        } else if (limitedValue.length <= 8) {
            return limitedValue.replace(/^(\d{2})(\d{3})(\d{0,3})/, '$1.$2.$3');
        } else if (limitedValue.length <= 12) {
            return limitedValue.replace(/^(\d{2})(\d{3})(\d{3})(\d{0,4})/, '$1.$2.$3/$4');
        } else {
            return limitedValue.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{0,2})/, '$1.$2.$3/$4-$5');
        }
    }
}

window.moneyMask = function (value, maxIntegers) {
    if (value || Number.isInteger(value)) {
        const cleanValue = value.toString().replace(/[^\d]/g, '');

        const limitedValue = cleanValue.slice(0, maxIntegers);

        return limitedValue
            .replace(/(\d{1,})(\d{2})$/, '$1,$2')
            .replace(/(?=(\d{3})+(\D))\B/g, '.');
    }
    return '';
}

window.uuidMask = function (value) {
    const cleanValue = value.replace(/[^a-fA-F0-9]/g, '').toLowerCase().slice(0, 32);

    let result = '';
    for (let i = 0; i < cleanValue.length; i++) {
        if (i === 8 || i === 12 || i === 16 || i === 20) {
            result += '-';
        }
        result += cleanValue[i];
    }
    return result;
}
