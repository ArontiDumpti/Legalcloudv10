<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\TenantContextUnavailable;
use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after auth:api. Resolves tenant exclusively from user.organization_id
 * and rejects the request when the user or organization is missing/inactive.
 */
class BindTenantContext
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Ignore any client-supplied tenant hints; identity comes only from the bearer user.
        $request->headers->remove('X-Organization-Id');
        $request->headers->remove('X-Tenant-Id');

        $user = $request->user();

        if ($user === null) {
            return $this->reject('unauthenticated', 'Authentication is required.', 401);
        }

        $organizationId = $user->organization_id;

        if (! is_string($organizationId) || $organizationId === '') {
            return $this->reject(
                'organization_unavailable',
                'The authenticated account has no active organization.',
                403
            );
        }

        $organization = Organization::query()
            ->whereKey($organizationId)
            ->first();

        if ($organization === null || $organization->status !== 'active') {
            return $this->reject(
                'organization_unavailable',
                'The authenticated account has no active organization.',
                403
            );
        }

        try {
            $this->tenant->clear();
            $this->tenant->bootFromUser($user);
        } catch (TenantContextUnavailable) {
            return $this->reject(
                'organization_unavailable',
                'The authenticated account has no active organization.',
                403
            );
        }

        $request->attributes->set('tenant.organization_id', $this->tenant->organizationId());

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->tenant->clear();
    }

    private function reject(string $code, string $message, int $status): Response
    {
        $this->tenant->clear();

        return response()->json([
            'code' => $code,
            'message' => $message,
        ], $status);
    }
}
