<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Printer;
use App\Models\PrintJob;
use Illuminate\Support\Str;

class PrintService
{
    public function createKitchenJobs(Order $order, int $batchNo = 1, string $type = 'kitchen'): int
    {
        $order->loadMissing(['items.menuItem.category', 'cashier']);
        $backup = Printer::backup();
        $warnings = 0;

        $groups = $order->items
            ->where('status', 'active')
            ->where('batch_no', $batchNo)
            ->groupBy(function ($item) use ($backup, &$warnings) {
                $printer = $item->menuItem?->category?->printer;

                if (! $printer) {
                    $warnings++;

                    return $backup?->id;
                }

                return $printer->id;
            })
            ->filter(fn ($items, $printerId) => $printerId !== null);

        foreach ($groups as $printerId => $items) {
            $printer = Printer::find($printerId);
            if (! $printer) {
                continue;
            }

            $payload = PrintFormatter::for($printer)->kitchen($order, $items, $type);

            PrintJob::firstOrCreate(
                ['dedupe_key' => "order:{$order->id}:batch:{$batchNo}:printer:{$printerId}:{$type}"],
                [
                    'uuid' => (string) Str::uuid(),
                    'order_id' => $order->id,
                    'printer_id' => $printerId,
                    'type' => $type,
                    'batch_no' => $batchNo,
                    'payload' => $payload,
                    'status' => 'pending',
                    'next_attempt_at' => now(),
                ]
            );
        }

        return $warnings;
    }

    public function createReceiptJob(Order $order, ?Printer $printer = null, bool $copy = false): ?PrintJob
    {
        $printer ??= Printer::cashier() ?? Printer::where('is_backup', false)->first();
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
        $order->loadMissing(['items.menuItem.category', 'cashier']);
        $backup = Printer::backup();

        $groups = $order->items
            ->where('status', 'active')
            ->groupBy(fn ($item) => $item->menuItem?->category?->printer?->id ?? $backup?->id)
            ->filter(fn ($items, $printerId) => $printerId !== null);

        foreach ($groups as $printerId => $items) {
            $printer = Printer::find($printerId);
            if (! $printer) {
                continue;
            }

            PrintJob::create([
                'uuid' => (string) Str::uuid(),
                'order_id' => $order->id,
                'printer_id' => $printerId,
                'type' => 'void',
                'batch_no' => (int) $order->items->max('batch_no'),
                'payload' => PrintFormatter::for($printer)->kitchen($order, $items, 'void'),
                'status' => 'pending',
                'next_attempt_at' => now(),
                'dedupe_key' => "order:{$order->id}:void:printer:{$printerId}:".Str::uuid(),
            ]);
        }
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
