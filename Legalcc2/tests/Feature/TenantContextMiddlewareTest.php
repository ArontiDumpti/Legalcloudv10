<?php

namespace Tests\Feature;

use App\Domain\Identity\ApiTokenService;
use App\Domain\Tenancy\TenantContext;
use App\Http\Middleware\BindTenantContext;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class TenantContextMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_request_boots_tenant_from_user_organization_id(): void
    {
        [$organization, $user, $token] = $this->tenantUser('active');

        $seen = null;
        $middleware = app(BindTenantContext::class);
        $request = Request::create('/api/v1/dashboard', 'GET');
        $request->headers->set('Authorization', 'Bearer '.$token);
        $request->setUserResolver(fn () => $user);

        $response = $middleware->handle($request, function (Request $req) use (&$seen): Response {
            $seen = app(TenantContext::class)->organizationId();

            return response()->json([
                'tenant' => $req->attributes->get('tenant.organization_id'),
            ]);
        });

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($organization->id, $seen);
        $this->assertSame($organization->id, $request->attributes->get('tenant.organization_id'));

        $middleware->terminate($request, $response);
        $this->assertFalse(app(TenantContext::class)->check());
    }

    public function test_rejects_when_user_is_missing_fail_closed(): void
    {
        $middleware = app(BindTenantContext::class);
        $request = Request::create('/api/v1/dashboard', 'GET');
        $request->setUserResolver(fn () => null);

        $response = $middleware->handle($request, fn () => response('should-not-run'));

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('unauthenticated', $response->getData(true)['code'] ?? null);
        $this->assertFalse(app(TenantContext::class)->check());
    }

    public function test_rejects_when_organization_id_is_null(): void
    {
        $user = User::query()->create([
            'organization_id' => null,
            'name' => 'Sin org',
            'email' => 'sin-org-'.fake()->unique()->numerify('###').'@example.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'administrator',
            'status' => 'active',
        ]);
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];

        $this->api($token)->getJson('/api/v1/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'organization_unavailable');

        $this->assertFalse(app(TenantContext::class)->check());
    }

    public function test_rejects_when_organization_is_inactive(): void
    {
        [, , $token] = $this->tenantUser('suspended');

        $this->api($token)->getJson('/api/v1/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'organization_unavailable');

        $this->assertFalse(app(TenantContext::class)->check());
    }

    public function test_client_supplied_organization_header_cannot_switch_tenant(): void
    {
        [$orgA, $userA, $tokenA] = $this->tenantUser('active', 'Alpha');
        [$orgB] = $this->tenantUser('active', 'Beta');

        LegalCase::query()->create([
            'organization_id' => $orgA->id,
            'reference' => 'EXP-A-CTX',
            'title' => 'Expediente Alpha',
            'status' => 'open',
        ]);
        LegalCase::query()->create([
            'organization_id' => $orgB->id,
            'reference' => 'EXP-B-CTX',
            'title' => 'Expediente Beta confidencial',
            'status' => 'open',
        ]);

        $response = $this->api($tokenA)
            ->withHeaders([
                'X-Organization-Id' => $orgB->id,
                'X-Tenant-Id' => $orgB->id,
            ])
            ->getJson('/api/v1/expedientes')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $titles = collect($response->json('data'))->pluck('title')->all();

        $this->assertCount(1, $ids);
        $this->assertContains('Expediente Alpha', $titles);
        $this->assertNotContains('Expediente Beta confidencial', $titles);
        $this->assertSame($orgA->id, $userA->organization_id);
    }

    public function test_sequential_requests_from_different_tenants_do_not_leak_context(): void
    {
        [$orgA, , $tokenA] = $this->tenantUser('active', 'SeqA');
        [$orgB, , $tokenB] = $this->tenantUser('active', 'SeqB');

        LegalCase::query()->create([
            'organization_id' => $orgA->id,
            'reference' => 'EXP-SEQ-A',
            'title' => 'Solo A',
            'status' => 'open',
        ]);
        LegalCase::query()->create([
            'organization_id' => $orgB->id,
            'reference' => 'EXP-SEQ-B',
            'title' => 'Solo B',
            'status' => 'open',
        ]);

        $first = $this->api($tokenA)->getJson('/api/v1/expedientes')->assertOk();
        $this->assertSame(['Solo A'], collect($first->json('data'))->pluck('title')->all());
        $this->assertFalse(app(TenantContext::class)->check(), 'terminate() must clear after request A');

        // Recycle scoped binding as a persistent worker would between requests.
        app()->forgetScopedInstances();
        $this->assertFalse(app(TenantContext::class)->check());

        $second = $this->api($tokenB)->getJson('/api/v1/expedientes')->assertOk();
        $this->assertSame(['Solo B'], collect($second->json('data'))->pluck('title')->all());
        $this->assertFalse(app(TenantContext::class)->check(), 'terminate() must clear after request B');
    }

    public function test_concurrent_style_alternating_resolutions_keep_isolation(): void
    {
        [$orgA, $userA] = $this->tenantUser('active', 'ConcA');
        [$orgB, $userB] = $this->tenantUser('active', 'ConcB');

        $results = [];

        foreach ([$userA, $userB, $userA, $userB] as $index => $user) {
            app()->forgetScopedInstances();
            $middleware = app(BindTenantContext::class);
            $request = Request::create('/api/v1/dashboard', 'GET');
            $request->headers->set('X-Organization-Id', $index % 2 === 0 ? $orgB->id : $orgA->id);
            $request->setUserResolver(fn () => $user);

            $middleware->handle($request, function () use (&$results, $user): Response {
                $results[] = app(TenantContext::class)->organizationId();

                return response('ok');
            });
            $middleware->terminate($request, response('ok'));

            $this->assertFalse(app(TenantContext::class)->check());
        }

        $this->assertSame(
            [$orgA->id, $orgB->id, $orgA->id, $orgB->id],
            $results
        );
    }

    public function test_unauthenticated_api_request_never_boots_tenant(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
        $this->assertFalse(app(TenantContext::class)->check());
    }

    /**
     * @return array{0: Organization, 1: User, 2: string}
     */
    private function tenantUser(string $status, string $label = 'Tenant'): array
    {
        $organization = Organization::query()->create([
            'name' => 'Org '.$label,
            'slug' => 'org-'.strtolower($label).'-'.fake()->unique()->numerify('###'),
            'status' => $status,
        ]);
        $user = User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Admin '.$label,
            'email' => strtolower($label).'-'.fake()->unique()->numerify('###').'@example.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'administrator',
            'status' => 'active',
        ]);
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];

        return [$organization, $user, $token];
    }

    private function api(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
