<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintJob;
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

        $paidInRange = Order::where('status', 'paid')
            ->when($from, fn ($q) => $q->where('paid_at', '>=', $from))
            ->where('paid_at', '<=', $to);

        $revenue = (int) (clone $paidInRange)->sum('total');
        $ordersCount = (int) (clone $paidInRange)->count();

        $soldByCategory = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->join('categories', 'categories.id', '=', 'menu_items.category_id')
            ->where('orders.status', 'paid')
            ->where('orders.paid_at', '<=', $to)
            ->when($from, fn ($q) => $q->where('orders.paid_at', '>=', $from))
            ->where('order_items.status', 'active')
            ->selectRaw('categories.id as category_id, SUM(order_items.qty) as qty')
            ->groupBy('categories.id')
            ->pluck('qty', 'category_id');

        $categories = Category::orderBy('sort_order')->orderBy('name')->get();

        $seriesStart = $from ? $from->copy()->startOfDay() : $this->firstPaidDay($to);
        $seriesStart = $seriesStart->greaterThan($to) ? $to->copy()->startOfDay() : $seriesStart;
        $spanDays = $seriesStart->diffInDays($to->copy()->startOfDay()) + 1;

        $series = [];
        if ($spanDays <= 31) {
            for ($i = 0; $i < $spanDays; $i++) {
                $day = $seriesStart->copy()->addDays($i);
                $series[] = [
                    'label' => $day->translatedFormat('D'),
                    'date' => $day->format('d/m'),
                    'value' => (int) Order::where('status', 'paid')
                        ->whereBetween('paid_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
                        ->sum('total'),
                ];
            }
        } else {
            $cursor = $seriesStart->copy()->startOfMonth();
            while ($cursor->lessThanOrEqualTo($to)) {
                $monthStart = $cursor->copy()->startOfMonth();
                $monthEnd = $cursor->copy()->endOfMonth()->greaterThan($to) ? $to->copy() : $cursor->copy()->endOfMonth();
                $series[] = [
                    'label' => $monthStart->translatedFormat('M'),
                    'date' => $monthStart->format('m/Y'),
                    'value' => (int) Order::where('status', 'paid')
                        ->whereBetween('paid_at', [$monthStart, $monthEnd])
                        ->sum('total'),
                ];
                $cursor->addMonth();
            }
        }

        $byCategory = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->join('categories', 'categories.id', '=', 'menu_items.category_id')
            ->where('orders.status', 'paid')
            ->where('orders.paid_at', '<=', $to)
            ->when($from, fn ($q) => $q->where('orders.paid_at', '>=', $from))
            ->select('categories.name', DB::raw('SUM(order_items.unit_price * order_items.qty) as total'))
            ->groupBy('categories.name')
            ->orderByDesc('total')
            ->get();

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

    private function firstPaidDay(Carbon $to): Carbon
    {
        $first = Order::where('status', 'paid')->min('paid_at');
        if (! $first) {
            return $to->copy()->startOfDay();
        }

        return Carbon::parse($first)->startOfDay();
    }
}