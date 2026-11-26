@extends('layouts.app')

@section('title', 'Pesanan selesai - Nara POS')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Pesanan selesai</h1>
            <p class="mt-1 text-sm text-ink-soft">Rekap transaksi lunas dan batal. Bisa di-export ke Excel (.xlsx).</p>
        </div>
        <a href="{{ route('orders.export', request()->query()) }}" class="btn btn-primary btn-sm">
            <x-icon name="copy" :size="16" /> Export Excel
        </a>
    </div>

    <div class="card mt-4 p-4">
        <form method="GET" action="{{ route('orders.completed') }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
            <div>
                <label class="label" for="from">Dari tanggal</label>
                <input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="input input-sm">
            </div>
            <div>
                <label class="label" for="to">Sampai tanggal</label>
                <input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="input input-sm">
            </div>
            <div>
                <label class="label" for="status">Status</label>
                <select id="status" name="status" class="input input-sm">
                    <option value="paid" @selected($filters['status'] === 'paid')>Lunas</option>
                    <option value="void" @selected($filters['status'] === 'void')>Batal</option>
                    <option value="all" @selected($filters['status'] === 'all')>Semua</option>
                </select>
            </div>
            <div>
                <label class="label" for="search">Cari nomor order</label>
                <input id="search" name="search" type="text" value="{{ $filters['search'] }}" class="input input-sm" placeholder="A-2026...">
            </div>
            <div class="flex items-end">
                <button type="submit" class="btn btn-secondary btn-sm w-full"><x-icon name="search" :size="15" /> Terapkan</button>
            </div>
        </form>
    </div>

    <div class="mt-4 grid gap-3 sm:grid-cols-2">
        <div class="card p-4">
            <p class="text-[13px] text-ink-soft">Jumlah transaksi</p>
            <p class="stat-value mt-1">{{ number_format($summary['count'], 0, ',', '.') }}</p>
        </div>
        <div class="card p-4">
            <p class="text-[13px] text-ink-soft">Total nilai</p>
            <p class="stat-value mt-1">Rp{{ number_format($summary['total'], 0, ',', '.') }}</p>
        </div>
    </div>

    <div class="card mt-4 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>No Order</th>
                    <th>Tanggal</th>
                    <th>Kasir</th>
                    <th>Tipe</th>
                    <th>Meja/Antrian</th>
                    <th>Status</th>
                    <th>Bayar</th>
                    <th class="num">Total</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td class="font-medium">{{ $order->order_no }}</td>
                        <td class="text-ink-soft">{{ $order->opened_at?->format('d/m/Y H:i') }}</td>
                        <td>{{ $order->cashier?->name }}</td>
                        <td class="text-ink-soft">{{ $order->type === 'dine-in' ? 'Dine-in' : 'Takeaway' }}</td>
                        <td class="tnum text-ink-soft">{{ $order->table_label ?: $order->queue_no ?: '-' }}</td>
                        <td>
                            @if ($order->status === 'paid')
                                <span class="badge badge-success"><x-icon name="check" :size="13" /> Lunas</span>
                            @else
                                <span class="badge badge-danger"><x-icon name="x" :size="13" /> Batal</span>
                            @endif
                        </td>
                        <td class="text-ink-soft">{{ $order->payments->pluck('method')->unique()->map(fn ($m) => ucfirst($m))->join(', ') ?: '-' }}</td>
                        <td class="num">Rp{{ number_format($order->total, 0, ',', '.') }}</td>
                        <td>
                            @if ($order->status === 'paid')
                                <form method="POST" action="{{ route('orders.reprint', $order) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-secondary btn-sm" title="Cetak struk (SALINAN)">
                                        <x-icon name="printer" :size="15" /> Cetak struk
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="py-10 text-center text-ink-soft">Belum ada transaksi pada rentang ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $orders->links() }}
    </div>
@endsection
