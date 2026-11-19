@extends('layouts.app')

@section('title', 'Kasir - Nara POS')

@section('content')
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_380px]">
        <section class="min-w-0">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="font-display text-[28px] font-semibold text-espresso">Kasir</h1>
                    <p class="mt-1 text-sm text-ink-soft">Pilih menu, simpan, dan cetak otomatis.</p>
                </div>
                @if ($shift)
                    <span class="badge badge-success"><x-icon name="check" :size="14" /> Shift aktif sejak {{ $shift->opened_at->format('H:i') }}</span>
                @else
                    <a href="{{ route('shift.index') }}" class="badge badge-warning"><x-icon name="alert" :size="14" /> Buka shift dulu</a>
                @endif
            </div>

            @if (! $shift)
                <div class="mt-3 rounded-lg border border-warning/30 bg-warning-bg px-4 py-3 text-sm text-warning">
                    Kamu belum membuka shift. Pesanan tidak bisa disimpan sampai shift dibuka.
                    <a href="{{ route('shift.index') }}" class="font-semibold underline">Buka shift</a>.
                </div>
            @endif

            <div class="mt-4 flex flex-wrap gap-2" id="category-chips">
                <button type="button" data-cat="all" class="h-9 rounded-full border border-walnut bg-walnut px-4 text-[13px] font-medium text-white">Semua</button>
                @foreach ($categories as $category)
                    <button type="button" data-cat="{{ $category->id }}" class="h-9 rounded-full border border-line bg-white px-4 text-[13px] font-medium text-espresso hover:border-caramel">{{ $category->name }}</button>
                @endforeach
            </div>

            <div class="relative mt-3">
                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-soft"><x-icon name="search" :size="18" /></span>
                <input id="menu-search" type="text" class="input pl-10" placeholder="Cari menu...">
            </div>

            <div id="menu-grid" class="mt-4 grid gap-3"></div>
            <div id="menu-empty" hidden class="mt-8 rounded-lg border border-dashed border-line bg-ivory px-6 py-10 text-center text-sm text-ink-soft">
                Menu tidak ditemukan. Coba kata kunci lain.
            </div>
        </section>

        <aside class="card-ivory flex flex-col p-4 lg:sticky lg:top-4 lg:h-[calc(100vh-3rem)]">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-semibold text-espresso">Pesanan baru</h2>
                <span id="cart-count" class="badge badge-neutral">0 item</span>
            </div>

            <div class="mt-3 grid grid-cols-2 gap-2">
                <div>
                    <label class="label" for="order-type">Jenis</label>
                    <select id="order-type" class="input input-sm">
                        <option value="dine-in">Dine-in</option>
                        <option value="takeaway">Takeaway</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="order-label" id="order-label-text">Nomor meja</label>
                    <input id="order-label" type="text" class="input input-sm tnum" placeholder="Contoh: 12">
                </div>
            </div>

            <div class="mt-3 min-h-0 flex-1 overflow-y-auto pr-1" id="cart-items"></div>

            <div id="cart-empty" class="flex flex-1 flex-col items-center justify-center py-10 text-center">
                <span class="text-ink-soft"><x-icon name="pos" :size="34" /></span>
                <p class="mt-2 text-sm font-medium text-espresso">Belum ada item</p>
                <p class="mt-1 max-w-[220px] text-[13px] text-ink-soft">Ketuk menu di kiri untuk menambah ke pesanan.</p>
            </div>

            <div class="mt-3 space-y-1 border-t border-line pt-3 text-sm">
                <div class="flex items-center justify-between text-ink-soft">
                    <span>Subtotal</span>
                    <span id="cart-subtotal" class="tnum">Rp0</span>
                </div>
                <div class="flex items-center justify-between text-base font-bold text-espresso">
                    <span>Total</span>
                    <span id="cart-total" class="tnum">Rp0</span>
                </div>
            </div>

            <div class="mt-3 space-y-2">
                <button id="pay-btn" type="button" class="btn btn-primary w-full" disabled>
                    <x-icon name="wallet" :size="18" /> Bayar
                </button>
                <button id="save-btn" type="button" class="btn btn-secondary w-full" disabled>Simpan & Cetak</button>
            </div>
        </aside>
    </div>

    <div id="variant-modal" data-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-espresso/40 px-4">
        <div class="w-full max-w-sm rounded-xl bg-paper p-5 shadow-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-semibold text-espresso">Pilih ukuran</h3>
                    <p id="variant-title" class="text-sm text-ink-soft"></p>
                </div>
                <button type="button" data-close class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
            </div>
            <div id="variant-options" class="mt-4 space-y-2"></div>
        </div>
    </div>

    <div id="pay-modal" data-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-espresso/40 px-4">
        <div class="w-full max-w-md rounded-xl bg-paper p-5 shadow-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-semibold text-espresso">Pembayaran</h3>
                    <p class="text-sm text-ink-soft">Total <span id="pay-total" class="tnum font-semibold text-espresso">Rp0</span></p>
                </div>
                <button type="button" data-close class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
            </div>

            <div class="mt-4 grid grid-cols-4 gap-2">
                <button type="button" data-method="cash" class="rounded-lg border border-walnut bg-sand px-2 py-2 text-[13px] font-medium text-espresso">Tunai</button>
                <button type="button" data-method="qris" class="rounded-lg border border-line bg-white px-2 py-2 text-[13px] font-medium text-espresso">QRIS</button>
                <button type="button" data-method="card" class="rounded-lg border border-line bg-white px-2 py-2 text-[13px] font-medium text-espresso">Kartu</button>
                <button type="button" data-method="transfer" class="rounded-lg border border-line bg-white px-2 py-2 text-[13px] font-medium text-espresso">Transfer</button>
            </div>

            <div id="cash-section" class="mt-4">
                <label class="label" for="cash-input">Uang diterima</label>
                <input id="cash-input" type="number" min="0" step="1000" class="input tnum" placeholder="0">
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <button type="button" data-cash="50000" class="rounded-md border border-line px-2.5 py-1 text-[12px] text-espresso hover:bg-sand">50.000</button>
                    <button type="button" data-cash="100000" class="rounded-md border border-line px-2.5 py-1 text-[12px] text-espresso hover:bg-sand">100.000</button>
                    <button type="button" data-cash="150000" class="rounded-md border border-line px-2.5 py-1 text-[12px] text-espresso hover:bg-sand">150.000</button>
                    <button type="button" data-cash="200000" class="rounded-md border border-line px-2.5 py-1 text-[12px] text-espresso hover:bg-sand">200.000</button>
                </div>
                <div class="mt-3 flex items-center justify-between rounded-lg bg-ivory px-3 py-2 text-sm">
                    <span class="text-ink-soft">Kembalian</span>
                    <span id="change-value" class="tnum font-semibold text-espresso">Rp0</span>
                </div>
            </div>

            <button id="pay-confirm" type="button" class="btn btn-primary mt-4 w-full">Konfirmasi bayar</button>
        </div>
    </div>

    <script id="pos-menu-data" type="application/json">@json($menu)</script>
@endsection

@push('scripts')
    @vite('resources/js/pos.js')
@endpush
