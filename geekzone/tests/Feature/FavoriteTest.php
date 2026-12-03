<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FavoriteTest extends TestCase
{
    use RefreshDatabase, CreateBaseData;

    private function product(): int
    {
        [$cat] = $this->createCategoriesForTest();
        return $this->createProductsForTest($cat->id)[0]->id;
    }

    public function test_list_requires_authentication(): void
    {
        $this->getJson('/api/favoritos')->assertStatus(401);
    }

    public function test_add_and_list_favorite(): void
    {
        $headers = $this->loginAsUser();
        $productId = $this->product();

        $this->postJson('/api/favoritos', ['product_id' => $productId], $headers)
            ->assertStatus(201)
            ->assertJsonPath('data.favorite.product_id', $productId);

        $this->getJson('/api/favoritos', $headers)
            ->assertOk()
            ->assertJsonPath('data.count', 1);

        $this->assertDatabaseHas('favorites', ['product_id' => $productId]);
    }

    public function test_adding_duplicate_returns_conflict(): void
    {
        $headers = $this->loginAsUser();
        $productId = $this->product();

        $this->postJson('/api/favoritos', ['product_id' => $productId], $headers)->assertStatus(201);
        $this->postJson('/api/favoritos', ['product_id' => $productId], $headers)->assertStatus(409);
    }

    public function test_add_nonexistent_product_fails_validation(): void
    {
        $headers = $this->loginAsUser();

        $this->postJson('/api/favoritos', ['product_id' => 9999], $headers)->assertStatus(422);
    }

    public function test_remove_favorite(): void
    {
        $headers = $this->loginAsUser();
        $productId = $this->product();
        $this->postJson('/api/favoritos', ['product_id' => $productId], $headers);

        $this->deleteJson("/api/favoritos/{$productId}", [], $headers)->assertOk();
        $this->assertDatabaseMissing('favorites', ['product_id' => $productId]);
    }

    public function test_remove_missing_favorite_returns_404(): void
    {
        $headers = $this->loginAsUser();

        $this->deleteJson('/api/favoritos/12345', [], $headers)->assertStatus(404);
    }

    public function test_favorites_are_private_per_user(): void
    {
        $userHeaders = $this->loginAsUser();
        $productId = $this->product();
        $this->postJson('/api/favoritos', ['product_id' => $productId], $userHeaders);

        $adminHeaders = $this->loginAsAdmin();

        $this->getJson('/api/favoritos', $adminHeaders)->assertOk()->assertJsonPath('data.count', 0);
        $this->deleteJson("/api/favoritos/{$productId}", [], $adminHeaders)->assertStatus(404);
    }
}
