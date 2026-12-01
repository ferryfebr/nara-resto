const root = document.getElementById('pos-menu-data');
const grid = document.getElementById('menu-grid');
const empty = document.getElementById('menu-empty');
const cartWrap = document.getElementById('cart-items');
const cartEmpty = document.getElementById('cart-empty');
const subtotalEl = document.getElementById('cart-subtotal');
const totalEl = document.getElementById('cart-total');
const countEl = document.getElementById('cart-count');
const countMobileEl = document.getElementById('cart-count-mobile');
const totalMobileEl = document.getElementById('cart-total-mobile');
const cartPanel = document.getElementById('cart-panel');
const cartToggle = document.getElementById('cart-toggle');
const cartChevron = document.getElementById('cart-chevron');
const saveBtn = document.getElementById('save-btn');
const payBtn = document.getElementById('pay-btn');
const searchInput = document.getElementById('menu-search');
const typeSelect = document.getElementById('order-type');
const labelInput = document.getElementById('order-label');
const labelText = document.getElementById('order-label-text');
const customerInput = document.getElementById('customer-name');
const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
const outletData = document.getElementById('pos-outlet-data');
const outlet = outletData ? JSON.parse(outletData.textContent) : { name: 'NARA RESTO', address: '' };

cartToggle?.addEventListener('click', () => {
    const open = cartPanel?.classList.toggle('is-open') ?? false;
    cartToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    cartChevron?.classList.toggle('rotate-180', open);
});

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
            other.classList.toggle('border-caramel', !active);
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
        section.className = 'mt-2';

        const heading = document.createElement('div');
        heading.className = 'mb-2 flex items-center gap-2 text-[13px] font-semibold uppercase tracking-wide text-ink-soft';
        heading.innerHTML = '<span>' + escapeHtml(category.name) + '</span><span class="h-px flex-1 bg-line"></span>';
        section.appendChild(heading);

        const row = document.createElement('div');
        row.className = 'flex flex-col gap-2';

        items.forEach((item) => {
            shown++;
            const inCart = [...cart.values()].filter((line) => line.menu_item_id === item.id).reduce((sum, line) => sum + line.qty, 0);
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.itemId = item.id;
            button.className = 'card group flex w-full items-center justify-between gap-3 border-caramel px-4 py-3 text-left transition hover:bg-sand/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-caramel disabled:cursor-not-allowed disabled:opacity-50';
            button.disabled = !item.available;

            const meta = !item.available
                ? `<span class="badge badge-danger">${escapeHtml(item.sold_out_reason || 'Habis')}</span>`
                : (item.variants.length ? '<span class="text-[11px] font-medium text-caramel">Pilih varian</span>' : '');

            button.innerHTML = `
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex h-9 min-w-9 items-center justify-center rounded-full bg-sand text-sm font-semibold text-espresso">${inCart > 0 ? inCart : '+'}</span>
                    <div class="min-w-0">
                        <p class="truncate text-[15px] font-semibold leading-snug text-espresso">${escapeHtml(item.name)}</p>
                        <p class="tnum text-sm text-ink-soft">${rupiah(item.price)}</p>
                    </div>
                </div>
                <div class="flex shrink-0 items-center gap-2">${meta}</div>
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

        section.appendChild(row);
        grid.appendChild(section);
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
    const qtyTotal = lines.reduce((sum, line) => sum + line.qty, 0);
    if (countEl) countEl.textContent = qtyTotal;
    if (countMobileEl) countMobileEl.textContent = qtyTotal + ' item';
    if (totalMobileEl) totalMobileEl.textContent = rupiah(subtotal);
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
            <label class="mt-2 block">
                <span class="mb-1 block text-[11px] font-medium uppercase tracking-wide text-ink-soft">Keterangan (opsional)</span>
                <input type="text" data-note-input maxlength="120" value="${escapeHtml(line.note)}"
                    class="w-full rounded-md border border-line bg-ivory px-2.5 py-1.5 text-[13px] text-espresso placeholder:text-ink-soft/70 focus:border-caramel focus:outline-none focus:ring-2 focus:ring-caramel/30"
                    placeholder="Contoh: tanpa pedas, extra sambal">
            </label>
            <div class="mt-2 flex items-center justify-between">
                <div class="flex items-center gap-1">
                    <button type="button" data-minus class="flex h-8 w-8 items-center justify-center rounded-md border border-line text-espresso hover:bg-sand" aria-label="Kurangi">-</button>
                    <span class="tnum w-8 text-center text-sm font-semibold">${line.qty}</span>
                    <button type="button" data-plus class="flex h-8 w-8 items-center justify-center rounded-md border border-line text-espresso hover:bg-sand" aria-label="Tambah">+</button>
                </div>
                <span class="tnum text-sm font-semibold text-espresso">${rupiah(line.price * line.qty)}</span>
            </div>
        `;

        row.querySelector('[data-minus]').addEventListener('click', () => changeQty(line.key, -1));
        row.querySelector('[data-plus]').addEventListener('click', () => changeQty(line.key, 1));
        row.querySelector('[data-remove]').addEventListener('click', () => {
            cart.delete(line.key);
            renderCart();
            renderGrid();
        });
        const noteInput = row.querySelector('[data-note-input]');
        noteInput.addEventListener('input', () => {
            line.note = noteInput.value.slice(0, 120);
        });

        const flushNote = () => {
            renderCart();
            renderGrid();
        };
        noteInput.addEventListener('blur', flushNote);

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
const payPreview = document.getElementById('pay-preview');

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
        window.formatRupiahInput?.(cashInput);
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

function readCash() {
    return Number(String(cashInput?.value ?? '').replace(/[^\d]/g, '')) || 0;
}

function updateChange() {
    const total = [...cart.values()].reduce((sum, line) => sum + line.price * line.qty, 0);
    const cash = readCash();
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

async function fetchNextOrderNo() {
    try {
        const res = await fetch('/pos/next-number', { headers: { 'Accept': 'application/json' } });
        if (res.ok) {
            const data = await res.json();
            if (data.order_no) return data.order_no;
        }
    } catch (e) {
        // biarkan fallback draft
    }
    return '(draft)';
}

saveBtn?.addEventListener('click', async () => {
    if (!cart.size) return;
    saveBtn.disabled = true;
    const orderNo = await fetchNextOrderNo();
    saveBtn.disabled = false;
    openReceiptPreview({ orderNo });
});

const receiptModal = document.getElementById('receipt-modal');
const receiptPreview = document.getElementById('receipt-preview');
const receiptConfirm = document.getElementById('receipt-confirm');
const receiptConfirmLabel = receiptConfirm ? receiptConfirm.innerHTML : '';
const previewTitle = document.getElementById('preview-title');
const previewLogo = document.getElementById('receipt-logo');
const previewCut = document.getElementById('receipt-cut');
let receiptMode = 'save';
let previewOptions = null;
let previewTab = 'receipt';

function previewHelpers(W) {
    const sep = '-'.repeat(W);
    const line = '='.repeat(W);
    const twoCol = (left, right) => {
        left = String(left);
        right = String(right);
        if (left.length + right.length + 1 > W) {
            left = left.slice(0, Math.max(0, W - right.length - 1));
        }
        const gap = Math.max(1, W - left.length - right.length);
        return left + ' '.repeat(gap) + right;
    };
    const center = (text) => {
        const t = String(text).slice(0, W);
        const pad = Math.max(0, Math.floor((W - t.length) / 2));
        return ' '.repeat(pad) + t;
    };
    const wrap = (text) => {
        const words = String(text || '').split(/\s+/);
        const out = [];
        let cur = '';
        words.forEach((w) => {
            if (!cur) cur = w;
            else if ((cur + ' ' + w).length <= W) cur += ' ' + w;
            else { out.push(cur); cur = w; }
        });
        if (cur) out.push(cur);
        return out.length ? out : [''];
    };
    const money = (n) => Number(n).toLocaleString('id-ID');
    const wrapFirst = (text, firstLimit, restLimit) => {
        const words = String(text).trim().split(/\s+/).filter(Boolean);
        const out = [];
        let cur = '';
        let limit = firstLimit;
        words.forEach((word) => {
            let w = word;
            while (w.length > limit) {
                if (cur) { out.push(cur); cur = ''; limit = restLimit; }
                out.push(w.slice(0, limit));
                w = w.slice(limit);
                limit = restLimit;
            }
            if (!cur) cur = w;
            else if (cur.length + 1 + w.length <= limit) cur += ' ' + w;
            else { out.push(cur); cur = w; limit = restLimit; }
        });
        if (cur) out.push(cur);
        return out.length ? out : [''];
    };
    const itemLines = (left, right) => {
        const firstLimit = Math.max(8, W - right.length - 1);
        const chunks = wrapFirst(left, firstLimit, W - 2);
        const first = chunks.shift() ?? '';
        const out = [twoCol(first, right)];
        chunks.forEach((chunk) => out.push('  ' + chunk));
        return out;
    };
    return { W, sep, line, twoCol, center, wrap, money, wrapFirst, itemLines };
}

function nowParts() {
    const now = new Date();
    return {
        dd: String(now.getDate()).padStart(2, '0'),
        mm: String(now.getMonth() + 1).padStart(2, '0'),
        yyyy: now.getFullYear(),
        hh: String(now.getHours()).padStart(2, '0'),
        mi: String(now.getMinutes()).padStart(2, '0'),
    };
}

function buildReceiptRows(options, H) {
    const { sep, twoCol, center, wrap, money, itemLines } = H;
    const { orderNo, method, paid, cash, customer, lines, total, qtyTotal } = options;
    const { dd, mm, yyyy, hh, mi } = nowParts();
    const methodLabels = { cash: 'Tunai', qris: 'QRIS', card: 'Kartu', transfer: 'Transfer' };
    const methodLabel = methodLabels[method] || String(method).toUpperCase();

    const rows = [];
    wrap(outlet.address || '').forEach((l) => { if (l) rows.push(center(l)); });
    rows.push(sep);
    rows.push('No. Pesanan : ' + orderNo);
    rows.push('Tanggal     : ' + dd + '/' + mm + '/' + yyyy + ' ' + hh + ':' + mi);
    rows.push('Customer    : ' + (customer || '-'));
    rows.push(sep);
    lines.forEach((line) => {
        itemLines(line.qty + ' x ' + line.name, money(line.price * line.qty)).forEach((row) => rows.push(row));
        if (line.note) rows.push('   * ' + line.note);
    });
    rows.push(sep);
    rows.push(twoCol('Total Qty', String(qtyTotal)));
    rows.push(twoCol('Sub Total', money(total)));
    rows.push(twoCol('TOTAL', money(total)));
    rows.push(twoCol('Pembayaran', methodLabel));
    rows.push(twoCol('Bayar', money(total)));
    if (paid && method === 'cash' && cash > total) {
        rows.push(twoCol('Kembali', money(cash - total)));
    }
    rows.push('Status: ' + (paid ? 'LUNAS' : 'TERBUKA'));
    rows.push(sep);
    rows.push(center(outlet.footer || 'Terima kasih'));
    rows.push(center('Kasir: ' + (outlet.cashier || '-')));

    return rows;
}

function buildKitchenRows(options, H) {
    const { sep, line, twoCol, wrap } = H;
    const { orderNo, type, label, customer, lines } = options;
    const { dd, mm, hh, mi } = nowParts();

    const rows = [];
    rows.push(line);
    rows.push(twoCol('DAPUR', dd + '/' + mm + ' ' + hh + ':' + mi));
    rows.push(twoCol('MEJA ' + (label || '-'), (type === 'dine-in' ? 'DINE-IN' : 'TAKEAWAY') + '   ' + orderNo));
    if (customer) rows.push('PELANGGAN: ' + customer.toUpperCase());
    rows.push(line);
    lines.forEach((lineItem) => {
        wrap((lineItem.qty + '   ' + lineItem.name).toUpperCase()).forEach((row) => rows.push(row));
        if (lineItem.note) rows.push('      >> ' + lineItem.note.toUpperCase());
    });
    rows.push(sep);
    rows.push('Kasir: ' + (outlet.cashier || '-'));
    rows.push(line);

    return rows;
}

function renderPreview() {
    if (!previewOptions) return;

    const isKitchen = previewTab === 'kitchen';
    const width = isKitchen
        ? (Number(outlet.kitchen_width) || Number(outlet.width) || 48)
        : (Number(outlet.width) || 48);
    const helpers = previewHelpers(width);
    const rows = isKitchen ? buildKitchenRows(previewOptions, helpers) : buildReceiptRows(previewOptions, helpers);

    receiptPreview.textContent = rows.join('\n');

    previewLogo?.classList.toggle('hidden', isKitchen);
    previewCut?.classList.toggle('hidden', isKitchen);
    if (previewLogo && !isKitchen) {
        previewLogo.onerror = () => previewLogo.classList.add('hidden');
    }
    if (previewTitle) {
        previewTitle.textContent = isKitchen ? 'Pratinjau tiket dapur' : 'Pratinjau struk';
    }

    document.querySelectorAll('[data-preview-tab]').forEach((button) => {
        const active = button.dataset.previewTab === previewTab;
        button.classList.toggle('bg-walnut', active);
        button.classList.toggle('text-white', active);
        button.classList.toggle('border-walnut', active);
        button.classList.toggle('bg-white', !active);
        button.classList.toggle('text-espresso', !active);
        button.classList.toggle('border-line', !active);
    });
}

document.querySelectorAll('[data-preview-tab]').forEach((button) => {
    button.addEventListener('click', () => {
        previewTab = button.dataset.previewTab;
        renderPreview();
    });
});

function openReceiptPreview(options = {}) {
    if (!cart.size || !receiptModal) return;

    const method = options.method || 'cash';
    const paid = !!options.paid;
    const lines = [...cart.values()];

    previewOptions = {
        orderNo: options.orderNo || '(draft)',
        method,
        paid,
        cash: Number(options.cash || 0),
        customer: customerInput?.value?.trim() || '',
        type: typeSelect.value,
        label: labelInput.value.trim(),
        lines,
        total: lines.reduce((sum, line) => sum + line.price * line.qty, 0),
        qtyTotal: lines.reduce((sum, line) => sum + line.qty, 0),
    };

    receiptMode = paid ? 'pay' : 'save';
    if (receiptConfirm) {
        receiptConfirm.innerHTML = paid ? 'Tutup' : receiptConfirmLabel;
    }

    previewTab = 'receipt';
    renderPreview();
    openModal(receiptModal);
}

receiptConfirm?.addEventListener('click', () => {
    closeModal(receiptModal);
    if (receiptMode === 'pay') {
        return;
    }
    submitOrder(false);
});

payPreview?.addEventListener('click', async () => {
    if (!cart.size) return;
    const orderNo = await fetchNextOrderNo();
    openReceiptPreview({
        orderNo,
        method: payState.method,
        paid: true,
        cash: readCash(),
    });
});

payConfirm?.addEventListener('click', () => {
    if (payState.method === 'cash') {
        const total = [...cart.values()].reduce((sum, line) => sum + line.price * line.qty, 0);
        if (readCash() < total) {
            toast('Uang tunai kurang dari total.', 'danger');
            return;
        }
    }
    submitOrder(true);
});

function base64ToBlob(base64) {
    const binary = atob(base64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i += 1) {
        bytes[i] = binary.charCodeAt(i);
    }
    return new Blob([bytes], { type: 'application/octet-stream' });
}

async function sendPrintBridge(printbridge) {
    const jobs = Array.isArray(printbridge?.jobs) ? printbridge.jobs : [];
    const isAndroid = /Android/i.test(navigator.userAgent);

    if (!jobs.length || !isAndroid) {
        return { ok: true, failed: 0, total: jobs.length };
    }

    const base = String(printbridge.url || '').replace(/\/$/, '');
    const contentType = printbridge.content_type || 'application/octet-stream';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    const results = await Promise.allSettled(jobs.map(async (job) => {
        const params = new URLSearchParams();

        if (printbridge.route === 'format' && job.format) {
            params.set('format', String(job.format));
        } else {
            params.set('printer', job.printer);
        }

        const res = await fetch(`${base}/print?${params.toString()}`, {
            method: 'POST',
            headers: { 'Content-Type': contentType },
            body: base64ToBlob(job.payload),
        });

        if (!res.ok) {
            let detail = '';
            try {
                detail = (await res.text()).slice(0, 120);
            } catch (e) {
                // biarkan kosong
            }
            throw new Error(`HTTP ${res.status}${detail ? ': ' + detail : ''}`);
        }

        if (printbridge.ack_base) {
            fetch(`${printbridge.ack_base}/${encodeURIComponent(job.uuid)}/ack`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ status: 'printed' }),
            }).catch(() => {});
        }

        return job;
    }));

    const failures = results.filter((result) => result.status === 'rejected');
    const reason = failures[0]?.reason?.message || 'tidak diketahui';

    failures.forEach((failure) => console.warn('PrintBridge gagal:', failure.reason));

    return { ok: failures.length === 0, failed: failures.length, total: jobs.length, reason };
}

