import './bootstrap';

const moneyInputs = [...document.querySelectorAll('[data-money-input]')];

const formatMoneyInput = (input, value, fromCanonical = false) => {
    const decimalPlaces = Number(input.dataset.moneyDecimals ?? 0);
    const cleanValue = fromCanonical
        ? value.replace(/[^\d.]/g, '')
        : value.replace(/[^\d,]/g, '');
    const decimalSeparator = fromCanonical ? '.' : ',';
    const [integerPart = '', ...fractionParts] = cleanValue.split(decimalSeparator);
    const integer = integerPart.replace(/^0+(?=\d)/, '');
    const fraction = decimalPlaces > 0
        ? fractionParts.join('').slice(0, decimalPlaces)
        : '';
    const groupedInteger = integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const showFraction = fractionParts.length > 0
        && decimalPlaces > 0
        && !(fromCanonical && /^0*$/.test(fraction));

    return groupedInteger + (showFraction
        ? `,${fraction}`
        : '');
};

const formatInputValue = (input, fromCanonical = false) => {
    const oldValue = input.value;
    const oldPosition = input.selectionStart ?? oldValue.length;
    const significantCharsBeforeCaret = oldValue
        .slice(0, oldPosition)
        .replace(/[^\d,]/g, '').length;

    input.value = formatMoneyInput(input, oldValue, fromCanonical);

    if (document.activeElement === input) {
        let position = 0;
        let significantChars = 0;
        while (position < input.value.length && significantChars < significantCharsBeforeCaret) {
            if (/[\d,]/.test(input.value[position])) {
                significantChars++;
            }
            position++;
        }
        input.setSelectionRange(position, position);
    }
};

moneyInputs.forEach((input) => {
    formatInputValue(input, true);
    input.addEventListener('input', () => formatInputValue(input));
});

const costPriceInput = document.querySelector('[data-cost-price]');
const salePriceInput = document.querySelector('[data-sale-price]');
const profitOutput = document.querySelector('[data-menu-profit]');

const updateMenuProfit = () => {
    if (!costPriceInput || !salePriceInput || !profitOutput) {
        return;
    }

    const parseMoney = (value) => {
        const normalized = value.replace(/\./g, '').replace(',', '.');
        return normalized === '' ? null : Number(normalized);
    };
    const costPrice = parseMoney(costPriceInput.value);
    const salePrice = parseMoney(salePriceInput.value);

    profitOutput.value = costPrice === null || salePrice === null
        ? ''
        : new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(salePrice - costPrice);
};

costPriceInput?.addEventListener('input', updateMenuProfit);
salePriceInput?.addEventListener('input', updateMenuProfit);
updateMenuProfit();

document.querySelectorAll('form').forEach((form) => {
    form.addEventListener('submit', () => {
        form.querySelectorAll('[data-money-input]').forEach((input) => {
            input.value = input.value.replace(/\./g, '').replace(',', '.');
        });
    });
});
