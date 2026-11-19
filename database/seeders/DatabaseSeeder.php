<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Printer;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('username', 'owner')->exists()) {
            return;
        }

        User::create([
            'name' => 'Owner Nara',
            'username' => 'owner',
            'email' => 'owner@nara.test',
            'password' => 'owner123',
            'role' => 'owner',
            'is_active' => true,
        ]);

        User::create([
            'name' => 'Sinta',
            'username' => 'sinta',
            'email' => 'sinta@nara.test',
            'password' => 'kasir123',
            'role' => 'kasir',
            'is_active' => true,
        ]);

        User::create([
            'name' => 'Budi',
            'username' => 'budi',
            'email' => 'budi@nara.test',
            'password' => 'kasir123',
            'role' => 'kasir',
            'is_active' => true,
        ]);

        $printers = [
            'kasir' => Printer::create(['name' => 'Printer Kasir', 'location' => 'Meja kasir', 'ip' => '192.168.1.10', 'is_backup' => false]),
            'makanan' => Printer::create(['name' => 'Dapur Makanan', 'location' => 'Dapur', 'ip' => '192.168.1.11', 'is_backup' => false]),
            'minuman' => Printer::create(['name' => 'Bar Minuman', 'location' => 'Bar', 'ip' => '192.168.1.12', 'is_backup' => false]),
            'dessert' => Printer::create(['name' => 'Dessert', 'location' => 'Dapur', 'ip' => '192.168.1.13', 'is_backup' => false]),
            'cadangan' => Printer::create(['name' => 'Printer Cadangan', 'location' => 'Meja kasir', 'ip' => '192.168.1.20', 'is_backup' => true]),
        ];

        Setting::put('outlet_name', 'NARA RESTO');
        Setting::put('outlet_address', 'Jl. Melati No. 12, Makassar');
        Setting::put('receipt_footer', 'Terima kasih atas kunjungan Anda');
        Setting::put('backup_printer_id', (string) $printers['cadangan']->id);

        $categories = [
            'makanan' => Category::create(['name' => 'Makanan', 'printer_id' => $printers['makanan']->id, 'sort_order' => 1]),
            'minuman' => Category::create(['name' => 'Minuman', 'printer_id' => $printers['minuman']->id, 'sort_order' => 2]),
            'dessert' => Category::create(['name' => 'Dessert', 'printer_id' => $printers['dessert']->id, 'sort_order' => 3]),
        ];

        $menu = [
            ['category' => 'makanan', 'name' => 'Nasi Goreng Spesial', 'price' => 28000, 'variants' => [['Reguler', 28000], ['Jumbo', 35000]]],
            ['category' => 'makanan', 'name' => 'Ayam Bakar Madu', 'price' => 35000],
            ['category' => 'makanan', 'name' => 'Mie Goreng Jawa', 'price' => 26000],
            ['category' => 'makanan', 'name' => 'Soto Betawi', 'price' => 32000],
            ['category' => 'makanan', 'name' => 'Rendang Sapi', 'price' => 42000],
            ['category' => 'minuman', 'name' => 'Es Teh Manis', 'price' => 8000],
            ['category' => 'minuman', 'name' => 'Es Jeruk', 'price' => 10000],
            ['category' => 'minuman', 'name' => 'Kopi Susu', 'price' => 18000, 'variants' => [['Panas', 18000], ['Dingin', 20000]]],
            ['category' => 'minuman', 'name' => 'Air Mineral', 'price' => 5000],
            ['category' => 'minuman', 'name' => 'Lemon Tea', 'price' => 15000],
            ['category' => 'dessert', 'name' => 'Pisang Goreng Keju', 'price' => 18000],
            ['category' => 'dessert', 'name' => 'Es Krim Vanila', 'price' => 15000],
        ];

        foreach ($menu as $row) {
            $item = MenuItem::create([
                'category_id' => $categories[$row['category']]->id,
                'name' => $row['name'],
                'price' => $row['price'],
                'is_available' => true,
            ]);

            foreach ($row['variants'] ?? [] as [$name, $price]) {
                MenuItemVariant::create([
                    'menu_item_id' => $item->id,
                    'name' => $name,
                    'price' => $price,
                    'is_available' => true,
                ]);
            }
        }
    }
}
