@extends('layouts.app')

@section('title', 'Printer - Nara POS')

@section('content')
    <div>
        <h1 class="font-display text-[28px] font-semibold text-espresso">Printer</h1>
        <p class="mt-1 text-sm text-ink-soft">Stasiun cetak, pemetaan kategori, dan status antrean job.</p>
    </div>

    <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($printers as $printer)
            <div class="card p-4">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-sm font-semibold text-espresso">{{ $printer->name }}</p>
                        <p class="text-[12px] text-ink-soft">{{ $printer->location }}</p>
                    </div>
                    @if ($printer->is_backup)
                        <span class="badge badge-warning">Cadangan</span>
                    @elseif ($printer->last_status === 'online')
                        <span class="badge badge-success"><x-icon name="check" :size="13" /> Online</span>
                    @else
                        <span class="badge badge-neutral"><x-icon name="clock" :size="13" /> Menunggu agent</span>
                    @endif
                </div>
                <div class="mt-3 rounded-lg bg-ivory px-3 py-2 text-[13px]">
                    <p class="tnum text-espresso">{{ $printer->ip }}:{{ $printer->port }}</p>
                    <p class="text-ink-soft">{{ $printer->paper_width_mm }} mm - {{ $printer->chars_per_line }} karakter/baris</p>
                </div>
                <div class="mt-3 flex items-center justify-between">
                    <span class="text-[12px] text-ink-soft">{{ $printer->categories_count }} kategori</span>
                    <form method="POST" action="{{ route('printers.test', $printer) }}">
                        @csrf
                        <button type="submit" class="btn btn-secondary btn-sm"><x-icon name="printer" :size="15" /> Test print</button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-2">
        <div class="card p-4">
            <h2 class="text-base font-semibold text-espresso">Routing kategori</h2>
            <p class="text-[13px] text-ink-soft">Kategori tanpa printer akan memakai printer cadangan.</p>
            <div class="mt-3 space-y-2">
                @foreach ($categories as $category)
                    <form method="POST" action="{{ route('printers.category', $category) }}" class="flex items-center gap-2">
                        @csrf
                        <span class="w-28 shrink-0 text-sm font-medium text-espresso">{{ $category->name }}</span>
                        <select name="printer_id" class="input input-sm flex-1">
                            <option value="">Tanpa printer (cadangan)</option>
                            @foreach ($printers as $printer)
                                <option value="{{ $printer->id }}" @selected($category->printer_id === $printer->id)>{{ $printer->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-secondary btn-sm">Simpan</button>
                    </form>
                @endforeach
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="px-4 pt-4">
                <h2 class="text-base font-semibold text-espresso">Antrean job terbaru</h2>
                <p class="text-[13px] text-ink-soft">Disimulasikan: job menunggu print agent asli di toko.</p>
            </div>
            <div class="mt-2 max-h-[360px] overflow-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Job</th>
                            <th>Printer</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($jobs as $job)
                            <tr>
                                <td>
                                    <p class="font-medium">{{ $job->typeLabel() }}</p>
                                    <p class="text-[12px] text-ink-soft">{{ $job->order?->order_no ?? 'Test print' }} - {{ $job->created_at->format('H:i') }}</p>
                                </td>
                                <td class="text-ink-soft">{{ $job->printer?->name }}</td>
                                <td>
                                    @if ($job->status === 'printed')
                                        <span class="badge badge-success">Tercetak</span>
                                    @elseif ($job->status === 'failed')
                                        <span class="badge badge-danger">Gagal</span>
                                    @else
                                        <span class="badge badge-warning">Menunggu</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-8 text-center text-ink-soft">Belum ada job cetak.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
