<?php

namespace App\Models;

use App\Domain\Tenancy\BelongsToOrganizationScope;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EnforcesParentOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

#[Fillable(['organization_id', 'conversation_id', 'role', 'content', 'status', 'error_code'])]
class AssistantMessage extends Model
{
    use BelongsToTenant, EnforcesParentOrganization, HasUuids;

    protected function casts(): array
    {
        return ['content_encryption_version' => 'integer'];
    }

    protected function content(): Attribute
    {
        return Attribute::make(
            get: fn (string $value): string => (int) $this->content_encryption_version >= 1 ? Crypt::decryptString($value) : $value,
            set: fn (string $value): array => [
                'content' => Crypt::encryptString($value),
                'content_encryption_version' => 1,
            ],
        );
    }

    public function resolveParentOrganizationId(): ?string
    {
        $conversationId = $this->conversation_id;
        if (! is_string($conversationId) || $conversationId === '') {
            return null;
        }

        $organizationId = Conversation::queryWithoutTenant()->whereKey($conversationId)->value('organization_id');

        return is_string($organizationId) ? $organizationId : null;
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function citations(): HasMany
    {
        return $this->hasMany(Citation::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME)
            ->orderBy('reference_number');
    }
}
