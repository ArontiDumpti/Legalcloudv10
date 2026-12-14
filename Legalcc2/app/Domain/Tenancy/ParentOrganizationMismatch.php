<?php

namespace App\Domain\Tenancy;

use RuntimeException;

final class ParentOrganizationMismatch extends RuntimeException
{
    public static function for(string $child, string $parent): self
    {
        return new self("The {$child} organization_id must match its {$parent} organization_id.");
    }
}
