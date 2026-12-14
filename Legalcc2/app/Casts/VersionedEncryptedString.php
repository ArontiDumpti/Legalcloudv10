<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Encrypts a string column and tracks the encryption version in a sibling column.
 * Avoids Attribute accessors named query()/name() that collide with Eloquent APIs.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class VersionedEncryptedString implements CastsAttributes
{
    public function __construct(private readonly string $versionField) {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $version = (int) ($attributes[$this->versionField] ?? 0);
        if ($version < 1) {
            return (string) $value;
        }

        try {
            return Crypt::decryptString((string) $value);
        } catch (\Throwable) {
            return '';
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [
                $key => null,
                $this->versionField => 0,
            ];
        }

        return [
            $key => Crypt::encryptString((string) $value),
            $this->versionField => 1,
        ];
    }
}
