<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Setting;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(Request $request): View
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->with(['menuItems' => fn ($q) => $q->orderBy('sort_order')->orderBy('name'), 'menuItems.variants'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $menu = $categories->map(fn ($category) => [
            'id' => $category->id,
            'name' => $category->name,
            'items' => $category->menuItems->map(fn ($item) => [
                'id' => $item->id,
                'name' => $item->name,
                'price' => $item->price,
                'available' => ! $item->isSoldOut(),
                'sold_out_reason' => ! $item->is_available ? 'Habis' : ($item->track_stock && $item->stock_qty <= 0 ? 'Stok habis' : null),
                'stock' => $item->track_stock ? $item->stock_qty : null,
                'variants' => $item->variants->map(fn ($v) => [
                    'id' => $v->id,
                    'name' => $v->name,
                    'price' => $v->price,
                    'available' => $v->is_available,
                ])->values(),
            ])->values(),
        ])->values();

        $shift = $request->user()->activeShift();

        $outlet = [
            'name' => Setting::get('outlet_name', 'NARA RESTO'),
            'address' => Setting::get('outlet_address', ''),
            'footer' => Setting::get('receipt_footer', 'Terima kasih'),
            'width' => max(32, (int) (\App\Models\Printer::cashier()?->chars_per_line ?: 48)),
            'kitchen_width' => max(32, (int) ((\App\Models\Printer::kitchen() ?? \App\Models\Printer::cashier())?->chars_per_line ?: 48)),
            'cashier' => $request->user()->name,
        ];

        return view('pos.index', compact('categories', 'menu', 'shift', 'outlet'));
    }

    public function nextNumber(): JsonResponse
    {
        return response()->json([
            'order_no' => $this->orders->nextOrderNo(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:100'],
            'type' => ['required', 'in:dine-in,takeaway'],
            'table_label' => ['nullable', 'string', 'max:30'],
            'queue_no' => ['nullable', 'string', 'max:20'],
            'customer_name' => ['nullable', 'string', 'max:60'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['required', 'integer', 'exists:menu_items,id'],
            'items.*.variant_id' => ['nullable', 'integer', 'exists:menu_item_variants,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.note' => ['nullable', 'string', 'max:120'],
            'pay' => ['sometimes', 'boolean'],
            'method' => ['nullable', 'in:cash,qris,card,transfer'],
            'cash_received' => ['nullable', 'integer', 'min:0'],
        ]);

        $order = $this->orders->create($request->user(), $data);

        $change = 0;
        if ($request->boolean('pay') && $order->isOpen()) {
            $payment = $this->orders->pay(
                $order,
                $request->user(),
                $data['method'] ?? 'cash',
                isset($data['cash_received']) ? (int) $data['cash_received'] : null,
            );
            $change = $payment->change_amount;
            $order->refresh();
        }

        return response()->json([
            'order_no' => $order->order_no,
            'status' => $order->status,
            'total' => $order->total,
            'change' => $change,
            'message' => $order->status === 'paid'
                ? "Pesanan {$order->order_no} lunas. Struk dan tiket dikirim ke printer."
                : "Pesanan {$order->order_no} tersimpan. Tiket dapur dikirim ke printer.",
        ]);
    }
}
