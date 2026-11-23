<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CashierCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'username' => 'owner',
            'password' => 'password123',
            'role' => 'owner',
        ]);
    }

    public function test_owner_bisa_membuat_akun_kasir(): void
    {
        $this->withoutExceptionHandling();
        $this->actingAs($this->owner)
            ->post(route('cashiers.store'), [
                'name' => 'Kasir Baru',
                'username' => 'kasirbaru',
                'password' => 'rahasia123',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $cashier = User::where('username', 'kasirbaru')->first();

        $this->assertNotNull($cashier);
        $this->assertSame('kasir', $cashier->role);
        $this->assertTrue($cashier->is_active);
        $this->assertTrue(Hash::check('rahasia123', $cashier->password));
    }

    public function test_edit_tanpa_password_tidak_mengubah_password(): void
    {
        $cashier = User::create([
            'name' => 'Kasir Lama',
            'username' => 'kasirlama',
            'password' => 'rahasia123',
            'role' => 'kasir',
        ]);

        $this->actingAs($this->owner)
            ->put(route('cashiers.update', $cashier), [
                'name' => 'Kasir Baru',
                'username' => 'kasirlama',
                'password' => '',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $cashier->refresh();

        $this->assertSame('Kasir Baru', $cashier->name);
        $this->assertTrue(Hash::check('rahasia123', $cashier->password));
    }

    public function test_toggle_dan_hapus_akun_kasir(): void
    {
        $cashier = User::create([
            'name' => 'Kasir',
            'username' => 'kasirx',
            'password' => 'rahasia123',
            'role' => 'kasir',
        ]);

        $this->actingAs($this->owner)->post(route('cashiers.toggle', $cashier))->assertRedirect();
        $this->assertFalse($cashier->fresh()->is_active);

        $this->actingAs($this->owner)->delete(route('cashiers.destroy', $cashier))->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $cashier->id]);
    }

    public function test_kasir_tidak_bisa_akses_halaman_akun_kasir(): void
    {
        $cashier = User::create([
            'name' => 'Kasir',
            'username' => 'kasirz',
            'password' => 'rahasia123',
            'role' => 'kasir',
        ]);

        $this->actingAs($cashier)->get(route('cashiers.index'))->assertForbidden();
    }
}
