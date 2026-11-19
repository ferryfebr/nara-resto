<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $today = now()->startOfDay();

        $paidToday = Order::where('status', 'paid')->where('paid_at', '>=', $today);

        $revenue = (int) (clone $paidToday)->sum('total');
        $ordersCount = (int) (clone $paidToday)->count();

        $soldByCategory = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->join('categories', 'categories.id', '=', 'menu_items.category_id')
            ->where('orders.status', 'paid')
            ->where('orders.paid_at', '>=', $today)
            ->where('order_items.status', 'active')
            ->selectRaw('categories.id as category_id, SUM(order_items.qty) as qty')
            ->groupBy('categories.id')
            ->pluck('qty', 'category_id');

        $categories = Category::orderBy('sort_order')->orderBy('name')->get();

        $series = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = now()->subDays($i);
            $series[] = [
                'label' => $day->translatedFormat('D'),
                'date' => $day->format('d/m'),
                'value' => (int) Order::where('status', 'paid')
                    ->whereBetween('paid_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
                    ->sum('total'),
            ];
        }

        $byCategory = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->join('categories', 'categories.id', '=', 'menu_items.category_id')
            ->where('orders.status', 'paid')
            ->where('orders.paid_at', '>=', $today)
            ->select('categories.name', DB::raw('SUM(order_items.unit_price * order_items.qty) as total'))
            ->groupBy('categories.name')
            ->orderByDesc('total')
            ->get();

        $recentOrders = Order::with('cashier')->latest('opened_at')->limit(8)->get();
        $failedJobs = PrintJob::where('status', 'failed')->count();
        $pendingJobs = PrintJob::whereIn('status', ['pending', 'claimed'])->count();

        return view('dashboard', compact(
            'revenue', 'ordersCount', 'soldByCategory', 'categories',
            'series', 'byCategory', 'recentOrders', 'failedJobs', 'pendingJobs'
        ));
    }
}
