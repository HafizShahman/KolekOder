<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Database\Seeder;

class CoffeeSeeder extends Seeder
{
    public function run(): void
    {
        $shop = Shop::first();

        if (! $shop) {
            $this->command->warn('No shop found. Skipping CoffeeSeeder. Create a shop first.');

            return;
        }

        $menuItems = [
            ['name' => 'Kopi O',          'price' => 2.00, 'category' => 'Kopi'],
            ['name' => 'Kopi C',          'price' => 2.50, 'category' => 'Kopi'],
            ['name' => 'Kopi Susu',       'price' => 3.00, 'category' => 'Kopi'],
            ['name' => 'Teh Tarik',       'price' => 2.50, 'category' => 'Teh'],
            ['name' => 'Teh O',           'price' => 2.00, 'category' => 'Teh'],
            ['name' => 'Milo Panas',      'price' => 3.00, 'category' => 'Milo'],
            ['name' => 'Kopi O Ais',      'price' => 3.00, 'category' => 'Kopi'],
            ['name' => 'Teh Tarik Ais',   'price' => 3.50, 'category' => 'Teh'],
            ['name' => 'Milo Ais',        'price' => 4.00, 'category' => 'Milo'],
            ['name' => 'Latte Ais',       'price' => 5.00, 'category' => 'Specialty'],
            ['name' => 'Americano Ais',   'price' => 4.50, 'category' => 'Specialty'],
            ['name' => 'Mocha Blended',   'price' => 7.00, 'category' => 'Specialty'],
            ['name' => 'Caramel Frappe',  'price' => 8.00, 'category' => 'Specialty'],
            ['name' => 'Matcha Latte',    'price' => 7.50, 'category' => 'Specialty'],
        ];

        $categories = [];
        foreach (['Kopi', 'Teh', 'Milo', 'Specialty'] as $order => $name) {
            $categories[$name] = Category::firstOrCreate(
                ['shop_id' => $shop->id, 'name' => $name],
                ['sort_order' => $order]
            )->id;
        }

        foreach ($menuItems as $index => $item) {
            Product::firstOrCreate(
                ['shop_id' => $shop->id, 'name' => $item['name']],
                [
                    'price' => $item['price'],
                    'is_available' => true,
                    'sort_order' => $index,
                    'category_id' => $categories[$item['category']],
                ]
            );
        }

        $this->command->info('CoffeeSeeder: '.count($menuItems).' products seeded for shop "'.$shop->shop_name.'".');
    }
}
