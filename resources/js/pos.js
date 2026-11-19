const root = document.getElementById('pos-menu-data');
const grid = document.getElementById('menu-grid');
const empty = document.getElementById('menu-empty');
const cartWrap = document.getElementById('cart-items');
const cartEmpty = document.getElementById('cart-empty');
const subtotalEl = document.getElementById('cart-subtotal');
const totalEl = document.getElementById('cart-total');
const countEl = document.getElementById('cart-count');
const saveBtn = document.getElementById('save-btn');
const payBtn = document.getElementById('pay-btn');
const searchInput = document.getElementById('menu-search');
const typeSelect = document.getElementById('order-type');
const labelInput = document.getElementById('order-label');
const labelText = document.getElementById('order-label-text');
const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

const menu = root ? JSON.parse(root.textContent) : [];
const itemsById = new Map();
menu.forEach((category) => category.items.forEach((item) => itemsById.set(item.id, { ...item, category: category.name })));

const cart = new Map();
let activeCategory = 'all';
let searchTerm = '';
let idempotencyKey = window.crypto?.randomUUID ? window.crypto.randomUUID() : String(Date.now()) + Math.random();
let payState = { method: 'cash', cash: null };

const rupiah = (value) => 'Rp' + Number(value || 0).toLocaleString('id-ID');
const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));

document.querySelectorAll('[data-cat]').forEach((button) => {
    button.addEventListener('click', () => {
        activeCategory = button.dataset.cat;
        document.querySelectorAll('[data-cat]').forEach((other) => {
            const active = other === button;
            other.classList.toggle('bg-walnut', active);
            other.classList.toggle('text-white', active);
            other.classList.toggle('border-walnut', active);
            other.classList.toggle('bg-white', !active);
            other.classList.toggle('text-espresso', !active);
        });
        renderGrid();
    });
});

searchInput?.addEventListener('input', () => {
    searchTerm = searchInput.value.trim().toLowerCase();
    renderGrid();
});

typeSelect?.addEventListener('change', () => {
    const takeaway = typeSelect.value === 'takeaway';
    labelText.textContent = takeaway ? 'Nomor antrian' : 'Nomor meja';
    labelInput.placeholder = takeaway ? 'Contoh: 7' : 'Contoh: 12';
});

function renderGrid() {
    if (!grid) return;
    grid.innerHTML = '';
    let shown = 0;

    menu.forEach((category) => {
        if (activeCategory !== 'all' && String(category.id) !== String(activeCategory)) return;

        const items = category.items.filter((item) => !searchTerm || item.name.toLowerCase().includes(searchTerm));
        if (!items.length) return;

        const section = document.createElement('div');
        section.className = 'col-span-full';

        const heading = document.createElement('div');
        heading.className = 'mb-2 flex items-center gap-2 text-[13px] font-semibold uppercase tracking-wide text-ink-soft';
        heading.innerHTML = '<span>' + escapeHtml(category.name) + '</span><span class="h-px flex-1 bg-line"></span>';
        grid.appendChild(heading);

        const row = document.createElement('div');
        row.className = 'grid gap-3 sm:grid-cols-2 xl:grid-cols-3';

        items.forEach((item) => {
            shown++;
            const inCart = [...cart.values()].filter((line) => line.menu_item_id === item.id).reduce((sum, line) => sum + line.qty, 0);
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.itemId = item.id;
            button.className = 'card group relative flex min-h-24 flex-col justify-between p-3 text-left transition hover:border-caramel focus:outline-none focus-visible:ring-2 focus-visible:ring-caramel disabled:cursor-not-allowed disabled:opacity-50';
            button.disabled = !item.available;

            button.innerHTML = `
                <div class="flex items-start justify-between gap-2">
                    <p class="pr-6 text-[15px] font-semibold leading-snug text-espresso">${escapeHtml(item.name)}</p>
                    ${inCart > 0 ? `<span class="flex h-6 min-w-6 items-center justify-center rounded-full bg-walnut px-1.5 text-xs font-semibold text-white">${inCart}</span>` : ''}
                </div>
                <div class="mt-2 flex items-center justify-between">
                    <p class="tnum text-sm text-ink-soft">${rupiah(item.price)}</p>
                    ${!item.available ? `<span class="badge badge-danger">${escapeHtml(item.sold_out_reason || 'Habis')}</span>` : (item.variants.length ? '<span class="text-[11px] font-medium text-caramel">Pilih ukuran</span>' : '')}
                </div>
            `;

            button.addEventListener('click', () => {
                if (!item.available) return;
                if (item.variants.length) {
                    openVariantModal(item);
                } else {
                    addToCart(item, null);
                }
            });

            row.appendChild(button);
        });

        grid.appendChild(row);
    });

    if (empty) empty.hidden = shown > 0;
}