function ackPrintJob(printbridge, uuid) {
    if (!printbridge.ack_base) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    fetch(`${printbridge.ack_base}/${encodeURIComponent(uuid)}/ack`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrf,
        },
        body: JSON.stringify({ status: 'printed' }),
        keepalive: true,
    }).catch(() => {});
}

function printIntent(job, printbridge) {
    const pkg = job.station === 'cashier'
        ? printbridge.cashier_package
        : printbridge.kitchen_package;

    return `intent:base64,${job.payload}#Intent;scheme=rawbt;package=${pkg};end;`;
}

const PRINT_INTENT_QUEUE = 'nara.print.intent.queue';

function flushPrintIntentQueue() {
    const raw = localStorage.getItem(PRINT_INTENT_QUEUE);

    if (!raw) return;

    let queue = [];

    try {
        queue = JSON.parse(raw);
    } catch (e) {
        queue = [];
    }

    if (!Array.isArray(queue) || !queue.length) {
        localStorage.removeItem(PRINT_INTENT_QUEUE);
        return;
    }

    const next = queue.shift();

    if (queue.length) {
        localStorage.setItem(PRINT_INTENT_QUEUE, JSON.stringify(queue));
    } else {
        localStorage.removeItem(PRINT_INTENT_QUEUE);
    }

    if (next) {
        window.location.href = next;
    }
}

