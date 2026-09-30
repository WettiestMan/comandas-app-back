<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\RefreshSession;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class AuthMeTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_login_issues_a_session_refresh_cookie_without_remember_me(): void
    {
        User::factory()->create([
            'email' => 'session@example.com',
        ]);

        $response = $this->withHeader('Origin', 'http://localhost:5173')
            ->postJson('/api/auth/login', [
                'email' => 'session@example.com',
                'password' => 'password',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token']])
            ->assertCookie('refresh_token');

        $cookie = collect($response->headers->getCookies())
            ->first(fn (Cookie $cookie): bool => $cookie->getName() === 'refresh_token');

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame(0, $cookie->getExpiresTime());
        $this->assertDatabaseHas('refresh_sessions', [
            'remember' => false,
            'revoked_at' => null,
        ]);
    }

    public function test_remember_me_cookie_rotates_refresh_token_and_extends_idle_expiry(): void
    {
        User::factory()->create([
            'email' => 'remember@example.com',
        ]);

        $login = $this->withHeader('Origin', 'http://localhost:5173')
            ->postJson('/api/auth/login', [
                'email' => 'remember@example.com',
                'password' => 'password',
                'remember' => true,
            ])
            ->assertOk();
        $oldCookie = collect($login->headers->getCookies())
            ->first(fn (Cookie $cookie): bool => $cookie->getName() === 'refresh_token');
        $this->assertNotNull($oldCookie);
        $this->assertGreaterThan(now()->getTimestamp(), $oldCookie->getExpiresTime());

        $session = RefreshSession::query()->firstOrFail();
        $oldTokenSecret = substr((string) $oldCookie->getValue(), 37);
        $this->assertSame(hash('sha256', $oldTokenSecret), $session->token_hash);

        $this->travel(1)->minutes();

        $refresh = $this->withCredentials()->withHeader('Origin', 'http://localhost:5173')
            ->withUnencryptedCookie('refresh_token', (string) $oldCookie->getValue())
            ->postJson('/api/auth/refresh');
        $refresh->assertOk()
            ->assertJsonStructure(['data' => ['token']])
            ->assertJsonMissingPath('data.refresh_token');
        $newCookie = collect($refresh->headers->getCookies())
            ->first(fn (Cookie $cookie): bool => $cookie->getName() === 'refresh_token');

        $this->assertNotNull($newCookie);
        $this->assertNotSame($oldCookie->getValue(), $newCookie->getValue());
        $newTokenSecret = substr((string) $newCookie->getValue(), 37);
        $this->assertSame(hash('sha256', $newTokenSecret), $session->fresh()->token_hash);
        $this->assertGreaterThan($oldCookie->getExpiresTime(), $newCookie->getExpiresTime());
    }

    public function test_replaying_a_rotated_refresh_token_revokes_the_session(): void
    {
        User::factory()->create(['email' => 'replay@example.com']);

        $login = $this->withHeader('Origin', 'http://localhost:5173')
            ->postJson('/api/auth/login', [
                'email' => 'replay@example.com',
                'password' => 'password',
                'remember' => true,
            ])
            ->assertOk();
        $cookie = collect($login->headers->getCookies())
            ->first(fn (Cookie $cookie): bool => $cookie->getName() === 'refresh_token');
        $this->assertNotNull($cookie);

        $this->withCredentials()->withHeader('Origin', 'http://localhost:5173')
            ->withUnencryptedCookie('refresh_token', (string) $cookie->getValue())
            ->postJson('/api/auth/refresh')
            ->assertOk();

        $this->withCredentials()->withHeader('Origin', 'http://localhost:5173')
            ->withUnencryptedCookie('refresh_token', (string) $cookie->getValue())
            ->postJson('/api/auth/refresh')
            ->assertUnauthorized();

        $this->assertNotNull(RefreshSession::query()->firstOrFail()->revoked_at);
    }

    public function test_refresh_rejects_sessions_with_an_outdated_token_version(): void
    {
        $user = User::factory()->create(['email' => 'version@example.com']);

        $login = $this->withHeader('Origin', 'http://localhost:5173')
            ->postJson('/api/auth/login', [
                'email' => 'version@example.com',
                'password' => 'password',
            ])
            ->assertOk();
        $cookie = collect($login->headers->getCookies())
            ->first(fn (Cookie $cookie): bool => $cookie->getName() === 'refresh_token');
        $this->assertNotNull($cookie);

        $user->increment('token_version');

        $this->withCredentials()->withHeader('Origin', 'http://localhost:5173')
            ->withUnencryptedCookie('refresh_token', (string) $cookie->getValue())
            ->postJson('/api/auth/refresh')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Token inválido');
    }

    public function test_refresh_rejects_untrusted_origins_without_rotating_the_cookie(): void
    {
        User::factory()->create(['email' => 'origin@example.com']);

        $login = $this->withHeader('Origin', 'http://localhost:5173')
            ->postJson('/api/auth/login', [
                'email' => 'origin@example.com',
                'password' => 'password',
            ])
            ->assertOk();
        $cookie = collect($login->headers->getCookies())
            ->first(fn (Cookie $cookie): bool => $cookie->getName() === 'refresh_token');
        $this->assertNotNull($cookie);
        $session = RefreshSession::query()->firstOrFail();
        $originalHash = $session->token_hash;

        $this->withCredentials()->withHeader('Origin', 'https://attacker.example')
            ->withUnencryptedCookie('refresh_token', (string) $cookie->getValue())
            ->postJson('/api/auth/refresh')
            ->assertForbidden();

        $this->assertSame($originalHash, $session->fresh()->token_hash);
        $this->assertNull($session->fresh()->revoked_at);
    }

    public function test_logout_revokes_the_refresh_session_and_expires_its_cookie(): void
    {
        User::factory()->create(['email' => 'logout@example.com']);

        $login = $this->withHeader('Origin', 'http://localhost:5173')
            ->postJson('/api/auth/login', [
                'email' => 'logout@example.com',
                'password' => 'password',
            ])
            ->assertOk();
        $cookie = collect($login->headers->getCookies())
            ->first(fn (Cookie $cookie): bool => $cookie->getName() === 'refresh_token');
        $this->assertNotNull($cookie);
        $session = RefreshSession::query()->firstOrFail();

        $this->withCredentials()->withToken($login->json('data.token'))
            ->withUnencryptedCookie('refresh_token', (string) $cookie->getValue())
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertCookieExpired('refresh_token');

        $this->assertNotNull($session->fresh()->revoked_at);
    }

    public function test_me_returns_the_authenticated_session_without_a_token(): void
    {
        $user = User::factory()->create([
            'name' => 'Almacenero Pedro',
            'email' => 'almacen@restaurante.com',
        ]);

        $permission = Permission::query()->create([
            'name' => 'Ver Inventario',
            'slug' => 'inventario.ver',
            'group' => 'Inventario',
        ]);

        $role = Role::query()->create([
            'name' => 'Almacén',
            'slug' => 'almacen',
            'description' => 'Gestión de stock',
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $token = $this->withHeader('Origin', 'http://localhost:5173')->postJson('/api/auth/login', [
            'email' => 'almacen@restaurante.com',
            'password' => 'password',
        ])->assertOk()
            ->json('data.token');

        $this->assertIsString($token);
        $this->assertGreaterThan(20, strlen($token));

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'OK')
            ->assertJsonMissingPath('data.token')
            ->assertJsonMissingPath('data.token_type')
            ->assertJsonMissingPath('data.expires_in')
            ->assertJsonPath('data.user.email', 'almacen@restaurante.com')
            ->assertJsonPath('data.roles.0.code', 'ALMACEN')
            ->assertJsonPath('data.permissions.0', 'inventario.ver')
            ->assertJsonPath('data.default_route', '/inventory');
    }
}
