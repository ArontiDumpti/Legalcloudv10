<?php

namespace App\Domain\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope: restrict queries to the active TenantContext organization.
 * Fail closed — with no valid tenant, the query matches zero rows.
 */
final class BelongsToOrganizationScope implements Scope
{
    public const string NAME = 'belongs_to_organization';

    public function apply(Builder $builder, Model $model): void
    {
        $tenant = app(TenantContext::class);

        if (! $tenant->check()) {
            $builder->whereRaw('0 = 1');

            return;
        }

        $builder->where(
            $model->qualifyColumn('organization_id'),
            '=',
            $tenant->organizationId(),
        );
    }
}
