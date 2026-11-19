import './bootstrap';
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

