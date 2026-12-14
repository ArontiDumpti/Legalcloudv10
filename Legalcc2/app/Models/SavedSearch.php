<?php

namespace App\Models;

use App\Casts\VersionedEncryptedString;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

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
}
