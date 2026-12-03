<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase, CreateBaseData;

    public function test_show_requires_authentication(): void
    {
        $this->getJson('/api/perfil')->assertStatus(401);
    }

    public function test_show_returns_own_profile_without_password(): void
    {
        $headers = $this->loginAsUser();

        $this->getJson('/api/perfil', $headers)
            ->assertOk()
            ->assertJsonPath('data.user.email', 'test@geekzone.com')
            ->assertJsonMissingPath('data.user.password');
    }

    public function test_update_name_and_username(): void
    {
        $headers = $this->loginAsUser();

        $this->putJson('/api/perfil', ['name' => 'Nuevo Nombre', 'username' => 'nuevo_user'], $headers)
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Nuevo Nombre');

        $this->assertDatabaseHas('users', ['email' => 'test@geekzone.com', 'username' => 'nuevo_user']);
    }

    public function test_update_rejects_taken_email(): void
    {
        $this->createAdminUser();
        $headers = $this->loginAsUser();

        $this->putJson('/api/perfil', ['email' => 'admin-test@geekzone.com'], $headers)->assertStatus(422);
    }

    public function test_update_rejects_short_password(): void
    {
        $headers = $this->loginAsUser();

        $this->putJson('/api/perfil', ['password' => '1234567', 'password_confirmation' => '1234567'], $headers)
            ->assertStatus(422);
    }

    public function test_password_change_allows_new_login_only(): void
    {
        $headers = $this->loginAsUser();

        $this->putJson('/api/perfil', ['password' => 'nueva-clave-1', 'password_confirmation' => 'nueva-clave-1'], $headers)
            ->assertOk();

        $this->postJson('/api/login', ['email' => 'test@geekzone.com', 'password' => 'password123'])->assertStatus(401);
        $this->postJson('/api/login', ['email' => 'test@geekzone.com', 'password' => 'nueva-clave-1'])->assertOk();
    }

    public function test_update_cannot_escalate_role(): void
    {
        $headers = $this->loginAsUser();

        $this->putJson('/api/perfil', ['role' => 'admin'], $headers)->assertOk();

        $this->assertDatabaseHas('users', ['email' => 'test@geekzone.com', 'role' => 'user']);
    }
}
