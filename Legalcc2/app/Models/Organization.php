<?php

namespace App\Models;

use App\Domain\Tenancy\BelongsToOrganizationScope;
use App\Domain\Tenancy\BelongsToOrganizationWhenResolvedScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'status', 'plan', 'role_permissions'])]
class Organization extends Model
{
    use HasUuids;

    public const PLANS = ['free', 'pro', 'enterprise'];

    /** @var array<string, int|null> null = unlimited */
    public const PLAN_USER_LIMITS = [
        'free' => 3,
        'pro' => 10,
        'enterprise' => null,
    ];

    protected function casts(): array
    {
        return ['role_permissions' => 'array'];
    }

    public function planLabel(): string
    {
        return match ($this->plan) {
            'pro' => 'Pro',
            'enterprise' => 'Enterprise',
            default => 'Free',
        };
    }

    public function userSeatLimit(): ?int
    {
        $plan = in_array($this->plan, self::PLANS, true) ? $this->plan : 'free';

        return self::PLAN_USER_LIMITS[$plan];
    }

    public function hasReachedUserSeatLimit(): bool
    {
        $limit = $this->userSeatLimit();
        if ($limit === null) {
            return false;
        }

        return $this->users()
            ->withoutGlobalScope(BelongsToOrganizationWhenResolvedScope::NAME)
            ->count() >= $limit;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function cases(): HasMany
    {
        // FK organization_id already bounds the set; skip request TenantContext scope.
        return $this->hasMany(LegalCase::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }
}
