<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Printer;
use App\Models\PrintJob;
use Illuminate\Support\Str;

/**
 * Cetak hanya dua stasiun: KASIR (struk) dan DAPUR (tiket dapur).
 * Semua item dapur menuju printer dapur; struk selalu ke printer kasir.
 */
class PrintService
{
    public function createKitchenJobs(Order $order, int $batchNo = 1, string $type = 'kitchen'): int
    {
        $printer = Printer::kitchen() ?? Printer::cashier();
        if (! $printer) {
            return 0;
        }

        $order->loadMissing(['items.menuItem.category', 'cashier']);

        $items = $order->items
            ->where('status', 'active')
            ->where('batch_no', $batchNo);

        if ($items->isEmpty()) {
            return 0;
        }

        PrintJob::firstOrCreate(
            ['dedupe_key' => "order:{$order->id}:batch:{$batchNo}:printer:{$printer->id}:{$type}"],
            [
                'uuid' => (string) Str::uuid(),
                'order_id' => $order->id,
                'printer_id' => $printer->id,
                'type' => $type,
                'batch_no' => $batchNo,
                'payload' => PrintFormatter::for($printer)->kitchen($order, $items, $type),
                'status' => 'pending',
                'next_attempt_at' => now(),
            ]
        );

        return 0;
    }

    public function createReceiptJob(Order $order, ?Printer $printer = null, bool $copy = false): ?PrintJob
    {
        $printer ??= Printer::cashier();
        if (! $printer) {
            return null;
        }

        $order->loadMissing(['items', 'payments', 'cashier']);
        $payload = PrintFormatter::for($printer)->receipt($order, $order->items, $order->payments, $copy);
        $suffix = $copy ? ':copy:'.Str::uuid() : ':receipt';

        return PrintJob::create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'printer_id' => $printer->id,
            'type' => 'receipt',
            'batch_no' => 1,
            'payload' => $payload,
            'status' => 'pending',
            'next_attempt_at' => now(),
            'is_reprint' => $copy,
            'dedupe_key' => "order:{$order->id}{$suffix}",
        ]);
    }

    public function createVoidJobs(Order $order): void
    {
        $printer = Printer::kitchen() ?? Printer::cashier();
        if (! $printer) {
            return;
        }

        $order->loadMissing(['items.menuItem.category', 'cashier']);

        $items = $order->items->where('status', 'active');
        if ($items->isEmpty()) {
            return;
        }

        PrintJob::create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'printer_id' => $printer->id,
            'type' => 'void',
            'batch_no' => (int) $order->items->max('batch_no'),
            'payload' => PrintFormatter::for($printer)->kitchen($order, $items, 'void'),
            'status' => 'pending',
            'next_attempt_at' => now(),
            'dedupe_key' => "order:{$order->id}:void:printer:{$printer->id}:".Str::uuid(),
        ]);
    }

    public function createTestJob(Printer $printer): PrintJob
    {
        return PrintJob::create([
            'uuid' => (string) Str::uuid(),
            'order_id' => null,
            'printer_id' => $printer->id,
            'type' => 'test',
            'batch_no' => 1,
            'payload' => PrintFormatter::for($printer)->test(),
            'status' => 'pending',
            'next_attempt_at' => now(),
            'dedupe_key' => 'test:'.$printer->id.':'.Str::uuid(),
        ]);
    }
}
