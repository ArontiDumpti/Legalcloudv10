<?php

namespace App\Domain\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Soft tenant scope for models that must remain queryable during auth bootstrap
 * (e.g. User). When TenantContext is active, filters by organization_id;
 * when absent, does not fail-closed.
 */
final class BelongsToOrganizationWhenResolvedScope implements Scope
{
    public const string NAME = 'belongs_to_organization_when_resolved';

    public function apply(Builder $builder, Model $model): void
    {
        $tenant = app(TenantContext::class);

        if (! $tenant->check()) {
            return;
        }

        $builder->where(
            $model->qualifyColumn('organization_id'),
            '=',
            $tenant->organizationId(),
        );
    }
}
