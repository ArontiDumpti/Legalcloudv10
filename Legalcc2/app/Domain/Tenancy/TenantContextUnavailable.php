<?php

namespace App\Domain\Tenancy;

use RuntimeException;

final class TenantContextUnavailable extends RuntimeException
{
    public static function notResolved(): self
    {
        return new self('Tenant context is not resolved for the current request.');
    }

    public static function missingAuthenticatedUser(): self
    {
        return new self('Tenant context requires an authenticated user.');
    }

    public static function missingOrganization(): self
    {
        return new self('The authenticated user has no organization_id.');
    }

    public static function organizationUnavailable(): self
    {
        return new self('The authenticated account has no active organization.');
    }
}
