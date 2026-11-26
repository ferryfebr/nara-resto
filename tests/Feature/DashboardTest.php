<?php

namespace Tests\Feature;

use App\Models\DailySummary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        DailySummary::create([
            'date' => now()->subDays(1)->toDateString(),
            'revenue' => 125000,
            'orders_count' => 4,
            'items_sold' => 6,
            'void_count' => 0,
            'category_data' => [
                ['id' => 1, 'name' => 'Makanan', 'qty' => 5, 'revenue' => 100000],
                ['id' => 2, 'name' => 'Snack', 'qty' => 1, 'revenue' => 25000],
            ],
            'sealed' => true,
        ]);
    }

    public function test_owner_melihat_dashboard_all_time(): void
    {
        $this->actingAs($this->owner)
            ->get(route('dashboard', ['range' => 'all']))
            ->assertOk()
            ->assertSee('125.000')
            ->assertSee('Makanan')
            ->assertSee('Snack');
    }

    public function test_filter_harian_dan_bulanan_tidak_error(): void
    {
        foreach (['today', '7d', '1m', 'all'] as $range) {
            $this->actingAs($this->owner)
                ->get(route('dashboard', ['range' => $range]))
                ->assertOk();
        }
    }

    public function test_custom_range_terbalik_dinormalkan(): void
    {
        $this->actingAs($this->owner)
            ->get(route('dashboard', [
                'from' => now()->toDateString(),
                'to' => now()->subDays(5)->toDateString(),
            ]))
            ->assertOk();
    }

    public function test_kasir_tidak_bisa_akses_dashboard(): void
    {
        $this->actingAs($this->kasir)->get(route('dashboard'))->assertForbidden();
    }
}