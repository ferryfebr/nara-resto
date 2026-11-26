<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\DailySummary;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorageExportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);
    }

    public function test_owner_menjalankan_autoclean(): void
    {
        ActivityLog::create(['action' => 'login', 'description' => 'a']);
        ActivityLog::create(['action' => 'logout', 'description' => 'b']);

        $shift = Shift::create([
            'user_id' => $this->kasir->id,
            'opening_cash' => 0,
            'opened_at' => now()->subDay(),
            'closed_at' => now()->subDay()->addHours(8),
        ]);

        $order = Order::create([
            'order_no' => 'A-PURGE-1', 'type' => 'dine-in', 'status' => 'paid',
            'subtotal' => 30000, 'total' => 30000,
            'cashier_id' => $this->kasir->id, 'shift_id' => $shift->id,
            'idempotency_key' => 'purge-1', 'opened_at' => now()->subDay(), 'paid_at' => now()->subDay(),
        ]);
        Payment::create([
            'order_id' => $order->id, 'method' => 'cash', 'amount' => 30000,
            'received_by' => $this->kasir->id, 'paid_at' => now()->subDay(),
        ]);

        $this->actingAs($this->owner)->post(route('storage.run'))->assertRedirect();

        $this->assertSame(0, ActivityLog::count());
        $this->assertSame(0, Order::whereIn('status', ['paid', 'void'])->count());
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, Shift::whereNotNull('closed_at')->count());

        $summary = DailySummary::where('date', now()->subDay()->toDateString())->first();
        $this->assertNotNull($summary);
        $this->assertSame(30000, $summary->revenue);
        $this->assertTrue($summary->sealed);
    }

    public function test_semua_export_csv_owner(): void
    {
        foreach (['storage.export.activity', 'storage.export.orders', 'storage.export.summaries', 'storage.export.shifts'] as $route) {
            $response = $this->actingAs($this->owner)->get(route($route));

            $response->assertOk();
            $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
        }
    }

    public function test_kasir_tidak_bisa_akses_storage(): void
    {
        $this->actingAs($this->kasir)->get(route('storage.index'))->assertForbidden();
    }

    public function test_next_number_order(): void
    {
        $response = $this->actingAs($this->kasir)->get(route('pos.next-number'));

        $response->assertOk();
        $this->assertStringStartsWith('A-', $response->json('order_no'));
    }
}