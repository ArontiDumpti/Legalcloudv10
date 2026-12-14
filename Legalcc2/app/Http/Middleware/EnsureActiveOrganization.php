<?php

namespace App\Http\Middleware;

/**
 * @deprecated Prefer the tenant.context alias. Kept as a named subclass so
 * existing organization.active references continue to bind TenantContext.
 */
class EnsureActiveOrganization extends BindTenantContext
{
}
