<?php

namespace App\Models;

use App\Domain\Tenancy\BelongsToOrganizationScope;
use App\Domain\Tenancy\ParentOrganizationMismatch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EnforcesParentOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

#[Fillable(['organization_id', 'assistant_message_id', 'reference_number', 'document_id', 'document_version_id', 'page', 'excerpt', 'relevance'])]
class Citation extends Model
{
    use BelongsToTenant, EnforcesParentOrganization, HasUuids;

    protected function casts(): array
    {
        return ['page' => 'integer', 'relevance' => 'float', 'encryption_version' => 'integer'];
    }

    protected function excerpt(): Attribute
    {
        return Attribute::make(
            get: fn (string $value): string => (int) $this->encryption_version >= 1 ? Crypt::decryptString($value) : $value,
            set: fn (string $value): array => [
                'excerpt' => Crypt::encryptString($value),
                'encryption_version' => 1,
            ],
        );
    }

    public function resolveParentOrganizationId(): ?string
    {
        $messageId = $this->assistant_message_id;
        if (! is_string($messageId) || $messageId === '') {
            return null;
        }

        $messageOrg = AssistantMessage::queryWithoutTenant()->whereKey($messageId)->value('organization_id');
        if (! is_string($messageOrg) || $messageOrg === '') {
            return null;
        }

        $documentId = $this->document_id;
        if (is_string($documentId) && $documentId !== '') {
            $documentOrg = Document::queryWithoutTenant()->whereKey($documentId)->value('organization_id');
            if (is_string($documentOrg) && $documentOrg !== '' && $documentOrg !== $messageOrg) {
                throw ParentOrganizationMismatch::for('citations', 'document/conversation');
            }
        }

        return $messageOrg;
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(AssistantMessage::class, 'assistant_message_id')
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function documentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }
}
