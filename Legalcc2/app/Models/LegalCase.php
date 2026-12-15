<?php

namespace App\Models;

use App\Domain\Tenancy\BelongsToOrganizationScope;
use App\Domain\Tenancy\BelongsToOrganizationWhenResolvedScope;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

#[Fillable(['organization_id', 'category_id', 'owner_id', 'reference', 'reference_hash', 'title', 'description', 'status', 'matter'])]
class LegalCase extends Model
{
    use BelongsToTenant, HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'reference_encryption_version' => 'integer',
            'title_encryption_version' => 'integer',
            'description_encryption_version' => 'integer',
        ];
    }

    protected function reference(): Attribute
    {
        return Attribute::make(
            get: fn (string $value): string => $this->decryptStored($value, (int) $this->reference_encryption_version, 'Referencia no disponible'),
            set: fn (string $value): array => [
                'reference' => Crypt::encryptString(trim($value)),
                'reference_hash' => self::referenceLookupHash($value),
                'reference_encryption_version' => 1,
            ],
        );
    }

    protected function title(): Attribute
    {
        return $this->encryptedTextAttribute('title', 'title_encryption_version', 'Expediente no disponible');
    }

    protected function description(): Attribute
    {
        return $this->encryptedTextAttribute('description', 'description_encryption_version');
    }

    public static function referenceLookupHash(string $reference): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($reference)), (string) config('app.key'));
    }

    private function encryptedTextAttribute(string $field, string $versionField, ?string $fallback = null): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?string => $value === null ? null : $this->decryptStored($value, (int) $this->{$versionField}, $fallback),
            set: fn (?string $value): array => [
                $field => $value === null ? null : Crypt::encryptString($value),
                $versionField => $value === null ? 0 : 1,
            ],
        );
    }

    private function decryptStored(string $value, int $version, ?string $fallback = null): string
    {
        if ($version < 1) {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return $fallback ?? '';
        }
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function documents(): HasMany
    {
        // case_id FK bounds the set; avoid $this->organization_id (breaks eager loads).
        return $this->hasMany(Document::class, 'case_id')
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(CaseParticipant::class, 'case_id')
            ->withoutGlobalScope(BelongsToOrganizationScope::NAME);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id', 'public_id')
            ->withoutGlobalScope(BelongsToOrganizationWhenResolvedScope::NAME);
    }
}
