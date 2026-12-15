<?php

namespace App\Domain\Platform;

use App\Domain\Identity\IamClient;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class TenantProvisioner
{
    /**
     * @param  array{organization: string, admin_name: string, admin_email: string, admin_password: string, status?: string, plan?: string}  $data
     * @return array{organization: Organization, admin: User}
     */
    public function create(array $data): array
    {
        $organizationName = trim($data['organization']);
        $adminName = trim($data['admin_name']);
        $adminEmail = strtolower(trim($data['admin_email']));
        $adminPassword = (string) $data['admin_password'];
        $status = $data['status'] ?? 'active';
        $plan = strtolower((string) ($data['plan'] ?? 'free'));

        if ($organizationName === '' || $adminName === '' || ! filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminPassword) < 12) {
            throw new InvalidArgumentException('Datos de tenant u administrador incompletos.');
        }

        if (! in_array($plan, Organization::PLANS, true)) {
            throw new InvalidArgumentException('El plan debe ser Free, Pro o Enterprise.');
        }

        if (User::queryWithoutTenant()->where('email_hash', User::emailLookupHash($adminEmail))->exists()) {
            throw new InvalidArgumentException('Ya existe una cuenta con ese correo.');
        }

        $baseSlug = Str::slug($organizationName);
        if ($baseSlug === '') {
            throw new InvalidArgumentException('El nombre de la organización debe incluir letras o números.');
        }

        $slug = $baseSlug;
        for ($suffix = 2; Organization::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$baseSlug}-{$suffix}";
        }

        return DB::transaction(function () use ($organizationName, $slug, $status, $plan, $adminName, $adminEmail, $adminPassword): array {
            $organization = Organization::query()->create([
                'name' => $organizationName,
                'slug' => $slug,
                'status' => $status,
                'plan' => $plan,
            ]);

            $admin = User::queryWithoutTenant()->create([
                'organization_id' => $organization->id,
                'name' => $adminName,
                'email' => $adminEmail,
                'password' => $adminPassword,
                'role' => 'administrator',
                'status' => 'active',
            ]);

            $this->mirror($organization, $admin);

            return compact('organization', 'admin');
        });
    }

    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function createAdministrator(Organization $organization, array $data): User
    {
        $name = trim($data['name']);
        $email = strtolower(trim($data['email']));
        $password = (string) $data['password'];

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
            throw new InvalidArgumentException('Datos de administrador incompletos.');
        }

        if ($organization->hasReachedUserSeatLimit()) {
            $limit = $organization->userSeatLimit();
            throw new InvalidArgumentException(
                "El plan {$organization->planLabel()} permite hasta {$limit} cuentas. Pasa a Enterprise para cuentas ilimitadas."
            );
        }

        if (User::queryWithoutTenant()->where('email_hash', User::emailLookupHash($email))->exists()) {
            throw new InvalidArgumentException('Ya existe una cuenta con ese correo.');
        }

        $admin = User::queryWithoutTenant()->create([
            'organization_id' => $organization->id,
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => 'administrator',
            'status' => 'active',
        ]);
        $this->mirror($organization, $admin);

        return $admin;
    }

    private function mirror(Organization $organization, User $user): void
    {
        $iam = app(IamClient::class);
        if (! $iam->enabled()) {
            return;
        }

        $iam->importIdentity([
            'id' => $organization->id,
            'name' => $organization->name,
            'slug' => $organization->slug,
            'plan' => $organization->planKey(),
            'status' => $organization->status,
            'icon' => $organization->iconKey(),
            'rolePermissions' => $organization->role_permissions,
        ], [[
            'id' => $user->public_id,
            'name' => $user->name,
            'email' => $user->email,
            'passwordHash' => (string) $user->password,
            'role' => $user->role,
            'status' => $user->status,
        ]]);
    }
}
