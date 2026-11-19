<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Printer;
use App\Models\Setting;

class PrintFormatter
{
    public function __construct(private readonly Printer $printer) {}

    public static function for(Printer $printer): self
    {
        return new self($printer);
    }

    public function kitchen(Order $order, iterable $items, string $type = 'kitchen'): string
    {
        $width = $this->width();
        $lines = [];
        $lines[] = str_repeat('=', $width);

        $title = match ($type) {
            'kitchen_add' => '*** TAMBAHAN ***',
            'void' => '*** BATAL ***',
            default => 'DAPUR - '.strtoupper($this->clean($this->printer->name)),
        };

        $lines[] = $this->twoCol($title, $order->opened_at?->format('d/m H:i') ?? now()->format('d/m H:i'));
        $lines[] = $this->twoCol(
            'MEJA '.($order->table_label ?: '-'),
            strtoupper($order->type).'   '.$order->order_no
        );
        $lines[] = str_repeat('=', $width);

        foreach ($items as $item) {
            $name = strtoupper($this->clean($item->name_snapshot));
            $lines[] = $item->qty.'   '.$name;
            if ($item->note) {
                $lines[] = '      >> '.strtoupper($this->clean($item->note));
            }
        }

        $lines[] = str_repeat('-', $width);
        $lines[] = $this->twoCol('Kasir: '.$this->clean($order->cashier?->name ?? '-'), 'Batch '.$order->items->max('batch_no'));
        $lines[] = str_repeat('=', $width);

        return $this->payload($lines);
    }

    public function receipt(Order $order, iterable $items, iterable $payments, bool $copy = false): string
    {
        $width = $this->width();
        $outlet = $this->clean(Setting::get('outlet_name', 'NARA RESTO'));
        $address = $this->clean(Setting::get('outlet_address', 'Alamat outlet'));
        $lines = [];

        if ($copy) {
            $lines[] = $this->center('*** SALINAN ***', $width);
        }

        $lines[] = str_repeat('=', $width);
        $lines[] = $this->center(strtoupper($outlet), $width);
        $lines[] = $this->center($address, $width);
        $lines[] = str_repeat('=', $width);
        $lines[] = $this->twoCol('No    : '.$order->order_no, 'Kasir: '.$this->clean($order->cashier?->name ?? '-'));
        $lines[] = $this->twoCol(
            'Meja  : '.($order->table_label ?: '-').' ('.$order->type.')',
            $order->opened_at?->format('d/m/y H:i') ?? now()->format('d/m/y H:i')
        );
        $lines[] = str_repeat('-', $width);

        foreach ($items as $item) {
            $qty = $item->qty.' x '.substr($this->clean($item->name_snapshot), 0, $width - 22);
            $lines[] = $this->twoCol($qty, number_format($item->lineTotal(), 0, ',', '.'));
            if ($item->note) {
                $lines[] = '    '.$this->clean($item->note);
            }
        }

        $lines[] = str_repeat('-', $width);
        $lines[] = $this->twoCol('Subtotal', number_format($order->subtotal, 0, ',', '.'));
        $lines[] = $this->twoCol('TOTAL', number_format($order->total, 0, ',', '.'));

        foreach ($payments as $payment) {
            $lines[] = $this->twoCol(ucfirst($payment->method), number_format($payment->amount, 0, ',', '.'));
            if ($payment->method === 'cash' && $payment->cash_received) {
                $lines[] = $this->twoCol('Tunai', number_format($payment->cash_received, 0, ',', '.'));
                $lines[] = $this->twoCol('Kembali', number_format($payment->change_amount, 0, ',', '.'));
            }
        }

        $lines[] = str_repeat('-', $width);
        $lines[] = $this->center('Terima kasih atas kunjungan Anda', $width);

        if ($copy) {
            $lines[] = $this->center('*** SALINAN ***', $width);
        }

        $lines[] = str_repeat('=', $width);

        return $this->payload($lines);
    }

    public function test(): string
    {
        $width = $this->width();
        $lines = [
            str_repeat('=', $width),
            $this->center('TEST PRINT', $width),
            $this->center(strtoupper($this->clean($this->printer->name)), $width),
            $this->center(now()->format('d/m/Y H:i:s'), $width),
            $this->center('Printer siap digunakan', $width),
            str_repeat('=', $width),
        ];

        return $this->payload($lines);
    }

    private function payload(array $lines): string
    {
        $text = implode("\n", $lines)."\n\n\n\n";

        return base64_encode($text);
    }

    private function width(): int
    {
        return max(32, (int) ($this->printer->chars_per_line ?: 48));
    }

    private function center(string $text, int $width): string
    {
        return str_pad(substr($text, 0, $width), $width, ' ', STR_PAD_BOTH);
    }

    private function twoCol(string $left, string $right): string
    {
        $left = substr($left, 0, $this->width() - strlen($right) - 1);
        $spaces = max(1, $this->width() - strlen($left) - strlen($right));

        return $left.str_repeat(' ', $spaces).$right;
    }

    private function clean(?string $text): string
    {
        $text = preg_replace('/[^\x20-\x7E]/u', '', (string) $text) ?? '';

        return trim(substr($text, 0, 120));
    }
}