function addToCart(item, variant) {
    const key = item.id + ':' + (variant ? variant.id : '');
    const existing = cart.get(key);

    if (existing) {
        existing.qty += 1;
    } else {
        cart.set(key, {
            key,
            menu_item_id: item.id,
            variant_id: variant ? variant.id : null,
            name: item.name + (variant ? ' - ' + variant.name : ''),
            price: variant ? variant.price : item.price,
            qty: 1,
            note: '',
        });
    }

    renderCart();
    renderGrid();
}

function changeQty(key, delta) {
    const line = cart.get(key);
    if (!line) return;
    line.qty += delta;
    if (line.qty <= 0) cart.delete(key);
    renderCart();
    renderGrid();
}

function renderCart() {
    if (!cartWrap) return;
    cartWrap.innerHTML = '';

    const lines = [...cart.values()];
    const subtotal = lines.reduce((sum, line) => sum + line.price * line.qty, 0);
    if (countEl) countEl.textContent = lines.reduce((sum, line) => sum + line.qty, 0);
    if (subtotalEl) subtotalEl.textContent = rupiah(subtotal);
    if (totalEl) totalEl.textContent = rupiah(subtotal);
    if (cartEmpty) cartEmpty.hidden = lines.length > 0;
    saveBtn.disabled = lines.length === 0;
    payBtn.disabled = lines.length === 0;

    lines.forEach((line) => {
        const row = document.createElement('div');
        row.className = 'rounded-lg border border-line bg-white p-3';
        row.innerHTML = `
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-espresso">${escapeHtml(line.name)}</p>
                    <p class="tnum mt-0.5 text-[13px] text-ink-soft">${rupiah(line.price)}</p>
                </div>
                <button type="button" data-remove class="text-ink-soft hover:text-danger" aria-label="Hapus item">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
            </div>
            ${line.note ? `<p class="mt-1 rounded bg-sand px-2 py-1 text-xs text-espresso">${escapeHtml(line.note)}</p>` : ''}
            <div class="mt-2 flex items-center justify-between">
                <div class="flex items-center gap-1">
                    <button type="button" data-minus class="flex h-8 w-8 items-center justify-center rounded-md border border-line text-espresso hover:bg-sand" aria-label="Kurangi">-</button>
                    <span class="tnum w-8 text-center text-sm font-semibold">${line.qty}</span>
                    <button type="button" data-plus class="flex h-8 w-8 items-center justify-center rounded-md border border-line text-espresso hover:bg-sand" aria-label="Tambah">+</button>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" data-note class="text-[11px] font-medium text-caramel hover:text-walnut">Catatan</button>
                    <span class="tnum text-sm font-semibold text-espresso">${rupiah(line.price * line.qty)}</span>
                </div>
            </div>
        `;

        row.querySelector('[data-minus]').addEventListener('click', () => changeQty(line.key, -1));
        row.querySelector('[data-plus]').addEventListener('click', () => changeQty(line.key, 1));
        row.querySelector('[data-remove]').addEventListener('click', () => {
            cart.delete(line.key);
            renderCart();
            renderGrid();
        });
        row.querySelector('[data-note]').addEventListener('click', () => {
            const note = window.prompt('Catatan item (contoh: tanpa pedas)', line.note || '');
            if (note !== null) {
                line.note = note.trim().slice(0, 120);
                renderCart();
            }
        });

        cartWrap.appendChild(row);
    });
}

const variantModal = document.getElementById('variant-modal');
const variantOptions = document.getElementById('variant-options');
const variantTitle = document.getElementById('variant-title');

function openVariantModal(item) {
    if (!variantModal) return;
    variantTitle.textContent = item.name;
    variantOptions.innerHTML = '';

    item.variants.forEach((variant) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.disabled = !variant.available;
        button.className = 'flex w-full items-center justify-between rounded-lg border border-line bg-white px-4 py-3 text-left hover:border-caramel disabled:opacity-50';
        button.innerHTML = `<span class="text-sm font-medium text-espresso">${escapeHtml(variant.name)}</span><span class="tnum text-sm text-ink-soft">${rupiah(variant.price)}</span>`;
        button.addEventListener('click', () => {
            addToCart(item, variant);
            closeModal(variantModal);
        });
        variantOptions.appendChild(button);
    });

    openModal(variantModal);
}

const payModal = document.getElementById('pay-modal');
const payTotal = document.getElementById('pay-total');
const cashSection = document.getElementById('cash-section');
const cashInput = document.getElementById('cash-input');
const changeEl = document.getElementById('change-value');
const payConfirm = document.getElementById('pay-confirm');

