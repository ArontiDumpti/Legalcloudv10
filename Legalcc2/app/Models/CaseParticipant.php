<?php

namespace App\Models;

use App\Domain\Tenancy\BelongsToOrganizationScope;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EnforcesParentOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['organization_id', 'case_id', 'user_id', 'assigned_by'])]
class CaseParticipant extends Model
{
    use BelongsToTenant, EnforcesParentOrganization, HasUuids;

    public function resolveParentOrganizationId(): ?string
    {
        $caseId = $this->case_id;
        if (! is_string($caseId) || $caseId === '') {
            return null;
        }

        $organizationId = LegalCase::queryWithoutTenant()->whereKey($caseId)->value('organization_id');

        return is_string($organizationId) ? $organizationId : null;
    }

    public function legalCase(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'case_id')
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'public_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by', 'public_id');
    }
}
