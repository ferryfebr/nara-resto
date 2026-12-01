import './bootstrap';
import './rawbt';
import '@fontsource/inter/400.css';
import '@fontsource/inter/500.css';
import '@fontsource/inter/600.css';
import '@fontsource/inter/700.css';
import '@fontsource/playfair-display/600.css';

document.querySelectorAll('[data-auto-dismiss]').forEach((el) => {
    window.setTimeout(() => {
        el.style.transition = 'opacity .3s ease';
        el.style.opacity = '0';
        window.setTimeout(() => el.remove(), 300);
    }, 6000);
});

const digits = (value) => String(value ?? '').replace(/\D/g, '');

const formatRupiah = (input) => {
    const raw = digits(input.value);
    input.dataset.raw = raw;
    input.value = raw ? Number(raw).toLocaleString('id-ID') : '';
};

window.rupiahValue = (input) => Number(digits(input?.value ?? '')) || 0;
window.formatRupiahInput = formatRupiah;

document.addEventListener('input', (event) => {
    if (event.target.matches('[data-rupiah]')) {
        formatRupiah(event.target);
    }
});

document.addEventListener('submit', (event) => {
    event.target.querySelectorAll?.('[data-rupiah]').forEach((input) => {
        input.value = digits(input.value);
    });
}, true);

const initRupiah = () => {
    document.querySelectorAll('[data-rupiah]').forEach((input) => {
        if (input.value) {
            formatRupiah(input);
        }
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initRupiah);
} else {
    initRupiah();
}

