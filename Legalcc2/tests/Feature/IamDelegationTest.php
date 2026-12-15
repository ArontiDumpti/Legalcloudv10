<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IamDelegationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_is_created_in_iam_and_projected_as_free(): void
    {
        config(['iam.url' => 'http://iam.test']);
        $organizationId = '11111111-1111-4111-8111-111111111111';
        $userId = '22222222-2222-4222-8222-222222222222';

        Http::fake([
            'http://iam.test/v1/auth/registrar' => Http::response([
                'user' => [
                    'id' => $userId,
                    'name' => 'Ana Admin',
                    'email' => 'ana@bufete.test',
                    'role' => 'administrator',
                    'status' => 'active',
                    'organizationId' => $organizationId,
                ],
                'organization' => [
                    'id' => $organizationId,
                    'name' => 'Bufete Norte',
                    'slug' => 'bufete-norte',
                    'plan' => 'free',
                    'status' => 'active',
                    'icon' => 'building',
                ],
                'permissions' => ['users.manage', 'cases.read'],
                'home' => '/dashboard',
            ], 201),
        ]);

        $response = $this->postJson('/api/v1/auth/registrar', [
            'organization' => 'Bufete Norte',
            'name' => 'Ana Admin',
            'email' => 'ana@bufete.test',
            'password' => 'clave-de-prueba-12',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.id', $userId);
        $response->assertJsonPath('data.plan', 'free');
        $this->assertSame('free', Organization::query()->find($organizationId)?->plan);
        $this->assertNotNull(User::queryWithoutTenant()->where('public_id', $userId)->first());

        Http::assertSent(function ($request): bool {
            return $request->url() === 'http://iam.test/v1/auth/registrar'
                && ! array_key_exists('plan', $request->data());
        });
    }

    public function test_login_returns_the_iam_token(): void
    {
        config(['iam.url' => 'http://iam.test']);
        $organizationId = '33333333-3333-4333-8333-333333333333';
        $userId = '44444444-4444-4444-8444-444444444444';

        Http::fake([
            'http://iam.test/v1/auth/iniciar-sesion' => Http::response([
                'accessToken' => str_repeat('ab', 32),
                'tokenType' => 'Bearer',
                'expiresAt' => '2026-12-31T00:00:00Z',
                'home' => '/dashboard',
                'user' => [
                    'id' => $userId,
                    'name' => 'Ana Admin',
                    'email' => 'ana@bufete.test',
                    'role' => 'administrator',
                    'status' => 'active',
                    'organizationId' => $organizationId,
                ],
                'organization' => [
                    'id' => $organizationId,
                    'name' => 'Bufete Norte',
                    'slug' => 'bufete-norte',
                    'plan' => 'free',
                    'status' => 'active',
                    'icon' => 'building',
                ],
                'permissions' => ['cases.read'],
            ]),
        ]);

        $response = $this->postJson('/api/v1/auth/iniciar-sesion', [
            'email' => 'ana@bufete.test',
            'password' => 'clave-de-prueba-12',
        ]);

        $response->assertOk();
        $response->assertJsonPath('accessToken', str_repeat('ab', 32));
        $response->assertJsonPath('organization.plan', 'free');
    }
}
