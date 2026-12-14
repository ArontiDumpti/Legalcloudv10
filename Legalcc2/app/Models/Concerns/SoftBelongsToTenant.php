<?php

namespace App\Models\Concerns;

use App\Domain\Tenancy\BelongsToOrganizationWhenResolvedScope;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\TenantContextUnavailable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tenant filter for User-like models: scoped when TenantContext is active,
 * unrestricted during login/token bootstrap (no fail-closed empty set).
 *
 * @mixin Model
 */
trait SoftBelongsToTenant
{
    public static function bootSoftBelongsToTenant(): void
    {
        static::addGlobalScope(
            BelongsToOrganizationWhenResolvedScope::NAME,
            new BelongsToOrganizationWhenResolvedScope,
        );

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

    /** @return Builder<static> */
    public static function queryWithoutTenant(): Builder
    {
        return static::withoutGlobalScope(BelongsToOrganizationWhenResolvedScope::NAME);
    }
}
