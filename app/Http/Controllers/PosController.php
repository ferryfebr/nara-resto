<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Setting;
use App\Services\OrderService;
use App\Services\PrintService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly PrintService $print,
    ) {}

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
            'width' => max(32, (int) (Printer::cashier()?->chars_per_line ?: 48)),
            'kitchen_width' => max(32, (int) ((Printer::kitchen() ?? Printer::cashier())?->chars_per_line ?: 48)),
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
            'print_receipt' => ['sometimes', 'boolean'],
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

        if ($request->boolean('print_receipt') && $order->isOpen()) {
            $this->print->createReceiptJob($order, null, false, 'bill');
        }

        return response()->json([
            'order_no' => $order->order_no,
            'status' => $order->status,
            'total' => $order->total,
            'change' => $change,
            'printbridge' => $this->printBridgePayload($order),
            'message' => $order->status === 'paid'
                ? "Pesanan {$order->order_no} lunas. Struk dan tiket dikirim ke printer."
                : "Pesanan {$order->order_no} tersimpan. Tiket dapur dikirim ke printer.",
        ]);
    }

    /**
     * Payload job pending untuk PrintBridge Android (kasir Bluetooth + dapur LAN).
     *
     * @return array{url:string,content_type:string,ack_base:string,jobs:array<int,array<string,mixed>>}|null
     */
    private function printBridgePayload(Order $order): ?array
    {
        if (! config('printing.bridge.enabled')) {
            return null;
        }

        $config = config('printing.bridge');
        $cashierTypes = ['receipt', 'test'];

        $jobs = PrintJob::query()
            ->with('printer')
            ->where('order_id', $order->id)
            ->where('status', 'pending')
            ->whereNotNull('payload')
            ->orderBy('id')
            ->get()
            ->map(function (PrintJob $job) use ($cashierTypes, $config) {
                $isCashier = in_array($job->type, $cashierTypes, true);

                return [
                    'uuid' => $job->uuid,
                    'type' => $job->type,
                    'station' => $isCashier ? 'cashier' : 'kitchen',
                    'printer' => $isCashier ? $config['cashier_printer'] : $config['kitchen_printer'],
                    'format' => (string) ($job->printer?->paper_width_mm
                        ?: ($isCashier ? $config['cashier_format'] : $config['kitchen_format'])),
                    'payload' => $job->payload,
                ];
            })
            ->filter(fn (array $job) => filled($job['printer']) && filled($job['format']))
            ->sortBy(fn (array $job) => $job['station'] === 'cashier' ? 0 : 1)
            ->values()
            ->all();

        if ($jobs === []) {
            return null;
        }

        return [
            'url' => $config['url'],
            'transport' => $config['transport'],
            'route' => $config['route'],
            'content_type' => $config['raw_content_type'],
            'cashier_package' => $config['cashier_package'],
            'kitchen_package' => $config['kitchen_package'],
            'ack_base' => url('/print/rawbt'),
            'jobs' => $jobs,
        ];
    }
}
