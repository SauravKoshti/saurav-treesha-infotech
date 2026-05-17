<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            // Valid products
            ['name' => 'Pen',      'sku' => 'PEN-001', 'price' => 10.00, 'stock' => 50,  'category' => 'Stationery', 'status' => 'active'],
            ['name' => 'Pencil',   'sku' => 'PEN-002', 'price' => 5.00,  'stock' => 100, 'category' => 'Stationery', 'status' => 'active'],
            ['name' => 'Notebook', 'sku' => 'NB-001',  'price' => 45.00, 'stock' => 20,  'category' => 'Stationery', 'status' => 'active'],
            ['name' => 'Pen Refill',    'sku' => 'PEN-001', 'price' => 3.00, 'stock' => 200, 'category' => 'Stationery', 'status' => 'active'],
            ['name' => 'Pencil Eraser', 'sku' => 'PEN-002', 'price' => 2.00, 'stock' => 150, 'category' => 'Stationery', 'status' => 'active'],
        ];

        foreach ($products as $data) {
            Product::firstOrCreate(['sku' => $data['sku']], $data);
        }
    }
}
