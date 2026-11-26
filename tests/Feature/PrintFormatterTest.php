<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\User;
use App\Services\PrintFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrintFormatterTest extends TestCase
{
    use RefreshDatabase;

    private Printer $cashier;

    private Printer $kitchen;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cashier = Printer::create(['name' => 'Kasir', 'station' => 'cashier', 'ip' => '10.0.0.1', 'chars_per_line' => 32]);
        $this->kitchen = Printer::create(['name' => 'Dapur', 'station' => 'kitchen', 'ip' => '10.0.0.2', 'chars_per_line' => 32]);

        $user = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        $this->order = Order::create([
            'order_no' => 'A-FMT-1', 'type' => 'dine-in', 'status' => 'paid',
            'subtotal' => 123456, 'total' => 123456,
            'cashier_id' => $user->id, 'shift_id' => \App\Models\Shift::create([
                'user_id' => $user->id, 'opening_cash' => 0, 'opened_at' => now(),
            ])->id,
            'idempotency_key' => 'fmt-1', 'opened_at' => now(), 'paid_at' => now(),
        ]);

        OrderItem::create([
            'order_id' => $this->order->id,
            'menu_item_id' => \App\Models\MenuItem::create([
                'category_id' => \App\Models\Category::create(['name' => 'Makanan'])->id,
                'name' => 'Ayam',
                'price' => 123456,
            ])->id,
            'name_snapshot' => 'Ayam Goreng Nara Spesial Sambal Matah Extra Pedas Dengan Nasi Tambah Dan Lalapan Lengkap',
            'unit_price' => 123456,
            'qty' => 1,
            'note' => 'tanpa pedas',
            'batch_no' => 1,
            'status' => 'active',
        ]);

        Payment::create([
            'order_id' => $this->order->id, 'method' => 'cash', 'amount' => 123456,
            'cash_received' => 150000, 'change_amount' => 26544,
            'received_by' => $user->id, 'paid_at' => now(),
        ]);
    }

    public function test_struk_membungkus_nama_panjang_tanpa_terpotong(): void
    {
        $raw = base64_decode(PrintFormatter::for($this->cashier)->receipt(
            $this->order->fresh(['items', 'payments', 'cashier']),
            $this->order->items,
            $this->order->payments,
        ));

        $this->assertStringContainsString('Lalapan Lengkap', $raw);
        $this->assertStringContainsString('Spesial Sambal', $raw);
        $this->assertStringContainsString('TOTAL', $raw);
        $this->assertStringContainsString('Tunai', $raw);
        $this->assertStringContainsString('Kembali', $raw);
        $this->assertStringContainsString('Kasir: Kasir', $raw);
    }

    public function test_tiket_dapur_tanpa_harga_dan_huruf_besar(): void
    {
        $raw = base64_decode(PrintFormatter::for($this->kitchen)->kitchen(
            $this->order->fresh(['items', 'cashier']),
            $this->order->items,
        ));

        $this->assertStringContainsString('DAPUR', $raw);
        $this->assertStringContainsString('AYAM GORENG NARA', $raw);
        $this->assertStringContainsString('>> TANPA PEDAS', $raw);
        $this->assertStringNotContainsString('123.456', $raw);
        $this->assertStringNotContainsString('Batch', $raw);
    }

    public function test_nama_panjang_dibungkus_ke_baris_berikutnya(): void
    {
        $raw = base64_decode(PrintFormatter::for($this->cashier)->receipt(
            $this->order->fresh(['items', 'payments', 'cashier']),
            $this->order->items,
            $this->order->payments,
        ));

        $lines = array_values(array_filter(
            preg_split('/\r\n|\r|\n/', $raw),
            fn ($line) => str_contains($line, 'Ayam') || str_contains($line, 'Spesial')
        ));

        $this->assertNotEmpty($lines);
        $this->assertStringContainsString('Ayam Goreng Nara', $lines[0]);
        $this->assertStringContainsString('Spesial', $lines[1] ?? '');
    }
}