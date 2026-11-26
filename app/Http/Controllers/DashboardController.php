<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\DailySummary;
use App\Models\Order;
use App\Models\PrintJob;
use App\Services\StorageGuard;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $today = now()->startOfDay();

        $range = $request->query('range');
        $fromInput = $request->date('from');
        $toInput = $request->date('to');

        if ($fromInput || $toInput) {
            $range = $range ?: 'custom';
        } elseif (! in_array($range, ['7d', '1m', 'all'], true)) {
            $range = 'today';
        }

        [$from, $to, $preset] = match ($range) {
            '7d' => [now()->subDays(6)->startOfDay(), now()->endOfDay(), '7d'],
            '1m' => [now()->subDays(29)->startOfDay(), now()->endOfDay(), '1m'],
            'all' => [null, now()->endOfDay(), 'all'],
            'custom' => [
                ($fromInput ?: $toInput)->copy()->startOfDay(),
                ($toInput ?: $fromInput)->copy()->endOfDay(),
                'custom',
            ],
            default => [$today, now()->endOfDay(), 'today'],
        };

        if ($from && $to && $from->greaterThan($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        // Pastikan ringkasan harian terbaru tersedia agar data lama tetap terhitung
        // walau detail transaksinya sudah dipangkas auto-clean.
        app(StorageGuard::class)->archiveDailySummaries(2);

        $summariesInRange = DailySummary::query()
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from->toDateString()))
            ->whereDate('date', '<=', $to->toDateString());

        $revenue = (int) (clone $summariesInRange)->sum('revenue');
        $ordersCount = (int) (clone $summariesInRange)->sum('orders_count');

        $categoryQty = [];
        $categoryRevenue = [];
        $categoryNames = [];

        foreach ((clone $summariesInRange)->get(['category_data']) as $summaryRow) {
            foreach (($summaryRow->category_data ?? []) as $categoryRow) {
                $categoryId = (int) ($categoryRow['id'] ?? 0);
                $categoryQty[$categoryId] = ($categoryQty[$categoryId] ?? 0) + (int) ($categoryRow['qty'] ?? 0);
                $categoryRevenue[$categoryId] = ($categoryRevenue[$categoryId] ?? 0) + (int) ($categoryRow['revenue'] ?? 0);
                $categoryNames[$categoryId] = $categoryRow['name'] ?? ('#'.$categoryId);
            }
        }

        $soldByCategory = collect($categoryQty);

        $categories = Category::orderBy('sort_order')->orderBy('name')->get();

        $seriesStart = $from ? $from->copy()->startOfDay() : $this->firstSummaryDay($to);
        $seriesStart = $seriesStart->greaterThan($to) ? $to->copy()->startOfDay() : $seriesStart;
        $spanDays = $seriesStart->diffInDays($to->copy()->startOfDay()) + 1;

        $series = [];
        if ($spanDays <= 31) {
            $daily = DailySummary::query()
                ->whereDate('date', '>=', $seriesStart->toDateString())
                ->whereDate('date', '<=', $to->toDateString())
                ->pluck('revenue', 'date')
                ->mapWithKeys(fn ($value, $key) => [substr((string) $key, 0, 10) => (int) $value]);

            for ($i = 0; $i < $spanDays; $i++) {
                $day = $seriesStart->copy()->addDays($i);
                $series[] = [
                    'label' => $day->translatedFormat('D'),
                    'date' => $day->format('d/m'),
                    'value' => (int) ($daily[$day->format('Y-m-d')] ?? 0),
                ];
            }
        } else {
            $parts = DB::connection()->getDriverName() === 'sqlite'
                ? "strftime('%Y-%m', date)"
                : "DATE_FORMAT(date, '%Y-%m')";

            $monthly = DailySummary::query()
                ->whereDate('date', '>=', $seriesStart->toDateString())
                ->whereDate('date', '<=', $to->toDateString())
                ->selectRaw("{$parts} as ym, SUM(revenue) as revenue")
                ->groupBy('ym')
                ->pluck('revenue', 'ym');

            $cursor = $seriesStart->copy()->startOfMonth();
            while ($cursor->lessThanOrEqualTo($to)) {
                $key = $cursor->format('Y-m');
                $series[] = [
                    'label' => $cursor->translatedFormat('M'),
                    'date' => $cursor->format('m/Y'),
                    'value' => (int) ($monthly[$key] ?? 0),
                ];
                $cursor->addMonth();
            }
        }

        $byCategory = collect($categoryRevenue)
            ->map(fn ($total, $categoryId) => (object) [
                'name' => $categoryNames[$categoryId] ?? ('#'.$categoryId),
                'total' => (int) $total,
            ])
            ->sortByDesc('total')
            ->values();

        $recentOrders = Order::with('cashier')->latest('opened_at')->limit(8)->get();
        $failedJobs = PrintJob::where('status', 'failed')->count();
        $pendingJobs = PrintJob::whereIn('status', ['pending', 'claimed'])->count();

        $filters = [
            'range' => $preset,
            'from' => $from?->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
        ];

        $rangeLabel = match ($preset) {
            'today' => 'hari ini',
            '7d' => '7 hari terakhir',
            '1m' => '30 hari terakhir',
            'all' => 'semua waktu',
            default => $from->translatedFormat('d M Y').' - '.$to->translatedFormat('d M Y'),
        };

        return view('dashboard', compact(
            'revenue', 'ordersCount', 'soldByCategory', 'categories',
            'series', 'byCategory', 'recentOrders', 'failedJobs', 'pendingJobs',
            'filters', 'rangeLabel'
        ));
    }

    private function firstSummaryDay(Carbon $to): Carbon
    {
        $first = DailySummary::min('date');
        if (! $first) {
            return $to->copy()->startOfDay();
        }

        return Carbon::parse($first)->startOfDay();
    }
}