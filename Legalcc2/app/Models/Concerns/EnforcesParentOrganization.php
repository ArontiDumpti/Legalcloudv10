<?php

namespace App\Models\Concerns;

use App\Domain\Tenancy\ParentOrganizationMismatch;
use Illuminate\Database\Eloquent\Model;

/**
 * Keep child.organization_id aligned with the owning parent record.
 * Fills a missing organization_id from the parent; rejects mismatches.
 *
 * @mixin Model
 */
trait EnforcesParentOrganization
{
    public static function bootEnforcesParentOrganization(): void
    {
        static::saving(function (Model $model): void {
            /** @var Model&object{resolveParentOrganizationId: callable(): ?string} $model */
            $parentOrganizationId = $model->resolveParentOrganizationId();

            if (! is_string($parentOrganizationId) || $parentOrganizationId === '') {
                throw ParentOrganizationMismatch::for($model->getTable(), 'parent');
            }

            $current = $model->getAttribute('organization_id');

            if (! is_string($current) || $current === '') {
                $model->setAttribute('organization_id', $parentOrganizationId);

                return;
            }

            if ($current !== $parentOrganizationId) {
                throw ParentOrganizationMismatch::for($model->getTable(), 'parent');
            }
        });
    }

    /**
     * Resolve the authoritative organization_id from the parent row (unscoped).
     */
    abstract public function resolveParentOrganizationId(): ?string;
}
