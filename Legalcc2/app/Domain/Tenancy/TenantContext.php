<?php

namespace App\Domain\Tenancy;

use App\Models\User;

/**
 * Request-scoped tenant identity derived exclusively from the authenticated
 * user's organization_id. Never read tenant ids from headers, query strings,
 * or client-supplied payloads.
 *
 * Registered as a scoped container binding so Octane / persistent workers
 * receive a fresh instance per request; clear() is also called on terminate.
 */
final class TenantContext
{
    private ?string $organizationId = null;

    /**
     * Bind the tenant from the authenticated user only.
     */
    public function bootFromUser(User $user): void
    {
        $organizationId = $user->organization_id;

        if (! is_string($organizationId) || $organizationId === '') {
            throw TenantContextUnavailable::missingOrganization();
        }

        $this->organizationId = $organizationId;
    }

    /**
     * Explicit boot for trusted internal callers (jobs, tests). Prefer bootFromUser in HTTP.
     */
    public function boot(string $organizationId): void
    {
        if ($organizationId === '') {
            throw TenantContextUnavailable::missingOrganization();
        }

        $this->organizationId = $organizationId;
    }

    /**
     * Drop tenant state so a recycled worker cannot leak the previous request.
     */
    public function clear(): void
    {
        $this->organizationId = null;
    }

    public function check(): bool
    {
        return is_string($this->organizationId) && $this->organizationId !== '';
    }

    /**
     * Fail closed: throws when no tenant is active.
     */
    public function organizationId(): string
    {
        if (! $this->check()) {
            throw TenantContextUnavailable::notResolved();
        }

        return $this->organizationId;
    }

    public function organizationIdOrNull(): ?string
    {
        return $this->check() ? $this->organizationId : null;
    }

    /**
     * Run work under a known organization (queue workers, trusted CLI).
     * Restores the previous context afterward so nested calls stay safe.
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(string $organizationId, callable $callback): mixed
    {
        $previous = $this->organizationId;
        $this->boot($organizationId);

        try {
            return $callback();
        } finally {
            $this->organizationId = $previous;
        }
    }

    /**
     * Resolve the active tenant for search/RAG/indexing.
     * Optional $organizationId is verified against the context (never trusted alone).
     */
    public function assertOrganization(?string $organizationId = null): string
    {
        $current = $this->organizationId();

        if (is_string($organizationId) && $organizationId !== '' && $organizationId !== $current) {
            throw TenantContextUnavailable::organizationUnavailable();
        }

        return $current;
    }
}