window.addEventListener('pageshow', flushPrintIntentQueue);
document.addEventListener('visibilitychange', () => {
    if (!document.hidden) flushPrintIntentQueue();
});

function sendPrintIntents(printbridge) {
    const jobs = Array.isArray(printbridge?.jobs) ? printbridge.jobs : [];
    const isAndroid = /Android/i.test(navigator.userAgent);

    if (!jobs.length || !isAndroid) return;

    const intents = jobs.map((job) => ({
        uuid: job.uuid,
        url: printIntent(job, printbridge),
    }));

    intents.forEach((intent) => ackPrintJob(printbridge, intent.uuid));

    let opened = 0;

    for (const intent of intents) {
        const win = window.open(intent.url, '_blank');
        if (!win) break;
        opened += 1;
    }

    const remaining = intents.slice(opened);

    if (!remaining.length) {
        return;
    }

    window.location.href = remaining[0].url;

    if (remaining.length > 1) {
        localStorage.setItem(
            PRINT_INTENT_QUEUE,
            JSON.stringify(remaining.slice(1).map((intent) => intent.url)),
        );
    }
}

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
        customer_name: customerInput?.value?.trim() || null,
        items: [...cart.values()].map((line) => ({
            menu_item_id: line.menu_item_id,
            variant_id: line.variant_id,
            qty: line.qty,
            note: line.note || null,
        })),
        pay: withPayment,
        print_receipt: !withPayment,
        method: withPayment ? payState.method : null,
        cash_received: withPayment && payState.method === 'cash' ? readCash() : null,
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

        if (data.printbridge?.jobs?.length && data.printbridge.transport === 'intent') {
            sendPrintIntents(data.printbridge);
        } else if (data.printbridge?.jobs?.length) {
            sendPrintBridge(data.printbridge).then((result) => {
                if (!result.ok) {
                    toast(`PrintBridge gagal ${result.failed}/${result.total}: ${result.reason}`, 'danger');
                }
            });
        } else {
            window.naraRawbtPrint?.();
        }

        cart.clear();
        idempotencyKey = window.crypto?.randomUUID ? window.crypto.randomUUID() : String(Date.now()) + Math.random();
        labelInput.value = '';
        if (customerInput) customerInput.value = '';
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
