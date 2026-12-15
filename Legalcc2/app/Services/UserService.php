<?php

namespace App\Services;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\RoleCatalog;
use App\Domain\Tenancy\TenantContext;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;

class UserService
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly AuditLogger $audit,
        private readonly RoleCatalog $roles,
    ) {}

    public function paginate(Request $request): LengthAwarePaginator
    {
        $organizationId = $this->tenants->assertOrganization($request->user()->organization_id);
        $query = User::query()->where('organization_id', $organizationId)
            ->when($request->query('role'), fn ($query, $role) => $query->where('role', $role));
        $perPage = min(max((int) $request->query('perPage', 20), 1), 100);
        $page = max((int) $request->query('page', 1), 1);
        $search = trim((string) $request->query('search', ''));
        if ($search === '') {
            return $query->orderBy('id')->paginate($perPage);
        }

        $emailHash = filter_var($search, FILTER_VALIDATE_EMAIL) ? User::emailLookupHash($search) : null;
        $users = $query->orderBy('id')->limit(5000)->get()
            ->filter(fn (User $user) => str_contains(mb_strtolower($user->name), mb_strtolower($search))
                || ($emailHash !== null && hash_equals((string) $user->email_hash, $emailHash)))->values();

        return new Paginator(
            $users->slice(($page - 1) * $perPage, $perPage)->values(),
            $users->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
    }

    public function find(Request $request, string $userId): User
    {
        $organizationId = $this->tenants->assertOrganization($request->user()->organization_id);

        return User::query()->where('organization_id', $organizationId)->where('public_id', $userId)->firstOrFail();
    }

    /** @param  array<string, mixed>  $data */
    public function create(Request $request, array $data): User
    {
        $organizationId = $this->tenants->assertOrganization($request->user()->organization_id);
        $organization = $request->user()->organization;
        if ($organization === null || $organization->id !== $organizationId) {
            abort(403);
        }
        if ($organization->hasReachedUserSeatLimit()) {
            $limit = $organization->userSeatLimit();
            throw new HttpResponseException(response()->json([
                'code' => 'plan_user_limit',
                'message' => "Tu plan {$organization->planLabel()} permite hasta {$limit} cuentas. Mejora a Enterprise para cuentas ilimitadas.",
            ], 422));
        }

        $user = User::query()->create([
            ...$data,
            'organization_id' => $organizationId,
            'status' => 'active',
        ]);

        $this->audit->record($request, $request->user(), 'user.created', 'user', $user->public_id, ['role' => $user->role]);

        return $user;
    }

    /** @param  array<string, mixed>  $data */
    public function update(Request $request, User $user, array $data): User
    {
        $user->fill($data)->save();
        $this->audit->record($request, $request->user(), 'user.updated', 'user', $user->public_id, array_intersect_key($data, array_flip(['role', 'status'])));

        return $user;
    }

    public function delete(Request $request, User $user): void
    {
        $this->audit->record($request, $request->user(), 'user.deleted', 'user', $user->public_id, ['role' => $user->role]);
        LegalCase::query()
            ->where('organization_id', $user->organization_id)
            ->where('owner_id', $user->public_id)
            ->update(['owner_id' => null]);
        $user->delete();
    }

    public function changeStatus(Request $request, User $user, string $status, string $action): User
    {
        $user->forceFill(['status' => $status])->save();
        $this->audit->record($request, $request->user(), $action, 'user', $user->public_id, ['status' => $status]);

        return $user;
    }

    public function assertRole(Request $request, string $roleId): void
    {
        $this->roles->find($roleId, $request->user()->organization);
    }

    public function replaceRole(Request $request, User $user, string $roleId): User
    {
        $this->assertRole($request, $roleId);
        $user->forceFill(['role' => $roleId])->save();
        $this->audit->record($request, $request->user(), 'user.roles_replaced', 'user', $user->public_id, ['role' => $roleId]);

        return $user;
    }
}
