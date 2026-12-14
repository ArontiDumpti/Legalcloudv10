<?php

namespace App\Models\Concerns;

use App\Domain\Tenancy\BelongsToOrganizationScope;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\TenantContextUnavailable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Apply organization_id tenancy to Eloquent models that store that column.
 * Reads are fail-closed via BelongsToOrganizationScope; writes under an active
 * TenantContext cannot assign a foreign organization_id.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(BelongsToOrganizationScope::NAME, new BelongsToOrganizationScope);

        static::creating(function (Model $model): void {
            $tenant = app(TenantContext::class);
            if (! $tenant->check()) {
                return;
            }

            $model->setAttribute('organization_id', $tenant->organizationId());
        });

        static::updating(function (Model $model): void {
            $tenant = app(TenantContext::class);
            if (! $tenant->check()) {
                return;
            }

            if ($model->isDirty('organization_id')
                && $model->getAttribute('organization_id') !== $tenant->organizationId()) {
                throw TenantContextUnavailable::organizationUnavailable();
            }

            $model->setAttribute('organization_id', $tenant->organizationId());
        });
    }

    /**
     * Trusted cross-tenant / bootstrap access (CLI, jobs bootstrap, tests).
     *
     * @return Builder<static>
     */
    public static function queryWithoutTenant(): Builder
    {
        return static::withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }
}
