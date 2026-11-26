<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\ActivityLogger;
use App\Services\OrderService;
use App\Services\PrintService;
use App\Support\ExcelExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly PrintService $print,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $base = Order::query()->when($user->isKasir(), fn ($q) => $q->where('cashier_id', $user->id));

        $open = (clone $base)->where('status', 'open')
            ->with(['items', 'printJobs'])
            ->orderBy('opened_at')
            ->get();

        $recent = (clone $base)->whereIn('status', ['paid', 'void'])
            ->with('cashier')
            ->latest('opened_at')
            ->limit(20)
            ->get();

        $failedJobs = (clone $base)->whereHas('printJobs', fn ($q) => $q->where('status', 'failed'))->count();

        return view('orders.index', compact('open', 'recent', 'failedJobs'));
    }

    public function completed(Request $request): View
    {
        $filters = $this->completedFilters($request);
        $orders = $this->completedQuery($request, $filters)->with('cashier')->latest('opened_at')->paginate(25)->withQueryString();

        $summary = [
            'count' => $this->completedQuery($request, $filters)->count(),
            'total' => (int) $this->completedQuery($request, $filters)->sum('total'),
        ];

        return view('orders.completed', compact('orders', 'filters', 'summary'));
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->completedFilters($request);
        $orders = $this->completedQuery($request, $filters)->with(['cashier', 'payments', 'items'])->latest('opened_at')->get();

        $rows = $orders->map(fn (Order $order) => [
            $order->order_no,
            $order->opened_at?->format('Y-m-d'),
            $order->opened_at?->format('H:i'),
            $order->cashier?->name,
            $order->type,
            $order->table_label ?: $order->queue_no,
            $order->status,
            $order->payments->pluck('method')->unique()->join('+') ?: '-',
            $order->items->sum('qty'),
            $order->subtotal,
            $order->total,
        ])->all();

        return ExcelExport::download(
            'transaksi-'.$filters['from'].'-sd-'.$filters['to'].'.xlsx',
            'Transaksi',
            [
                ['header' => 'No Order', 'width' => 20],
                ['header' => 'Tanggal', 'width' => 12],
                ['header' => 'Jam', 'width' => 8],
                ['header' => 'Kasir', 'width' => 22],
                ['header' => 'Tipe', 'width' => 12],
                ['header' => 'Meja/Antrian', 'width' => 14],
                ['header' => 'Status', 'width' => 10],
                ['header' => 'Metode Bayar', 'width' => 14],
                ['header' => 'Jumlah Item', 'width' => 12],
                ['header' => 'Subtotal', 'width' => 16, 'format' => '#,##0'],
                ['header' => 'Total', 'width' => 16, 'format' => '#,##0'],
            ],
            $rows,
        );
    }

    public function pay(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        $data = $request->validate([
            'method' => ['required', 'in:cash,qris,card,transfer'],
            'cash_received' => ['nullable', 'integer', 'min:0'],
            'reference' => ['nullable', 'string', 'max:60'],
        ]);

        $payment = $this->orders->pay(
            $order,
            $request->user(),
            $data['method'],
            isset($data['cash_received']) ? (int) $data['cash_received'] : null,
            $data['reference'] ?? null,
        );

        return back()->with('success', "Pesanan {$order->order_no} lunas. Kembalian Rp".number_format($payment->change_amount, 0, ',', '.').'.');
    }

    public function void(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:120'],
        ]);

        $this->orders->void($order, $request->user(), $data['reason']);

        return back()->with('success', "Pesanan {$order->order_no} dibatalkan. Tiket batal dikirim ke printer.");
    }

    public function reprint(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        if ($order->status !== 'paid') {
            return back()->withErrors(['print' => 'Struk hanya bisa dicetak ulang untuk transaksi lunas.']);
        }

        $job = $this->print->createReceiptJob($order, null, true);

        if (! $job) {
            return back()->withErrors(['print' => 'Printer kasir belum dikonfigurasi.']);
        }

        ActivityLogger::log('order_reprint', "Cetak ulang struk {$order->order_no}", $order);

        return back()->with('success', "Struk SALINAN {$order->order_no} dikirim ke printer kasir.");
    }

    /**
     * @return array{from:string, to:string, status:string, search:?string}
     */
    private function completedFilters(Request $request): array
    {
        return [
            'from' => $request->date('from')?->format('Y-m-d') ?? now()->startOfMonth()->format('Y-m-d'),
            'to' => $request->date('to')?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'status' => in_array($request->query('status'), ['paid', 'void', 'all'], true) ? $request->query('status') : 'paid',
            'search' => $request->query('search'),
        ];
    }

    private function completedQuery(Request $request, array $filters)
    {
        return Order::query()
            ->when($request->user()->isKasir(), fn ($q) => $q->where('cashier_id', $request->user()->id))
            ->whereBetween('opened_at', [
                Carbon::parse($filters['from'])->startOfDay(),
                Carbon::parse($filters['to'])->endOfDay(),
            ])
            ->when($filters['status'] !== 'all', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['status'] === 'all', fn ($q) => $q->whereIn('status', ['paid', 'void']))
            ->when($filters['search'], fn ($q) => $q->where('order_no', 'like', '%'.$filters['search'].'%'));
    }

    private function authorizeOrder(Request $request, Order $order): void
    {
        $user = $request->user();
        if ($user->isKasir() && (int) $order->cashier_id !== (int) $user->id) {
            abort(403, 'Anda hanya bisa mengakses order milik sendiri.');
        }
    }
}
