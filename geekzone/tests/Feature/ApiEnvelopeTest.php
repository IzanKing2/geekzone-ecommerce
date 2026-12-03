<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Todas las respuestas de la API comparten el sobre {success, message, data, errors}. */
class ApiEnvelopeTest extends TestCase
{
    use RefreshDatabase, CreateBaseData;

    private const KEYS = ['success', 'message', 'data', 'errors'];

    public function test_unauthenticated_response_uses_envelope(): void
    {
        $this->getJson('/api/carrito')->assertStatus(401)->assertJsonStructure(self::KEYS)->assertJsonPath('success', false);
    }

    public function test_forbidden_response_uses_envelope(): void
    {
        $this->getJson('/api/admin/pedidos', $this->loginAsUser())
            ->assertStatus(403)->assertJsonStructure(self::KEYS)->assertJsonPath('success', false);
    }

    public function test_validation_error_uses_envelope(): void
    {
        $this->postJson('/api/favoritos', [], $this->loginAsUser())
            ->assertStatus(422)->assertJsonStructure(self::KEYS)->assertJsonStructure(['errors' => ['product_id']]);
    }

    public function test_login_and_logout_use_envelope(): void
    {
        $this->createNormalUser();

        $login = $this->postJson('/api/login', ['email' => 'test@geekzone.com', 'password' => 'password123'])
            ->assertOk()->assertJsonStructure(self::KEYS)->assertJsonPath('success', true);

        $this->postJson('/api/logout', [], ['Authorization' => 'Bearer ' . $login->json('data.token')])
            ->assertOk()->assertJsonStructure(self::KEYS);
    }
}
