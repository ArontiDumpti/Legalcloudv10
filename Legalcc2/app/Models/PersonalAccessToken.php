<?php

namespace App\Models;

use App\Domain\Tenancy\BelongsToOrganizationWhenResolvedScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'name', 'token_hash', 'abilities', 'last_used_at', 'expires_at'])]
class PersonalAccessToken extends Model
{
    protected function casts(): array
    {
        return ['abilities' => 'array', 'last_used_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        // Auth bootstrap must not depend on TenantContext from a previous request.
        return $this->belongsTo(User::class)
            ->withoutGlobalScope(BelongsToOrganizationWhenResolvedScope::NAME);
    }
}
