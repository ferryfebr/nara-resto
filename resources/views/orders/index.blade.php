@extends('layouts.app')

@section('title', 'Pesanan - Nara POS')

@section('content')
    @php
        $jobBadge = function ($job) {
            return match ($job->status) {
                'printed' => 'badge-success',
                'failed' => 'badge-danger',
                'cancelled' => 'badge-neutral',
                default => 'badge-warning',
            };
        };
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Pesanan</h1>
            <p class="mt-1 text-sm text-ink-soft">Order terbuka dan riwayat transaksi.</p>
        </div>
        <div class="flex items-center gap-2">
            @if ($failedJobs > 0)
                <span class="badge badge-danger"><x-icon name="alert" :size="14" /> {{ $failedJobs }} cetak gagal</span>
            @endif
            <a href="{{ route('pos.index') }}" class="btn btn-primary btn-sm"><x-icon name="plus" :size="16" /> Pesanan baru</a>
        </div>
    </div>

    <h2 class="mt-6 text-base font-semibold text-espresso">Order terbuka</h2>

    <div class="mt-3 grid gap-3 xl:grid-cols-2">
        @forelse ($open as $order)
            <div class="card p-4">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-2">
                            <p class="text-base font-semibold text-espresso">{{ $order->order_no }}</p>
                            <span class="badge badge-warning"><x-icon name="clock" :size="13" /> Terbuka</span>
                        </div>
                        <p class="mt-1 text-[13px] text-ink-soft">
                            {{ $order->type === 'dine-in' ? 'Dine-in' : 'Takeaway' }}
                            {{ $order->table_label ? '- Meja '.$order->table_label : '' }}
                            {{ $order->queue_no ? '- Antrian '.$order->queue_no : '' }}
                            - {{ $order->opened_at->format('H:i') }}
                        </p>
                    </div>
                    <p class="tnum text-lg font-bold text-espresso">Rp{{ number_format($order->total, 0, ',', '.') }}</p>
                </div>

                <div class="mt-3 divide-y divide-line rounded-lg border border-line">
                    @foreach ($order->items as $item)
                        <div class="flex items-start justify-between gap-2 px-3 py-2 text-sm">
                            <div class="min-w-0">
                                <p class="font-medium text-espresso">{{ $item->qty }} x {{ $item->name_snapshot }}</p>
                                @if ($item->note)
                                    <p class="text-[12px] text-caramel">{{ $item->note }}</p>
                                @endif
                            </div>
                            <span class="tnum text-ink-soft">Rp{{ number_format($item->lineTotal(), 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                </div>

                <div class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($order->printJobs as $job)
                        <span class="badge {{ $jobBadge($job) }}">{{ $job->typeLabel() }}: {{ $job->statusLabel() }}</span>
                    @endforeach
                </div>

                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <details class="rounded-lg border border-line bg-ivory p-3">
                        <summary class="cursor-pointer text-sm font-medium text-walnut">Bayar</summary>
                        <form method="POST" action="{{ route('orders.pay', $order) }}" class="mt-3 space-y-2">
                            @csrf
                            <select name="method" class="input input-sm">
                                <option value="cash">Tunai</option>
                                <option value="qris">QRIS</option>
                                <option value="card">Kartu</option>
                                <option value="transfer">Transfer</option>
                            </select>
                            <input name="cash_received" type="number" min="{{ $order->total }}" step="1000" class="input input-sm tnum" placeholder="Uang tunai diterima">
                            <button type="submit" class="btn btn-primary btn-sm w-full">Lunasi Rp{{ number_format($order->total, 0, ',', '.') }}</button>
                        </form>
                    </details>

                    <details class="rounded-lg border border-line bg-white p-3">
                        <summary class="cursor-pointer text-sm font-medium text-danger">Batalkan</summary>
                        <form method="POST" action="{{ route('orders.void', $order) }}" class="mt-3 space-y-2">
                            @csrf
                            <input name="reason" type="text" class="input input-sm" placeholder="Alasan pembatalan" required minlength="3" maxlength="120">
                            <button type="submit" class="btn btn-danger btn-sm w-full">Batalkan order</button>
                        </form>
                    </details>
                </div>
            </div>
        @empty
            <div class="rounded-lg border border-dashed border-line bg-ivory px-6 py-10 text-center xl:col-span-2">
                <p class="text-sm font-medium text-espresso">Belum ada pesanan terbuka.</p>
                <a href="{{ route('pos.index') }}" class="btn btn-secondary btn-sm mt-3">Buat pesanan baru</a>
            </div>
        @endforelse
    </div>

    <h2 class="mt-7 text-base font-semibold text-espresso">Riwayat terbaru</h2>
    <div class="card mt-3 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Order</th>
                    <th>Kasir</th>
                    <th>Status</th>
                    <th class="num">Total</th>
                    <th>Waktu</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recent as $order)
                    <tr>
                        <td class="font-medium">{{ $order->order_no }}</td>
                        <td>{{ $order->cashier?->name }}</td>
                        <td>
                            @if ($order->status === 'paid')
                                <span class="badge badge-success"><x-icon name="check" :size="13" /> Lunas</span>
                            @else
                                <span class="badge badge-danger"><x-icon name="x" :size="13" /> Batal</span>
                            @endif
                        </td>
                        <td class="num">Rp{{ number_format($order->total, 0, ',', '.') }}</td>
                        <td class="text-ink-soft">{{ $order->opened_at?->format('d/m H:i') }}</td>
                        <td class="text-right">
                            @if ($order->status === 'paid')
                                <form method="POST" action="{{ route('orders.reprint', $order) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="btn btn-secondary btn-sm" title="Cetak struk (SALINAN)">
                                        <x-icon name="printer" :size="15" /> Cetak struk
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-ink-soft">Belum ada riwayat.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
