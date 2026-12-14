<?php

namespace Tests\Feature;

use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\TenantContextUnavailable;
use App\Models\Category;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Paso 4/8: Global Scope BelongsToOrganization vía TenantContext.
 */
class TenantGlobalScopeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private LegalCase $caseA;

    private LegalCase $caseB;

    private Document $docA;

    private Document $docB;

    private Category $categoryA;

    private Category $categoryB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        app(TenantContext::class)->clear();
    }

    public function test_without_tenant_context_queries_return_no_rows_fail_closed(): void
    {
        $this->assertFalse(app(TenantContext::class)->check());

        $this->assertSame(0, LegalCase::query()->count());
        $this->assertSame(0, Document::query()->count());
        $this->assertSame(0, Category::query()->count());
        $this->assertNull(LegalCase::query()->find($this->caseB->id));
        $this->assertNull(Document::query()->find($this->docB->id));

        // Cross-tenant inventory still possible only via explicit bypass.
        $this->assertSame(2, LegalCase::queryWithoutTenant()->count());
        $this->assertSame(2, Document::queryWithoutTenant()->count());
    }

    public function test_read_is_isolated_to_booted_organization(): void
    {
        app(TenantContext::class)->boot($this->orgA->id);

        $this->assertSame(1, LegalCase::query()->count());
        $this->assertSame($this->caseA->id, LegalCase::query()->first()?->id);
        $this->assertNull(LegalCase::query()->find($this->caseB->id));

        $this->assertSame(1, Document::query()->count());
        $this->assertSame($this->docA->id, Document::query()->first()?->id);
        $this->assertNull(Document::query()->find($this->docB->id));

        $this->assertSame([$this->categoryA->id], Category::query()->pluck('id')->all());
    }

    public function test_update_query_cannot_touch_foreign_organization_rows(): void
    {
        app(TenantContext::class)->boot($this->orgA->id);

        $affected = LegalCase::query()->whereKey($this->caseB->id)->update(['status' => 'closed']);
        $this->assertSame(0, $affected);

        $this->caseB->refresh();
        $this->assertSame('open', $this->caseB->status);

        $own = LegalCase::query()->whereKey($this->caseA->id)->update(['status' => 'closed']);
        $this->assertSame(1, $own);
        $this->assertSame('closed', $this->caseA->fresh()->status);
    }

    public function test_delete_query_cannot_remove_foreign_organization_rows(): void
    {
        app(TenantContext::class)->boot($this->orgA->id);

        $deleted = Document::query()->whereKey($this->docB->id)->delete();
        $this->assertSame(0, $deleted);
        $this->assertTrue(Document::queryWithoutTenant()->whereKey($this->docB->id)->exists());

        $own = Document::query()->whereKey($this->docA->id)->delete();
        $this->assertSame(1, $own);
        $this->assertFalse(Document::queryWithoutTenant()->whereKey($this->docA->id)->exists());
    }

    public function test_relations_do_not_leak_across_organizations(): void
    {
        app(TenantContext::class)->boot($this->orgA->id);

        $case = LegalCase::query()->with('documents', 'category')->findOrFail($this->caseA->id);
        $this->assertSame([$this->docA->id], $case->documents->pluck('id')->all());
        $this->assertSame($this->categoryA->id, $case->category?->id);

        // Foreign case is invisible; its documents are not reachable through scoped parents.
        $this->assertNull(LegalCase::query()->find($this->caseB->id));
        $this->assertSame([], Document::query()->where('case_id', $this->caseB->id)->pluck('id')->all());

        // BelongsTo from a foreign document instance still applies the Document/Case scopes on reload paths.
        app(TenantContext::class)->boot($this->orgB->id);
        $foreignDoc = Document::query()->with('legalCase')->findOrFail($this->docB->id);
        $this->assertSame($this->caseB->id, $foreignDoc->legalCase?->id);
        $this->assertNull(Document::query()->find($this->docA->id));
    }

    public function test_creating_under_context_forces_caller_organization_id(): void
    {
        app(TenantContext::class)->boot($this->orgA->id);

        $case = LegalCase::query()->create([
            'organization_id' => $this->orgB->id,
            'reference' => 'EXP-FORCE-A',
            'title' => 'Debe quedar en A',
            'status' => 'open',
        ]);

        $this->assertSame($this->orgA->id, $case->organization_id);
        $this->assertTrue(LegalCase::query()->whereKey($case->id)->exists());

        app(TenantContext::class)->boot($this->orgB->id);
        $this->assertNull(LegalCase::query()->find($case->id));
    }

    public function test_updating_organization_id_to_foreign_tenant_is_rejected(): void
    {
        app(TenantContext::class)->boot($this->orgA->id);
        $case = LegalCase::query()->findOrFail($this->caseA->id);

        $this->expectException(TenantContextUnavailable::class);
        $case->update(['organization_id' => $this->orgB->id]);
    }

    public function test_switching_tenant_context_isolates_subsequent_queries(): void
    {
        $tenant = app(TenantContext::class);

        $tenant->boot($this->orgA->id);
        $this->assertSame([$this->caseA->id], LegalCase::query()->pluck('id')->all());

        $tenant->clear();
        $this->assertSame(0, LegalCase::query()->count());

        $tenant->boot($this->orgB->id);
        $this->assertSame([$this->caseB->id], LegalCase::query()->pluck('id')->all());
        $this->assertNull(Document::query()->find($this->docA->id));
    }

    public function test_organization_stays_unscoped_and_users_soft_scope_when_resolved(): void
    {
        $this->assertSame(2, Organization::query()->count());
        $this->assertTrue(Organization::query()->whereKey($this->orgB->id)->exists());

        // SoftBelongsToTenant: no TenantContext → auth/bootstrap can still list users.
        $this->assertFalse(app(TenantContext::class)->check());
        $this->assertGreaterThanOrEqual(2, User::query()->count());

        app(TenantContext::class)->boot($this->orgA->id);
        $this->assertSame(1, User::query()->count());
        $this->assertSame(
            [$this->orgA->id],
            User::query()->pluck('organization_id')->unique()->values()->all()
        );
        $this->assertNull(
            User::query()->where('organization_id', $this->orgB->id)->first()
        );
        $this->assertSame(2, User::queryWithoutTenant()->count());
    }

    private function seedTenants(): void
    {
        $this->orgA = Organization::query()->create([
            'name' => 'Org Scope A',
            'slug' => 'org-scope-a-'.fake()->unique()->numerify('###'),
            'status' => 'active',
        ]);
        $this->orgB = Organization::query()->create([
            'name' => 'Org Scope B',
            'slug' => 'org-scope-b-'.fake()->unique()->numerify('###'),
            'status' => 'active',
        ]);

        User::query()->create([
            'organization_id' => $this->orgA->id,
            'name' => 'Admin A',
            'email' => 'scope-a-'.fake()->unique()->numerify('###').'@example.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'administrator',
            'status' => 'active',
        ]);
        User::query()->create([
            'organization_id' => $this->orgB->id,
            'name' => 'Admin B',
            'email' => 'scope-b-'.fake()->unique()->numerify('###').'@example.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'administrator',
            'status' => 'active',
        ]);

        $this->categoryA = Category::query()->create([
            'organization_id' => $this->orgA->id,
            'name' => 'Cat A',
            'active' => true,
        ]);
        $this->categoryB = Category::query()->create([
            'organization_id' => $this->orgB->id,
            'name' => 'Cat B',
            'active' => true,
        ]);

        $this->caseA = LegalCase::query()->create([
            'organization_id' => $this->orgA->id,
            'category_id' => $this->categoryA->id,
            'reference' => 'EXP-SCOPE-A',
            'title' => 'Caso A',
            'status' => 'open',
        ]);
        $this->caseB = LegalCase::query()->create([
            'organization_id' => $this->orgB->id,
            'category_id' => $this->categoryB->id,
            'reference' => 'EXP-SCOPE-B',
            'title' => 'Caso B secreto',
            'status' => 'open',
        ]);

        $this->docA = Document::query()->create([
            'organization_id' => $this->orgA->id,
            'case_id' => $this->caseA->id,
            'category_id' => $this->categoryA->id,
            'title' => 'Doc A',
            'mime_type' => 'application/pdf',
            'size_bytes' => 10,
            'status' => 'indexed',
        ]);
        $this->docB = Document::query()->create([
            'organization_id' => $this->orgB->id,
            'case_id' => $this->caseB->id,
            'category_id' => $this->categoryB->id,
            'title' => 'Doc B secreto',
            'mime_type' => 'application/pdf',
            'size_bytes' => 10,
            'status' => 'indexed',
        ]);
    }
}
