<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    // --- index ---

    public function test_index_returns_paginated_products(): void
    {
        Product::factory()->count(3)->create();

        $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/products')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_index_requires_authentication(): void
    {
        $this->getJson('/api/products')->assertUnauthorized();
    }

    // --- store ---

    public function test_store_creates_product(): void
    {
        $payload = [
            'name' => 'Pen',
            'sku' => 'PEN-001',
            'price' => 10.00,
            'stock' => 50,
            'category' => 'Stationery',
            'status' => 'active',
        ];

        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/products', $payload)
            ->assertCreated()
            ->assertJsonFragment(['sku' => 'PEN-001']);

        $this->assertDatabaseHas('products', ['sku' => 'PEN-001']);
    }

    public function test_store_rejects_duplicate_sku(): void
    {
        Product::factory()->create(['sku' => 'PEN-001']);

        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/products', [
                'name' => 'Another Pen',
                'sku' => 'PEN-001',
                'price' => 5.00,
                'stock' => 10,
                'status' => 'active',
            ])
            ->assertUnprocessable();
    }

    public function test_store_rejects_negative_price(): void
    {
        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/products', [
                'name' => 'Bad Product',
                'sku' => 'BAD-001',
                'price' => -1,
                'stock' => 10,
                'status' => 'active',
            ])
            ->assertUnprocessable();
    }

    // --- show ---

    public function test_show_returns_product(): void
    {
        $product = Product::factory()->create();

        $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/products/{$product->id}")
            ->assertOk()
            ->assertJsonFragment(['id' => $product->id]);
    }

    public function test_show_returns_404_for_missing_product(): void
    {
        $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/products/9999')
            ->assertNotFound();
    }

    // --- update ---

    public function test_update_modifies_product(): void
    {
        $product = Product::factory()->create(['price' => 10.00]);

        $this->actingAs($this->user, 'sanctum')
            ->patchJson("/api/products/{$product->id}", ['price' => 20.00])
            ->assertOk()
            ->assertJsonFragment(['price' => '20.00']);

        $this->assertDatabaseHas('products', ['id' => $product->id, 'price' => 20.00]);
    }

    public function test_update_rejects_duplicate_sku_from_another_product(): void
    {
        Product::factory()->create(['sku' => 'TAKEN-001']);
        $product = Product::factory()->create(['sku' => 'MINE-001']);

        $this->actingAs($this->user, 'sanctum')
            ->patchJson("/api/products/{$product->id}", ['sku' => 'TAKEN-001'])
            ->assertUnprocessable();
    }

    // --- destroy ---

    public function test_destroy_deletes_product(): void
    {
        $product = Product::factory()->create();

        $this->actingAs($this->user, 'sanctum')
            ->deleteJson("/api/products/{$product->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }
}
