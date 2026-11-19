@extends('layouts.app')

@section('title', 'Dashboard - Nara POS')

@section('content')
    @php
        $maxSeries = max(1, collect($series)->max('value'));
        $width = 720;
        $height = 220;
        $padX = 44;
        $padY = 26;
        $count = count($series);
        $points = [];
        foreach ($series as $i => $row) {
            $x = $count > 1 ? $padX + $i * (($width - $padX * 2) / ($count - 1)) : $width / 2;
            $y = $height - $padY - ($row['value'] / $maxSeries) * ($height - $padY * 2);
            $points[] = round($x, 1).','.round($y, 1);
        }
        $polyline = implode(' ', $points);
        $categoryMax = max(1, (int) $byCategory->max('total'));
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Dashboard</h1>
            <p class="mt-1 text-sm text-ink-soft">Ringkasan penjualan {{ now()->translatedFormat('l, d F Y') }}</p>
        </div>
        <div class="flex items-center gap-2 text-sm text-ink-soft">
            <x-icon name="clock" :size="16" />
            Shift aktif Anda tetap tercatat
        </div>
    </div>

    <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <div class="card p-5">
            <p class="text-[13px] font-medium text-ink-soft">Pendapatan hari ini</p>
            <p class="stat-value mt-2">Rp{{ number_format($revenue, 0, ',', '.') }}</p>
        </div>
        <div class="card p-5">
            <p class="text-[13px] font-medium text-ink-soft">Jumlah order</p>
            <p class="stat-value mt-2">{{ $ordersCount }}</p>
        </div>
        @foreach ($categories as $category)
            <div class="card p-5">
                <p class="text-[13px] font-medium text-ink-soft">{{ $category->name }} terjual</p>
                <p class="stat-value mt-2">{{ (int) ($soldByCategory[$category->id] ?? 0) }}</p>
                <p class="mt-1 text-[13px] text-ink-soft">porsi hari ini</p>
            </div>
        @endforeach
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-3">
        <div class="card p-5 xl:col-span-2">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-espresso">Omset 7 hari</h2>
                    <p class="text-[13px] text-ink-soft">Nominal transaksi lunas per hari</p>
                </div>
                <span class="badge badge-neutral">Rp{{ number_format(collect($series)->sum('value'), 0, ',', '.') }}</span>
            </div>

            <div class="mt-4 overflow-hidden">
                <svg viewBox="0 0 {{ $width }} {{ $height }}" class="h-56 w-full" role="img" aria-label="Grafik omset 7 hari">
                    @for ($g = 0; $g <= 3; $g++)
                        @php $gy = $padY + $g * (($height - $padY * 2) / 3); @endphp
                        <line x1="{{ $padX }}" y1="{{ $gy }}" x2="{{ $width - $padX }}" y2="{{ $gy }}" stroke="#E3D8CA" stroke-width="1" />
                        <text x="4" y="{{ $gy + 4 }}" font-size="10" fill="#7A6A5E">{{ number_format((int) round($maxSeries * (3 - $g) / 3 / 1000)).'k' }}</text>
                    @endfor
                    <polyline points="{{ $polyline }}" fill="none" stroke="#5A3E2B" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
                    @foreach ($series as $i => $row)
                        @php
                            $x = $count > 1 ? $padX + $i * (($width - $padX * 2) / ($count - 1)) : $width / 2;
                            $y = $height - $padY - ($row['value'] / $maxSeries) * ($height - $padY * 2);
                        @endphp
                        <circle cx="{{ round($x, 1) }}" cy="{{ round($y, 1) }}" r="4" fill="#B07B4F" stroke="#FFFFFF" stroke-width="1.5" />
                        <text x="{{ round($x, 1) }}" y="{{ $height - 6 }}" text-anchor="middle" font-size="11" fill="#7A6A5E">{{ $row['label'] }}</text>
                    @endforeach
                </svg>
            </div>

            <div class="mt-3 grid grid-cols-7 gap-1 text-center text-[11px] text-ink-soft">
                @foreach ($series as $row)
                    <div>
                        <p class="tnum font-medium text-espresso">Rp{{ number_format($row['value'] / 1000, 0, ',', '.') }}k</p>
                        <p>{{ $row['date'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card p-5">
            <h2 class="text-lg font-semibold text-espresso">Pendapatan per kategori</h2>
            <p class="text-[13px] text-ink-soft">Hari ini</p>
            <div class="mt-4 space-y-4">
                @forelse ($byCategory as $row)
                    <div>
                        <div class="flex items-center justify-between text-sm">
                            <span class="font-medium text-espresso">{{ $row->name }}</span>
                            <span class="tnum text-ink-soft">Rp{{ number_format($row->total, 0, ',', '.') }}</span>
                        </div>
                        <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-sand">
                            <div class="h-full rounded-full bg-walnut" style="width: {{ max(4, round($row->total / $categoryMax * 100)) }}%"></div>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-ink-soft">Belum ada transaksi hari ini.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="flex items-center justify-between px-5 pt-5">
                <h2 class="text-lg font-semibold text-espresso">Aktivitas terbaru</h2>
                <a href="{{ route('orders.index') }}" class="text-sm font-medium text-walnut hover:text-walnut-dark">Lihat semua</a>
            </div>
            <div class="mt-3 overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Kasir</th>
                            <th>Status</th>
                            <th class="num">Total</th>
                            <th>Waktu</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentOrders as $order)
                            <tr>
                                <td class="font-medium">{{ $order->order_no }}</td>
                                <td>{{ $order->cashier?->name }}</td>
                                <td>
                                    @if ($order->status === 'paid')
                                        <span class="badge badge-success"><x-icon name="check" :size="13" /> Lunas</span>
                                    @elseif ($order->status === 'void')
                                        <span class="badge badge-danger"><x-icon name="x" :size="13" /> Batal</span>
                                    @else
                                        <span class="badge badge-warning"><x-icon name="clock" :size="13" /> Terbuka</span>
                                    @endif
                                </td>
                                <td class="num">Rp{{ number_format($order->total, 0, ',', '.') }}</td>
                                <td class="text-ink-soft">{{ $order->opened_at?->format('d/m H:i') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-8 text-center text-ink-soft">Belum ada order.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="text-lg font-semibold text-espresso">Antrean cetak</h2>
            <div class="mt-4 space-y-3">
                <div class="flex items-center justify-between rounded-md bg-warning-bg px-3 py-3">
                    <span class="flex items-center gap-2 text-sm text-warning"><x-icon name="clock" :size="16" /> Menunggu</span>
                    <span class="tnum text-lg font-bold text-warning">{{ $pendingJobs }}</span>
                </div>
                <div class="flex items-center justify-between rounded-md bg-danger-bg px-3 py-3">
                    <span class="flex items-center gap-2 text-sm text-danger"><x-icon name="alert" :size="16" /> Gagal</span>
                    <span class="tnum text-lg font-bold text-danger">{{ $failedJobs }}</span>
                </div>
            </div>
            <p class="mt-4 text-[13px] leading-relaxed text-ink-soft">
                Job menunggu akan diambil print agent di toko. Bila gagal, banner peringatan muncul di seluruh layar sampai ditangani.
            </p>
            <a href="{{ route('printers.index') }}" class="btn btn-secondary mt-4 w-full">Buka panel printer</a>
        </div>
    </div>
@endsection
