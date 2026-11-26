<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(private readonly PrintService $print) {}

    /**
     * @param  array{type?:string, table_label?:?string, queue_no?:?string, idempotency_key:string, items:array<int,array{menu_item_id:int, variant_id?:?int, qty:int, note?:?string}>}  $payload
     */
    public function create(User $user, array $payload): Order
    {
        $existing = Order::where('idempotency_key', $payload['idempotency_key'])->first();
        if ($existing) {
            if ((int) $existing->cashier_id !== (int) $user->id) {
                throw ValidationException::withMessages(['order' => 'Kunci idempotensi sudah dipakai.']);
            }

            return $existing;
        }

        $shift = $user->activeShift();
        if (! $shift) {
            throw ValidationException::withMessages(['shift' => 'Buka shift dulu sebelum membuat pesanan.']);
        }

        $order = DB::transaction(function () use ($user, $payload, $shift) {
            $order = Order::create([
                'order_no' => $this->nextOrderNo(),
                'table_label' => $payload['table_label'] ?? null,
                'queue_no' => $payload['queue_no'] ?? null,
                'customer_name' => isset($payload['customer_name']) ? trim(substr((string) $payload['customer_name'], 0, 60)) ?: null : null,
                'type' => $payload['type'] ?? 'dine-in',
                'status' => 'open',
                'subtotal' => 0,
                'total' => 0,
                'cashier_id' => $user->id,
                'shift_id' => $shift->id,
                'idempotency_key' => $payload['idempotency_key'],
                'opened_at' => now(),
            ]);

            $subtotal = 0;

            foreach ($payload['items'] as $row) {
                $menu = MenuItem::with('variants')->lockForUpdate()->find($row['menu_item_id'] ?? null);
                if (! $menu || ! $menu->is_available || ($menu->track_stock && $menu->stock_qty <= 0)) {
                    throw ValidationException::withMessages(['items' => 'Ada item yang tidak tersedia.']);
                }

                $qty = max(1, min(99, (int) ($row['qty'] ?? 1)));
                $unitPrice = $menu->price;
                $name = $menu->name;
                $variant = null;

                if (! empty($row['variant_id'])) {
                    $variant = $menu->variants->firstWhere('id', (int) $row['variant_id']);
                    if (! $variant || ! $variant->is_available) {
                        throw ValidationException::withMessages(['items' => 'Varian item tidak tersedia.']);
                    }
                    $unitPrice = $variant->price;
                    $name .= ' - '.$variant->name;
                }

                if ($menu->track_stock) {
                    if ($menu->stock_qty < $qty) {
                        throw ValidationException::withMessages(['items' => "Stok {$menu->name} tidak cukup."]);
                    }

                    $menu->decrement('stock_qty', $qty);
                    StockMovement::create([
                        'menu_item_id' => $menu->id,
                        'type' => 'sale',
                        'qty_delta' => -$qty,
                        'stock_after' => $menu->stock_qty,
                        'reason' => 'Penjualan',
                        'order_id' => $order->id,
                        'user_id' => $user->id,
                    ]);
                }

                OrderItem::create([
                    'order_id' => $order->id,
                    'menu_item_id' => $menu->id,
                    'variant_id' => $variant?->id,
                    'name_snapshot' => $name,
                    'unit_price' => $unitPrice,
                    'qty' => $qty,
                    'note' => isset($row['note']) ? trim(substr($row['note'], 0, 120)) : null,
                    'batch_no' => 1,
                    'status' => 'active',
                ]);

                $subtotal += $unitPrice * $qty;
            }

            if ($subtotal <= 0) {
                throw ValidationException::withMessages(['items' => 'Pesanan kosong.']);
            }

            $order->update(['subtotal' => $subtotal, 'total' => $subtotal]);
            $order->load(['items.menuItem.category', 'cashier']);

            $this->print->createKitchenJobs($order, 1, 'kitchen');

            return $order->fresh(['items', 'payments', 'cashier', 'printJobs']);
        });

        ActivityLogger::log('order_created', "Pesanan {$order->order_no} dibuat", $order, ['total' => $order->total], $user);

        if ($order->id % 200 === 0) {
            $guard = app(StorageGuard::class);
            $guard->trimOrders();
            $guard->trimActivityLogs();
        }

        return $order;
    }

    public function pay(Order $order, User $user, string $method, ?int $cashReceived = null, ?string $reference = null): Payment
    {
        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['order' => 'Order ini tidak berstatus terbuka.']);
        }

        $method = in_array($method, ['cash', 'qris', 'card', 'transfer'], true) ? $method : 'cash';
        $total = (int) $order->total;
        $change = 0;
        $amount = $total;

        if ($method === 'cash') {
            $cashReceived = (int) $cashReceived;
            if ($cashReceived < $total) {
                throw ValidationException::withMessages(['cash_received' => 'Uang tunai kurang dari total.']);
            }
            $change = $cashReceived - $total;
        } else {
            $cashReceived = null;
        }

        $payment = DB::transaction(function () use ($order, $user, $method, $amount, $cashReceived, $change, $reference) {
            $payment = Payment::create([
                'order_id' => $order->id,
                'method' => $method,
                'amount' => $amount,
                'cash_received' => $cashReceived,
                'change_amount' => $change,
                'reference' => $reference,
                'received_by' => $user->id,
                'paid_at' => now(),
            ]);

            $order->update(['status' => 'paid', 'paid_at' => now()]);
            $order->load(['items', 'payments', 'cashier']);

            $this->print->createReceiptJob($order);

            return $payment;
        });

        ActivityLogger::log('order_paid', "Pesanan {$order->order_no} lunas ({$method})", $order, ['total' => $order->total, 'change' => $change], $user);

        return $payment;
    }

    public function void(Order $order, User $user, string $reason, ?User $approver = null): Order
    {
        if ($order->status === 'void') {
            throw ValidationException::withMessages(['order' => 'Order sudah dibatalkan.']);
        }

        if ($order->status === 'paid' && ! $user->isOwner()) {
            throw ValidationException::withMessages(['order' => 'Pembatalan setelah bayar butuh persetujuan owner.']);
        }

        $order = DB::transaction(function () use ($order, $user, $reason, $approver) {
            $order->load('items');

            $this->print->createVoidJobs($order);

            foreach ($order->items as $item) {
                if ($item->status !== 'active') {
                    continue;
                }

                $item->update([
                    'status' => 'void',
                    'void_reason' => $reason,
                    'voided_by' => $user->id,
                ]);

                $menu = $item->menuItem;
                if ($menu?->track_stock) {
                    $menu->increment('stock_qty', $item->qty);
                    StockMovement::create([
                        'menu_item_id' => $menu->id,
                        'type' => 'void_return',
                        'qty_delta' => $item->qty,
                        'stock_after' => $menu->stock_qty,
                        'reason' => $reason,
                        'order_id' => $order->id,
                        'user_id' => $user->id,
                    ]);
                }
            }

            $order->update([
                'status' => 'void',
                'voided_at' => now(),
                'void_reason' => $reason,
                'voided_by' => $user->id,
                'void_approved_by' => $user->isOwner() ? $user->id : $approver?->id,
            ]);

            return $order->fresh(['items', 'payments']);
        });

        ActivityLogger::log('order_void', "Pesanan {$order->order_no} dibatalkan", $order, ['reason' => $reason], $user);

        return $order;
    }

    public function nextOrderNo(): string
    {
        $prefix = 'A-'.now()->format('Ymd').'-';
        $last = Order::where('order_no', 'like', $prefix.'%')
            ->orderByDesc('order_no')
            ->lockForUpdate()
            ->first();

        $seq = $last ? ((int) substr($last->order_no, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }
}
