<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminWebTest extends TestCase
{
    use RefreshDatabase, CreateBaseData;

    private function jwtFor(string $email, string $password): string
    {
        return $this->getTokenForUser($email, $password);
    }

    public function test_admin_pages_redirect_guests_to_login(): void
    {
        foreach (['/admin', '/admin/categorias', '/admin/productos'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_admin_pages_forbidden_for_normal_user(): void
    {
        $this->createNormalUser();
        $token = $this->jwtFor('test@geekzone.com', 'password123');

        $this->withUnencryptedCookie('jwt', $token)->get('/admin')->assertForbidden();
    }

    public function test_admin_pages_accessible_for_admin(): void
    {
        $this->createAdminUser();
        $token = $this->jwtFor('admin-test@geekzone.com', 'admin123');

        $this->withUnencryptedCookie('jwt', $token)->get('/admin/categorias')->assertOk();
    }

    public function test_login_sets_httponly_jwt_cookie(): void
    {
        $this->createAdminUser();

        $response = $this->postJson('/api/login', [
            'email' => 'admin-test@geekzone.com',
            'password' => 'admin123',
        ]);

        $response->assertOk()->assertCookie('jwt', null, false);
        $cookie = collect($response->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === 'jwt');
        $this->assertTrue($cookie->isHttpOnly());
    }

    public function test_normal_user_cannot_upload_images(): void
    {
        $headers = $this->loginAsUser();
        Storage::fake('public');

        $this->postJson('/api/imagenes', ['image' => UploadedFile::fake()->create('a.jpg', 10, 'image/jpeg')], $headers)
            ->assertForbidden();
    }

    public function test_svg_upload_rejected_for_admin(): void
    {
        $headers = $this->loginAsAdmin();
        Storage::fake('public');

        $svg = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        $this->postJson('/api/imagenes', ['image' => $svg], $headers)->assertStatus(422);
    }

    public function test_logout_invalidates_token(): void
    {
        $headers = $this->loginAsUser();

        $this->postJson('/api/logout', [], $headers)->assertOk();
        $this->getJson('/api/perfil', $headers)->assertStatus(401);
    }
}