payBtn?.addEventListener('click', () => {
    if (!cart.size) return;
    const total = [...cart.values()].reduce((sum, line) => sum + line.price * line.qty, 0);
    payTotal.textContent = rupiah(total);
    payState = { method: 'cash', cash: null };
    document.querySelectorAll('[data-method]').forEach((button) => {
        const active = button.dataset.method === 'cash';
        button.classList.toggle('border-walnut', active);
        button.classList.toggle('bg-sand', active);
    });
    cashSection.hidden = false;
    cashInput.value = '';
    changeEl.textContent = rupiah(0);
    openModal(payModal);
    cashInput.focus();
});

document.querySelectorAll('[data-method]').forEach((button) => {
    button.addEventListener('click', () => {
        payState.method = button.dataset.method;
        document.querySelectorAll('[data-method]').forEach((other) => {
            const active = other === button;
            other.classList.toggle('border-walnut', active);
            other.classList.toggle('bg-sand', active);
        });
        cashSection.hidden = payState.method !== 'cash';
    });
});

document.querySelectorAll('[data-cash]').forEach((button) => {
    button.addEventListener('click', () => {
        cashInput.value = button.dataset.cash;
        updateChange();
    });
});

cashInput?.addEventListener('input', updateChange);
cashInput?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
        event.preventDefault();
        payConfirm.click();
    }
});

function updateChange() {
    const total = [...cart.values()].reduce((sum, line) => sum + line.price * line.qty, 0);
    const cash = Number(cashInput.value || 0);
    payState.cash = cash;
    changeEl.textContent = rupiah(Math.max(0, cash - total));
}

function openModal(modal) {
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.classList.add('overflow-hidden');
}

function closeModal(modal) {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.classList.remove('overflow-hidden');
}

document.querySelectorAll('[data-close]').forEach((button) => {
    button.addEventListener('click', () => {
        const modal = button.closest('[data-modal]');
        if (modal) closeModal(modal);
    });
});

saveBtn?.addEventListener('click', () => submitOrder(false));

payConfirm?.addEventListener('click', () => {
    if (payState.method === 'cash') {
        const total = [...cart.values()].reduce((sum, line) => sum + line.price * line.qty, 0);
        if (Number(cashInput.value || 0) < total) {
            toast('Uang tunai kurang dari total.', 'danger');
            return;
        }
    }
    submitOrder(true);
});

async function submitOrder(withPayment) {
    if (!cart.size) {
        toast('Keranjang masih kosong.', 'danger');
        return;
    }

    const type = typeSelect.value;
    const payload = {
        idempotency_key: idempotencyKey,
        type,
        table_label: type === 'dine-in' ? (labelInput.value || null) : null,
        queue_no: type === 'takeaway' ? (labelInput.value || null) : null,
        items: [...cart.values()].map((line) => ({
            menu_item_id: line.menu_item_id,
            variant_id: line.variant_id,
            qty: line.qty,
            note: line.note || null,
        })),
        pay: withPayment,
        method: withPayment ? payState.method : null,
        cash_received: withPayment && payState.method === 'cash' ? Number(cashInput.value || 0) : null,
    };

    setBusy(true);

    try {
        const response = await fetch('/pos/order', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify(payload),
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            const message = data.message || Object.values(data.errors || {}).flat()[0] || 'Pesanan gagal disimpan.';
            toast(message, 'danger');
            return;
        }

        toast(data.message, 'success');
        cart.clear();
        idempotencyKey = window.crypto?.randomUUID ? window.crypto.randomUUID() : String(Date.now()) + Math.random();
        labelInput.value = '';
        closeModal(payModal);
        renderCart();
        renderGrid();
    } catch (error) {
        toast('Tidak bisa menghubungi server. Coba lagi.', 'danger');
    } finally {
        setBusy(false);
    }
}

function setBusy(busy) {
    [saveBtn, payBtn, payConfirm].forEach((button) => {
        if (button) button.disabled = busy;
    });
    if (saveBtn) saveBtn.textContent = busy ? 'Menyimpan...' : 'Simpan & Cetak';
}

function toast(message, tone = 'success') {
    const wrap = document.getElementById('toast');
    if (!wrap) return;
    const el = document.createElement('div');
    el.className = 'pointer-events-auto flex w-full max-w-md items-start gap-2 rounded-lg px-4 py-3 text-sm font-medium shadow-lg ' +
        (tone === 'danger' ? 'bg-danger text-white' : 'bg-success text-white');
    el.setAttribute('role', tone === 'danger' ? 'alert' : 'status');
    el.textContent = message;
    wrap.appendChild(el);
    window.setTimeout(() => {
        el.style.transition = 'opacity .25s ease';
        el.style.opacity = '0';
        window.setTimeout(() => el.remove(), 250);
    }, 5000);
}

renderGrid();
renderCart();
