<?php

namespace Tests\Unit;

use App\Domain\AI\Contracts\EmbeddingProvider;
use App\Domain\AI\VectorIndexService;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\TenantContextUnavailable;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class VectorIndexServiceTenantTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_forget_version_requires_tenant_context(): void
    {
        config(['legalcloud.vector.enabled' => true]);
        app(TenantContext::class)->clear();

        $this->expectException(TenantContextUnavailable::class);
        app(VectorIndexService::class)->forgetVersion('00000000-0000-0000-0000-000000000001');
    }

    public function test_forget_version_always_scopes_delete_by_organization_id(): void
    {
        config(['legalcloud.vector.enabled' => true, 'legalcloud.vector.connection' => 'vector']);
        app(TenantContext::class)->boot('org-tenant-a');

        $connection = Mockery::mock();
        $connection->shouldReceive('delete')
            ->once()
            ->withArgs(function (string $sql, array $bindings): bool {
                return str_contains($sql, 'organization_id')
                    && $bindings === ['version-1', 'org-tenant-a'];
            })
            ->andReturn(1);

        DB::shouldReceive('connection')->once()->with('vector')->andReturn($connection);

        app(VectorIndexService::class)->forgetVersion('version-1');
        $this->addToAssertionCount(1);
    }

    public function test_retain_version_deletes_other_versions_of_the_same_document_only(): void
    {
        config(['legalcloud.vector.enabled' => true, 'legalcloud.vector.connection' => 'vector']);
        app(TenantContext::class)->boot('org-tenant-a');

        $connection = Mockery::mock();
        $connection->shouldReceive('delete')
            ->once()
            ->withArgs(function (string $sql, array $bindings): bool {
                return str_contains($sql, 'organization_id = ?')
                    && str_contains($sql, 'document_id = ?')
                    && str_contains($sql, 'document_version_id <> ?')
                    && $bindings === ['org-tenant-a', 'document-1', 'version-2'];
            })
            ->andReturn(1);

        DB::shouldReceive('connection')->once()->with('vector')->andReturn($connection);

        app(VectorIndexService::class)->retainVersion('document-1', 'version-2');
        $this->addToAssertionCount(1);
    }

    public function test_search_rejects_organization_id_that_does_not_match_tenant_context(): void
    {
        config(['legalcloud.vector.enabled' => true]);
        app(TenantContext::class)->boot('org-tenant-a');

        $embeddings = Mockery::mock(EmbeddingProvider::class);
        $embeddings->shouldNotReceive('embed');
        $this->app->instance(EmbeddingProvider::class, $embeddings);

        $this->expectException(TenantContextUnavailable::class);
        app(VectorIndexService::class)->search('pregunta', 'org-tenant-b', [], 1, 10);
    }

    public function test_search_sql_bindings_include_tenant_organization_id_from_context(): void
    {
        config([
            'legalcloud.vector.enabled' => true,
            'legalcloud.vector.connection' => 'vector',
            'legalcloud.vector.dimensions' => 3,
        ]);
        app(TenantContext::class)->boot('org-tenant-a');

        $embeddings = Mockery::mock(EmbeddingProvider::class);
        $embeddings->shouldReceive('embed')->once()->andReturn([0.1, 0.2, 0.3]);
        $this->app->instance(EmbeddingProvider::class, $embeddings);

        $connection = Mockery::mock();
        $connection->shouldReceive('select')
            ->once()
            ->withArgs(function (string $sql, array $bindings): bool {
                return str_contains($sql, 'vectors.organization_id = ?')
                    && ($bindings[1] ?? null) === 'org-tenant-a';
            })
            ->andReturn([]);

        DB::shouldReceive('connection')->once()->with('vector')->andReturn($connection);

        $result = app(VectorIndexService::class)->search('consulta', 'org-tenant-a', [], 1, 10);
        $this->assertSame([], $result['data']);
        $this->assertSame(0, $result['meta']['total']);
    }
}
