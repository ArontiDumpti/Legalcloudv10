<?php

namespace App\Models;

use App\Domain\Tenancy\BelongsToOrganizationScope;
use App\Domain\Tenancy\BelongsToOrganizationWhenResolvedScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'status', 'plan', 'icon', 'role_permissions'])]
class Organization extends Model
{
    use HasUuids;

    public const PLANS = ['free', 'pro', 'enterprise'];

    /** @var list<string> */
    public const ICONS = ['building', 'balance', 'shield', 'landmark', 'book', 'folder', 'users', 'seal'];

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

    public function planKey(): string
    {
        return in_array($this->plan, self::PLANS, true) ? $this->plan : 'free';
    }

    public function iconKey(): string
    {
        return in_array($this->icon, self::ICONS, true) ? $this->icon : 'building';
    }

    /** @return array{storage_bytes: int|null, custom_roles: bool, permissions: list<string>|string} */
    public function planDefinition(): array
    {
        $plans = config('legalcloud.plans', []);
        $definition = $plans[$this->planKey()] ?? $plans['free'] ?? [];

        return [
            'storage_bytes' => $definition['storage_bytes'] ?? 1_073_741_824,
            'custom_roles' => (bool) ($definition['custom_roles'] ?? false),
            'permissions' => $definition['permissions'] ?? [],
        ];
    }

    public function grantsPermission(string $permission): bool
    {
        $allowed = $this->planDefinition()['permissions'];
        if ($allowed === '*') {
            return true;
        }

        return in_array($permission, $allowed, true);
    }

    public function allowsCustomRoles(): bool
    {
        return $this->planDefinition()['custom_roles'];
    }

    public function storageLimitBytes(): ?int
    {
        $limit = $this->planDefinition()['storage_bytes'];

        return $limit === null ? null : (int) $limit;
    }

    public function hasStorageFor(int $additionalBytes): bool
    {
        $limit = $this->storageLimitBytes();
        if ($limit === null) {
            return true;
        }

        $used = (int) $this->documents()->sum('size_bytes');

        return $used + $additionalBytes <= $limit;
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

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(UserNotification::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function auditEvents(): HasMany
    {
        return $this->hasMany(AuditEvent::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function processingJobs(): HasMany
    {
        return $this->hasMany(ProcessingJob::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }
}
