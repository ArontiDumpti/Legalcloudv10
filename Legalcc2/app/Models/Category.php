<?php

namespace App\Models;

use App\Domain\Tenancy\BelongsToOrganizationScope;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['organization_id', 'name', 'description', 'color', 'active'])]
class Category extends Model
{
    use BelongsToTenant, HasUuids;

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function cases(): HasMany
    {
        return $this->hasMany(LegalCase::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }
}
