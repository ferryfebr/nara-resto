<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RawbtBridgeTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;

    private Printer $cashier;

    private MenuItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cashier = Printer::create([
            'name' => 'Printer Kasir',
            'station' => 'cashier',
            'ip' => 'bt',
            'is_cashier_bluetooth' => true,
        ]);
        Printer::create(['name' => 'Printer Dapur', 'station' => 'kitchen', 'ip' => '192.168.1.11']);

        $category = Category::create(['name' => 'Makanan']);
        $this->item = MenuItem::create(['category_id' => $category->id, 'name' => 'Nasi Goreng', 'price' => 28000]);

        $this->kasir = User::create(['name' => 'Kasir A', 'username' => 'kasira', 'password' => 'password123', 'role' => 'kasir']);
        Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 100000, 'opened_at' => now()]);
    }

    public function test_simpan_dan_cetak_mengantre_struk_terbuka(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-bill-1',
            'type' => 'dine-in',
            'print_receipt' => true,
            'items' => [['menu_item_id' => $this->item->id, 'qty' => 1]],
        ])->assertOk()->assertJsonPath('status', 'open');

        $this->assertDatabaseHas('print_jobs', [
            'printer_id' => $this->cashier->id,
            'type' => 'receipt',
            'status' => 'pending',
        ]);
    }

    public function test_submit_ulang_tidak_menggandakan_job_struk_terbuka(): void
    {
        $payload = [
            'idempotency_key' => 'key-bill-2',
            'type' => 'takeaway',
            'print_receipt' => true,
            'items' => [['menu_item_id' => $this->item->id, 'qty' => 1]],
        ];

        $this->actingAs($this->kasir)->postJson('/pos/order', $payload)->assertOk();
        $this->actingAs($this->kasir)->postJson('/pos/order', $payload)->assertOk();

        $this->assertSame(1, PrintJob::where('type', 'receipt')->count());
    }

    public function test_pull_mengklaim_job_dan_ack_menandai_tercetak(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-pull-1',
            'type' => 'dine-in',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->item->id, 'qty' => 1]],
        ])->assertOk();

        $job = PrintJob::where('type', 'receipt')->firstOrFail();

        $response = $this->actingAs($this->kasir)
            ->getJson('/print/rawbt/pull')
            ->assertOk()
            ->assertJsonCount(1, 'jobs')
            ->assertJsonPath('jobs.0.uuid', $job->uuid);

        $this->assertStringStartsWith('intent:base64,', $response->json('jobs.0.rawbt_intent'));
        $this->assertSame('claimed', $job->fresh()->status);

        $this->actingAs($this->kasir)
            ->postJson("/print/rawbt/{$job->uuid}/ack", ['status' => 'printed'])
            ->assertOk();

        $this->assertSame('printed', $job->fresh()->status);
        $this->assertNotNull($job->fresh()->printed_at);
    }

    public function test_pull_kosong_untuk_printer_kasir_lan(): void
    {
        $this->cashier->update(['is_cashier_bluetooth' => false]);

        $this->actingAs($this->kasir)
            ->getJson('/print/rawbt/pull')
            ->assertOk()
            ->assertJsonCount(0, 'jobs');
    }
}
