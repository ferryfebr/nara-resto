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

        Printer::create(['name' => 'Printer Kasir', 'ip' => '192.168.1.10']);
        $foodPrinter = Printer::create(['name' => 'Dapur Makanan', 'ip' => '192.168.1.11']);
        $drinkPrinter = Printer::create(['name' => 'Bar Minuman', 'ip' => '192.168.1.12']);

        $foodCategory = Category::create(['name' => 'Makanan', 'printer_id' => $foodPrinter->id]);
        $drinkCategory = Category::create(['name' => 'Minuman', 'printer_id' => $drinkPrinter->id]);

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
        $this->assertDatabaseCount('print_jobs', 2);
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
}
