<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Printer;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    private User $kasirLain;

    private MenuItem $food;

    private MenuItem $drink;

    protected function setUp(): void
    {
        parent::setUp();

        Printer::create(['name' => 'Printer Kasir', 'station' => 'cashier', 'ip' => '192.168.1.10', 'paper_width_mm' => 58]);
        Printer::create(['name' => 'Printer Dapur', 'station' => 'kitchen', 'ip' => '192.168.1.11', 'paper_width_mm' => 80]);

        $foodCategory = Category::create(['name' => 'Makanan']);
        $drinkCategory = Category::create(['name' => 'Minuman']);

        $this->food = MenuItem::create(['category_id' => $foodCategory->id, 'name' => 'Nasi Goreng', 'price' => 28000]);
        $this->drink = MenuItem::create(['category_id' => $drinkCategory->id, 'name' => 'Es Teh', 'price' => 8000]);

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir A', 'username' => 'kasira', 'password' => 'password123', 'role' => 'kasir']);
        $this->kasirLain = User::create(['name' => 'Kasir B', 'username' => 'kasirb', 'password' => 'password123', 'role' => 'kasir']);

        foreach ([$this->owner, $this->kasir, $this->kasirLain] as $user) {
            Shift::create(['user_id' => $user->id, 'opening_cash' => 100000, 'opened_at' => now()]);
        }
    }

    public function test_total_dihitung_di_server_dan_submit_idempoten(): void
    {
        $payload = [
            'idempotency_key' => 'key-test-1',
            'type' => 'dine-in',
            'table_label' => '12',
            'items' => [
                ['menu_item_id' => $this->food->id, 'qty' => 2, 'price' => 1],
                ['menu_item_id' => $this->drink->id, 'qty' => 1, 'price' => 1],
            ],
        ];

        $first = $this->actingAs($this->kasir)->postJson('/pos/order', $payload)->assertOk();
        $first->assertJsonPath('total', 64000);
        $first->assertJsonPath('status', 'open');

        $orderNo = $first->json('order_no');

        $second = $this->actingAs($this->kasir)->postJson('/pos/order', $payload)->assertOk();
        $second->assertJsonPath('order_no', $orderNo);

        $this->assertSame(1, Order::count());
        $this->assertDatabaseCount('order_items', 2);
        $this->assertDatabaseCount('print_jobs', 1);
        $this->assertDatabaseHas('print_jobs', ['type' => 'kitchen']);
    }

    public function test_bayar_tunai_menghitung_kembalian_dan_membuat_struk(): void
    {
        $response = $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-test-2',
            'type' => 'takeaway',
            'queue_no' => '7',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 100000,
            'items' => [
                ['menu_item_id' => $this->food->id, 'qty' => 2],
                ['menu_item_id' => $this->drink->id, 'qty' => 1],
            ],
        ])->assertOk();

        $response->assertJsonPath('status', 'paid');
        $response->assertJsonPath('change', 36000);

        $this->assertDatabaseHas('orders', ['status' => 'paid', 'total' => 64000]);
        $this->assertDatabaseHas('payments', ['method' => 'cash', 'amount' => 64000, 'change_amount' => 36000]);
        $this->assertDatabaseHas('print_jobs', ['type' => 'receipt']);
    }

    public function test_kasir_tidak_bisa_membuka_dashboard_atau_order_kasir_lain(): void
    {
        $this->actingAs($this->kasir)->get('/dashboard')->assertForbidden();

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-test-3',
            'type' => 'dine-in',
            'table_label' => '3',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $orderId = Order::first()->id;

        $this->actingAs($this->kasirLain)
            ->post("/orders/{$orderId}/pay", ['method' => 'cash', 'cash_received' => 100000])
            ->assertForbidden();
    }

    public function test_order_ditolak_tanpa_shift_aktif(): void
    {
        $tanpaShift = User::create(['name' => 'Kasir C', 'username' => 'kasirc', 'password' => 'password123', 'role' => 'kasir']);

        $this->actingAs($tanpaShift)->postJson('/pos/order', [
            'idempotency_key' => 'key-test-4',
            'type' => 'dine-in',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertStatus(422);
    }

    public function test_cetak_ulang_struk_transaksi_lunas_membuat_salinan(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-reprint',
            'type' => 'takeaway',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $order = Order::first();
        $before = $order->printJobs()->where('type', 'receipt')->count();

        $this->actingAs($this->kasir)
            ->post("/orders/{$order->id}/reprint")
            ->assertRedirect();

        $this->assertSame($before + 1, $order->printJobs()->where('type', 'receipt')->count());
        $this->assertDatabaseHas('print_jobs', ['type' => 'receipt', 'is_reprint' => true, 'status' => 'pending']);
    }

    public function test_printbridge_mengirim_struk_kasir_dan_tiket_dapur(): void
    {
        config([
            'printing.bridge.enabled' => true,
            'printing.bridge.url' => 'http://127.0.0.1:40213',
            'printing.bridge.cashier_printer' => 'Kasir',
            'printing.bridge.kitchen_printer' => 'Dapur',
            'printing.bridge.raw_content_type' => 'application/octet-stream',
            'printing.bridge.route' => 'format',
            'printing.bridge.transport' => 'intent',
            'printing.bridge.cashier_package' => 'ru.a402d.rawbtprinter',
            'printing.bridge.kitchen_package' => 'hr.exebot.printbridge',
        ]);

        $response = $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-printbridge',
            'type' => 'takeaway',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $response->assertJsonPath('printbridge.url', 'http://127.0.0.1:40213');
        $response->assertJsonPath('printbridge.route', 'format');
        $response->assertJsonPath('printbridge.transport', 'intent');
        $response->assertJsonPath('printbridge.content_type', 'application/octet-stream');
        $response->assertJsonCount(2, 'printbridge.jobs');
        $response->assertJsonFragment(['station' => 'cashier', 'printer' => 'Kasir', 'format' => '58']);
        $response->assertJsonFragment(['station' => 'kitchen', 'printer' => 'Dapur', 'format' => '80']);

        foreach ($response->json('printbridge.jobs') as $job) {
            $this->assertNotEmpty($job['payload']);
            $this->assertNotEmpty($job['uuid']);
        }
    }

    public function test_nama_pelanggan_tersimpan_pada_order(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-customer',
            'type' => 'takeaway',
            'queue_no' => '7',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $this->assertDatabaseHas('orders', ['customer_name' => 'Budi', 'queue_no' => '7']);
    }

    public function test_cetak_ulang_ditolak_untuk_order_batal(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-reprint-void',
            'type' => 'dine-in',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $order = Order::first();
        $order->update(['status' => 'void']);

        $this->actingAs($this->kasir)
            ->post("/orders/{$order->id}/reprint")
            ->assertSessionHasErrors('print');
    }
}
