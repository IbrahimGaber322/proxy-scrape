<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $sampleProducts = [
            [
                'title' => 'Apple iPhone 15 Pro Max',
                'price' => 1199.99,
                'image_url' => 'https://images.unsplash.com/photo-1592750475338-74b7b21085ab?w=400',
            ],
            [
                'title' => 'Samsung Galaxy S24 Ultra',
                'price' => 1099.99,
                'image_url' => 'https://images.unsplash.com/photo-1610945265064-0e34e5519bbf?w=400',
            ],
            [
                'title' => 'MacBook Pro 16-inch M3',
                'price' => 2499.99,
                'image_url' => 'https://images.unsplash.com/photo-1541807084-5c52b6b3adef?w=400',
            ],
            [
                'title' => 'Sony WH-1000XM5 Headphones',
                'price' => 399.99,
                'image_url' => 'https://images.unsplash.com/photo-1545127398-14699f92334b?w=400',
            ],
            [
                'title' => 'iPad Pro 12.9-inch',
                'price' => 1099.99,
                'image_url' => 'https://images.unsplash.com/photo-1544244015-0df4b3ffc6b0?w=400',
            ],
            [
                'title' => 'Dell XPS 13 Laptop',
                'price' => 899.99,
                'image_url' => 'https://images.unsplash.com/photo-1588872657578-7efd1f1555ed?w=400',
            ]
        ];

        foreach ($sampleProducts as $productData) {
            Product::create($productData);
        }
    }
}
