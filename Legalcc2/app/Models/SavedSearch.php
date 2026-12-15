<?php

namespace App\Models;

use App\Casts\VersionedEncryptedString;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['organization_id', 'user_id', 'name', 'query', 'filters'])]
class SavedSearch extends Model
{
    use BelongsToTenant, HasUuids;

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'name' => VersionedEncryptedString::class.':name_encryption_version',
            'query' => VersionedEncryptedString::class.':query_encryption_version',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
