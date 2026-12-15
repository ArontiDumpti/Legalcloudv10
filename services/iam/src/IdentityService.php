<?php

namespace Iam;

/**
 * Fuente de verdad de inquilinos, usuarios, roles y tokens.
 * El inquilino sale siempre del token, nunca de un id enviado por el cliente.
 */
final class IdentityService
{
    public function __construct(
        private readonly \PDO $db,
        private readonly Vault $vault,
        private readonly int $tokenTtlDays = 30,
        private readonly int $loginLimit = 5,
        private readonly int $passwordCost = 12,
        private ?\DateTimeImmutable $now = null,
    ) {}

    /** Alta pública. El plan queda en Free aunque el cuerpo intente otra cosa. */
    public function register(array $input): array
    {
        $this->rejectClientTenantChoice($input);
        $organizationName = $this->requiredText($input, 'organization', 2, 180);
        $name = $this->requiredText($input, 'name', 2, 160);
        $email = $this->email($input['email'] ?? null);
        $password = $this->password($input['password'] ?? null);
        $this->assertEmailAvailable($email);

        $slug = $this->uniqueSlug($this->slug($organizationName));
        $now = $this->stamp();
        $organizationId = self::uuid();
        $userId = self::uuid();

        $this->db->beginTransaction();
        try {
            $this->insertOrganization($organizationId, $organizationName, $slug, 'free', 'active', 'building', null, $now);
            $this->insertUser($userId, $organizationId, $name, $email, $this->vault->hashPassword($password, $this->passwordCost), 'administrator', 'active', $now);
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $this->sessionBody($this->mustUser($userId), $this->mustOrganization($organizationId), null);
    }

    public function login(string $email, string $password, string $ip): array
    {
        $email = $this->email($email);
        $hash = $this->vault->emailHash($email);
        $this->assertNotRateLimited($hash, $ip);

        $user = $this->one('SELECT * FROM users WHERE email_hash = ?', [$hash]);
        $organization = $user ? $this->mustOrganization($user['organization_id']) : null;
        $valid = $user
            && $organization
            && $user['status'] === 'active'
            && $organization['status'] === 'active'
            && $this->vault->verifyPassword($password, $user['password_hash']);

        if (! $valid) {
            $this->recordAttempt($hash, $ip);
            throw new IdentityException('unauthenticated', 'The supplied credentials are invalid.', 401);
        }

        $token = $this->issueToken($user['id']);

        return $this->sessionBody($user, $organization, $token);
    }

    public function logout(string $plainToken): void
    {
        $tokenHash = hash('sha256', $plainToken);
        $this->db->prepare('DELETE FROM access_tokens WHERE token_hash = ?')->execute([$tokenHash]);
    }

    public function authenticate(string $plainToken): array
    {
        $row = $this->one('SELECT * FROM access_tokens WHERE token_hash = ?', [hash('sha256', $plainToken)]);
        if ($row === null || $row['expires_at'] <= $this->stamp()) {
            throw new IdentityException('unauthenticated', 'The supplied credentials are invalid.', 401);
        }

        $user = $this->mustUser($row['user_id']);
        $organization = $this->mustOrganization($user['organization_id']);
        if ($user['status'] !== 'active' || $organization['status'] !== 'active') {
            throw new IdentityException('unauthenticated', 'The supplied credentials are invalid.', 401);
        }

        $this->db->prepare('UPDATE access_tokens SET last_used_at = ? WHERE id = ?')->execute([$this->stamp(), $row['id']]);

        return $this->sessionBody($user, $organization, null);
    }

    public function listUsers(array $actor, ?string $role): array
    {
        $this->requirePermission($actor, 'users.manage');
        $sql = 'SELECT * FROM users WHERE organization_id = ?';
        $params = [$actor['organization']['id']];
        if ($role !== null && $role !== '') {
            if (! isset(Catalog::ROLES[$role])) {
                throw new IdentityException('invalid_role', 'Ese rol no existe.');
            }
            $sql .= ' AND role = ?';
            $params[] = $role;
        }
        $sql .= ' ORDER BY created_at ASC';
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return array_map(fn (array $user): array => $this->publicUser($user), $statement->fetchAll());
    }

    public function createUser(array $actor, array $input): array
    {
        $this->rejectClientTenantChoice($input);
        $this->requirePermission($actor, 'users.manage');
        $organization = $this->mustOrganization($actor['organization']['id']);
        $limit = Catalog::seatLimit($organization['plan']);
        if ($limit !== null) {
            $count = (int) $this->value('SELECT COUNT(*) FROM users WHERE organization_id = ?', [$organization['id']]);
            if ($count >= $limit) {
                $label = $organization['plan'] === 'pro' ? 'Pro' : 'Free';
                throw new IdentityException('plan_user_limit', "Tu plan {$label} permite hasta {$limit} cuentas. Mejora a Enterprise para cuentas ilimitadas.");
            }
        }

        $name = $this->requiredText($input, 'name', 2, 160);
        $email = $this->email($input['email'] ?? null);
        $password = $this->password($input['password'] ?? null);
        $role = (string) ($input['role'] ?? 'consultant');
        if (! isset(Catalog::ROLES[$role])) {
            throw new IdentityException('invalid_role', 'Ese rol no existe.');
        }
        $this->assertEmailAvailable($email);

        $userId = self::uuid();
        $this->insertUser($userId, $organization['id'], $name, $email, $this->vault->hashPassword($password, $this->passwordCost), $role, 'active', $this->stamp());

        return $this->publicUser($this->mustUser($userId));
    }

    public function showUser(array $actor, string $userId): array
    {
        $this->requirePermission($actor, 'users.manage');

        return $this->publicUser($this->userInOrganization($actor, $userId));
    }

    public function updateUser(array $actor, string $userId, array $input): array
    {
        $this->rejectClientTenantChoice($input);
        $this->requirePermission($actor, 'users.manage');
        $user = $this->userInOrganization($actor, $userId);
        $name = array_key_exists('name', $input) ? $this->requiredText($input, 'name', 2, 160) : null;
        $email = array_key_exists('email', $input) ? $this->email($input['email']) : null;
        $role = array_key_exists('role', $input) ? (string) $input['role'] : null;
        $status = array_key_exists('status', $input) ? (string) $input['status'] : null;

        if ($role !== null && ! isset(Catalog::ROLES[$role])) {
            throw new IdentityException('invalid_role', 'Ese rol no existe.');
        }
        if ($status !== null && ! in_array($status, ['active', 'suspended'], true)) {
            throw new IdentityException('validation', 'El estado debe ser active o suspended.');
        }
        if ($status === 'suspended' && $user['id'] === $actor['user']['id']) {
            throw new IdentityException('cannot_suspend_self', 'No puedes suspender tu propia cuenta.');
        }
        if ($role !== null && $role !== 'administrator' && $user['id'] === $actor['user']['id'] && $user['role'] === 'administrator') {
            throw new IdentityException('cannot_demote_self', 'No puedes quitarte el rol de administrador.');
        }
        if ($email !== null) {
            $hash = $this->vault->emailHash($email);
            $existing = $this->one('SELECT id FROM users WHERE email_hash = ? AND id != ?', [$hash, $user['id']]);
            if ($existing !== null) {
                throw new IdentityException('email_taken', 'Ya existe una cuenta con ese correo.');
            }
        }

        $this->db->prepare('UPDATE users SET name_ciphertext = ?, email_ciphertext = ?, email_hash = ?, role = ?, status = ?, updated_at = ? WHERE id = ?')->execute([
            $name !== null ? $this->vault->encrypt($name) : $user['name_ciphertext'],
            $email !== null ? $this->vault->encrypt($email) : $user['email_ciphertext'],
            $email !== null ? $this->vault->emailHash($email) : $user['email_hash'],
            $role ?? $user['role'],
            $status ?? $user['status'],
            $this->stamp(),
            $user['id'],
        ]);

        return $this->publicUser($this->mustUser($user['id']));
    }

    public function changeStatus(array $actor, string $userId, string $status): array
    {
        return $this->updateUser($actor, $userId, ['status' => $status]);
    }

    public function replaceRole(array $actor, string $userId, array $roles): array
    {
        if (count($roles) !== 1 || ! is_string($roles[0] ?? null)) {
            throw new IdentityException('validation', 'Indica un solo rol.');
        }

        return $this->updateUser($actor, $userId, ['role' => $roles[0]]);
    }

    public function deleteUser(array $actor, string $userId): void
    {
        $this->requirePermission($actor, 'users.manage');
        $user = $this->userInOrganization($actor, $userId);
        if ($user['id'] === $actor['user']['id']) {
            throw new IdentityException('cannot_delete_self', 'No puedes eliminar tu propia cuenta.');
        }
        $this->db->prepare('DELETE FROM access_tokens WHERE user_id = ?')->execute([$user['id']]);
        $this->db->prepare('DELETE FROM users WHERE id = ?')->execute([$user['id']]);
    }

    public function organization(array $actor): array
    {
        return $this->publicOrganization($this->mustOrganization($actor['organization']['id']));
    }

    public function updateOrganization(array $actor, array $input): array
    {
        foreach (['plan', 'status', 'slug', 'organization_id', 'organizationId'] as $field) {
            if (array_key_exists($field, $input)) {
                throw new IdentityException('prohibited_field', 'Ese dato no se puede cambiar desde el espacio.');
            }
        }
        $this->requirePermission($actor, 'users.manage');
        $organization = $this->mustOrganization($actor['organization']['id']);
        $name = array_key_exists('name', $input) ? $this->requiredText($input, 'name', 2, 180) : $organization['name'];
        $icon = array_key_exists('icon', $input) ? (string) $input['icon'] : $organization['icon'];
        if (! array_key_exists('name', $input) && ! array_key_exists('icon', $input)) {
            throw new IdentityException('validation', 'Indica el nombre o el ícono.');
        }
        if (! in_array($icon, Catalog::ICONS, true)) {
            throw new IdentityException('invalid_icon', 'Ese ícono no está disponible.');
        }

        $this->db->prepare('UPDATE organizations SET name = ?, icon = ?, updated_at = ? WHERE id = ?')->execute([
            $name,
            $icon,
            $this->stamp(),
            $organization['id'],
        ]);

        return $this->publicOrganization($this->mustOrganization($organization['id']));
    }

    public function roles(array $actor): array
    {
        $organization = $this->mustOrganization($actor['organization']['id']);

        return Catalog::roles($this->overrides($organization));
    }

    /** @return list<string> */
    public function permissionCatalog(array $actor): array
    {
        $this->mustOrganization($actor['organization']['id']);

        return Catalog::PERMISSIONS;
    }

    public function role(array $actor, string $roleId): array
    {
        $organization = $this->mustOrganization($actor['organization']['id']);
        $role = $this->roleDefinition($organization, $roleId);

        return $role;
    }

    public function renameRole(array $actor, string $roleId, string $label): array
    {
        $this->requirePermission($actor, 'users.manage');
        $organization = $this->mustOrganization($actor['organization']['id']);
        $this->guardCustomRoles($organization);
        $current = $this->roleDefinition($organization, $roleId);
        $label = trim($label);
        if (mb_strlen($label) < 2 || mb_strlen($label) > 80) {
            throw new IdentityException('validation', 'El nombre del rol debe tener entre 2 y 80 caracteres.');
        }
        $stored = $this->overrides($organization) ?? [];
        $stored[$roleId] = ['label' => $label, 'permissions' => $current['permissions']];
        $this->saveOverrides($organization['id'], $stored);

        return $this->roleDefinition($this->mustOrganization($organization['id']), $roleId);
    }

    /** @param  list<string>  $permissions */
    public function replacePermissions(array $actor, string $roleId, array $permissions): array
    {
        $this->requirePermission($actor, 'users.manage');
        $organization = $this->mustOrganization($actor['organization']['id']);
        $this->guardCustomRoles($organization);
        $current = $this->roleDefinition($organization, $roleId);
        $unknown = array_diff($permissions, Catalog::PERMISSIONS);
        if ($unknown !== []) {
            throw new IdentityException('validation', 'Hay permisos que no existen: '.implode(', ', $unknown).'.');
        }
        $stored = $this->overrides($organization) ?? [];
        $stored[$roleId] = [
            'label' => $current['label'],
            'permissions' => array_values(array_unique($permissions)),
        ];
        $this->saveOverrides($organization['id'], $stored);

        return $this->roleDefinition($this->mustOrganization($organization['id']), $roleId);
    }

    /** Alta interna: el panel de plataforma sí puede elegir el plan. */
    public function provision(array $input): array
    {
        $plan = (string) ($input['plan'] ?? 'free');
        if (! isset(Catalog::PLANS[$plan])) {
            throw new IdentityException('validation', 'El plan debe ser free, pro o enterprise.');
        }
        $organizationName = $this->requiredText($input, 'organization', 2, 180);
        $name = $this->requiredText($input, 'name', 2, 160);
        $email = $this->email($input['email'] ?? null);
        $password = $this->password($input['password'] ?? null);
        $icon = (string) ($input['icon'] ?? 'building');
        if (! in_array($icon, Catalog::ICONS, true)) {
            throw new IdentityException('invalid_icon', 'Ese ícono no está disponible.');
        }
        $this->assertEmailAvailable($email);
        $slug = $this->uniqueSlug($this->slug($organizationName));
        $now = $this->stamp();
        $organizationId = self::uuid();
        $userId = self::uuid();

        $this->db->beginTransaction();
        try {
            $this->insertOrganization($organizationId, $organizationName, $slug, $plan, 'active', $icon, null, $now);
            $this->insertUser($userId, $organizationId, $name, $email, $this->vault->hashPassword($password, $this->passwordCost), 'administrator', 'active', $now);
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $this->sessionBody($this->mustUser($userId), $this->mustOrganization($organizationId), null);
    }

    /**
     * Copia un inquilino que ya vive en la aplicación, conservando sus ids
     * y el hash de contraseña para no pedirla de nuevo.
     */
    public function importIdentity(array $organization, array $users): array
    {
        $id = $this->uuidField($organization['id'] ?? null);
        $name = $this->requiredText($organization, 'name', 2, 180);
        $plan = (string) ($organization['plan'] ?? 'free');
        if (! isset(Catalog::PLANS[$plan])) {
            throw new IdentityException('validation', 'El plan debe ser free, pro o enterprise.');
        }
        $status = (string) ($organization['status'] ?? 'active');
        if (! in_array($status, ['active', 'suspended'], true)) {
            throw new IdentityException('validation', 'El estado del espacio no es válido.');
        }
        $icon = (string) ($organization['icon'] ?? 'building');
        if (! in_array($icon, Catalog::ICONS, true)) {
            $icon = 'building';
        }
        $slug = $this->slug((string) ($organization['slug'] ?? $name));
        if ($slug === '') {
            $slug = 'espacio';
        }
        $slug = $this->uniqueSlug($slug, $id);
        $overrides = $organization['rolePermissions'] ?? null;
        if ($overrides !== null && ! is_array($overrides)) {
            throw new IdentityException('validation', 'Los permisos de rol no tienen el formato esperado.');
        }

        $prepared = [];
        foreach ($users as $user) {
            if (! is_array($user)) {
                throw new IdentityException('validation', 'Cada usuario debe ser un objeto.');
            }
            $userId = $this->uuidField($user['id'] ?? null);
            $role = (string) ($user['role'] ?? 'consultant');
            $userStatus = (string) ($user['status'] ?? 'active');
            if (! isset(Catalog::ROLES[$role]) || ! in_array($userStatus, ['active', 'suspended'], true)) {
                throw new IdentityException('validation', 'Hay un usuario con rol o estado inválido.');
            }
            $email = $this->email($user['email'] ?? null);
            $passwordHash = (string) ($user['passwordHash'] ?? '');
            if (! preg_match('/^\$(2[aby]|argon2id)\$/', $passwordHash)) {
                throw new IdentityException('validation', 'Falta el hash de contraseña de '.$email.'.');
            }
            $existingEmail = $this->one('SELECT id, organization_id FROM users WHERE email_hash = ?', [$this->vault->emailHash($email)]);
            if ($existingEmail !== null && $existingEmail['id'] !== $userId) {
                throw new IdentityException('email_taken', 'Ya existe una cuenta con ese correo.');
            }
            $existingUser = $this->one('SELECT organization_id FROM users WHERE id = ?', [$userId]);
            if ($existingUser !== null && $existingUser['organization_id'] !== $id) {
                throw new IdentityException('validation', 'Un usuario no puede cambiar de espacio.');
            }
            $prepared[] = [$userId, $this->requiredText($user, 'name', 2, 160), $email, $passwordHash, $role, $userStatus];
        }

        $now = $this->stamp();
        $this->db->beginTransaction();
        try {
            if ($this->one('SELECT id FROM organizations WHERE id = ?', [$id]) === null) {
                $this->insertOrganization($id, $name, $slug, $plan, $status, $icon, $overrides, $now);
            } else {
                $this->db->prepare('UPDATE organizations SET name = ?, slug = ?, status = ?, plan = ?, icon = ?, role_permissions = ?, updated_at = ? WHERE id = ?')->execute([
                    $name, $slug, $status, $plan, $icon, $overrides === null ? null : json_encode($overrides, JSON_THROW_ON_ERROR), $now, $id,
                ]);
            }
            foreach ($prepared as [$userId, $userName, $email, $passwordHash, $role, $userStatus]) {
                if ($this->one('SELECT id FROM users WHERE id = ?', [$userId]) === null) {
                    $this->insertUser($userId, $id, $userName, $email, $passwordHash, $role, $userStatus, $now);
                } else {
                    $this->db->prepare('UPDATE users SET name_ciphertext = ?, email_ciphertext = ?, email_hash = ?, password_hash = ?, role = ?, status = ?, updated_at = ? WHERE id = ?')->execute([
                        $this->vault->encrypt($userName),
                        $this->vault->encrypt(mb_strtolower(trim($email))),
                        $this->vault->emailHash($email),
                        $passwordHash,
                        $role,
                        $userStatus,
                        $now,
                        $userId,
                    ]);
                }
            }
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $this->publicOrganization($this->mustOrganization($id));
    }

    private function sessionBody(array $user, array $organization, ?array $token): array
    {
        $overrides = $this->overrides($organization);
        $body = [
            'user' => $this->publicUser($user),
            'organization' => $this->publicOrganization($organization),
            'permissions' => Catalog::effectivePermissions($organization['plan'], $user['role'], $overrides),
            'home' => Catalog::ROLES[$user['role']]['home'] ?? '/dashboard',
        ];
        if ($token !== null) {
            $body['accessToken'] = $token['plain'];
            $body['tokenType'] = 'Bearer';
            $body['expiresAt'] = $token['expiresAt'];
        }

        return $body;
    }

    private function issueToken(string $userId): array
    {
        $plain = bin2hex(random_bytes(32));
        $expires = $this->now()->modify('+'.$this->tokenTtlDays.' days');
        $this->db->prepare('INSERT INTO access_tokens (id, user_id, name, token_hash, expires_at, last_used_at, created_at) VALUES (?, ?, ?, ?, ?, NULL, ?)')->execute([
            self::uuid(),
            $userId,
            'api-client',
            hash('sha256', $plain),
            $expires->format('Y-m-d H:i:s'),
            $this->stamp(),
        ]);

        return ['plain' => $plain, 'expiresAt' => $expires->format('Y-m-d\TH:i:s\Z')];
    }

    private function insertOrganization(string $id, string $name, string $slug, string $plan, string $status, string $icon, ?array $overrides, string $now): void
    {
        $this->db->prepare('INSERT INTO organizations (id, name, slug, status, plan, icon, role_permissions, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
            $id,
            $name,
            $slug,
            $status,
            $plan,
            $icon,
            $overrides === null ? null : json_encode($overrides, JSON_THROW_ON_ERROR),
            $now,
            $now,
        ]);
    }

    private function insertUser(string $id, string $organizationId, string $name, string $email, string $passwordHash, string $role, string $status, string $now): void
    {
        $this->db->prepare('INSERT INTO users (id, organization_id, name_ciphertext, email_ciphertext, email_hash, password_hash, role, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
            $id,
            $organizationId,
            $this->vault->encrypt(trim($name)),
            $this->vault->encrypt(mb_strtolower(trim($email))),
            $this->vault->emailHash($email),
            $passwordHash,
            $role,
            $status,
            $now,
            $now,
        ]);
    }

    private function publicUser(array $user): array
    {
        return [
            'id' => $user['id'],
            'name' => $this->vault->decrypt($user['name_ciphertext']),
            'email' => $this->vault->decrypt($user['email_ciphertext']),
            'role' => $user['role'],
            'status' => $user['status'],
            'organizationId' => $user['organization_id'],
        ];
    }

    private function publicOrganization(array $organization): array
    {
        return [
            'id' => $organization['id'],
            'name' => $organization['name'],
            'slug' => $organization['slug'],
            'plan' => $organization['plan'],
            'status' => $organization['status'],
            'icon' => $organization['icon'],
        ];
    }

    /** @return array<string, mixed>|null */
    private function overrides(array $organization): ?array
    {
        if ($organization['role_permissions'] === null || $organization['role_permissions'] === '') {
            return null;
        }
        $decoded = json_decode((string) $organization['role_permissions'], true);

        return is_array($decoded) ? $decoded : null;
    }

    private function saveOverrides(string $organizationId, array $overrides): void
    {
        $this->db->prepare('UPDATE organizations SET role_permissions = ?, updated_at = ? WHERE id = ?')->execute([
            json_encode($overrides, JSON_THROW_ON_ERROR),
            $this->stamp(),
            $organizationId,
        ]);
    }

    /** @return array{id: string, label: string, permissions: list<string>} */
    private function roleDefinition(array $organization, string $roleId): array
    {
        foreach (Catalog::roles($this->overrides($organization)) as $role) {
            if ($role['id'] === $roleId) {
                return $role;
            }
        }

        throw new IdentityException('not_found', 'Ese rol no existe.', 404);
    }

    private function guardCustomRoles(array $organization): void
    {
        if (Catalog::allowsCustomRoles($organization['plan'])) {
            return;
        }
        $label = match ($organization['plan']) {
            'pro' => 'Pro',
            'enterprise' => 'Enterprise',
            default => 'Free',
        };
        throw new IdentityException('plan_custom_roles', 'El plan '.$label.' no permite personalizar roles. Esa opción está en Pro y Enterprise.');
    }

    private function requirePermission(array $actor, string $permission): void
    {
        if (! in_array($permission, $actor['permissions'] ?? [], true)) {
            throw new IdentityException('forbidden', 'No tienes permiso para esta acción.', 403);
        }
    }

    private function userInOrganization(array $actor, string $userId): array
    {
        $user = $this->one('SELECT * FROM users WHERE id = ? AND organization_id = ?', [$userId, $actor['organization']['id']]);
        if ($user === null) {
            throw new IdentityException('not_found', 'No se encontró el usuario.', 404);
        }

        return $user;
    }

    private function assertEmailAvailable(string $email): void
    {
        if ($this->one('SELECT id FROM users WHERE email_hash = ?', [$this->vault->emailHash($email)]) !== null) {
            throw new IdentityException('email_taken', 'Ya existe una cuenta con ese correo.');
        }
    }

    private function assertNotRateLimited(string $emailHash, string $ip): void
    {
        $since = $this->now()->modify('-1 minute')->format('Y-m-d H:i:s');
        $count = (int) $this->value('SELECT COUNT(*) FROM login_attempts WHERE email_hash = ? AND ip = ? AND attempted_at >= ?', [$emailHash, $ip, $since]);
        if ($count >= $this->loginLimit) {
            throw new IdentityException('rate_limited', 'Demasiados intentos. Espera un momento.', 429);
        }
    }

    private function recordAttempt(string $emailHash, string $ip): void
    {
        $this->db->prepare('INSERT INTO login_attempts (id, email_hash, ip, attempted_at) VALUES (?, ?, ?, ?)')->execute([
            self::uuid(),
            $emailHash,
            $ip,
            $this->stamp(),
        ]);
    }

    private function rejectClientTenantChoice(array $input): void
    {
        foreach (['plan', 'organization_id', 'organizationId', 'slug'] as $field) {
            if (array_key_exists($field, $input)) {
                throw new IdentityException('prohibited_field', 'Ese dato no se puede elegir en este canal.');
            }
        }
    }

    private function uniqueSlug(string $base, ?string $ignoreId = null): string
    {
        if ($base === '') {
            throw new IdentityException('invalid_organization', 'El nombre de la organización debe incluir letras o números.');
        }
        $slug = $base;
        for ($suffix = 2; ; $suffix++) {
            $row = $this->one('SELECT id FROM organizations WHERE slug = ?', [$slug]);
            if ($row === null || $row['id'] === $ignoreId) {
                return $slug;
            }
            $slug = $base.'-'.$suffix;
        }
    }

    private function slug(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';

        return trim($value, '-');
    }

    private function requiredText(array $input, string $field, int $min, int $max): string
    {
        $value = trim((string) ($input[$field] ?? ''));
        if (mb_strlen($value) < $min || mb_strlen($value) > $max) {
            throw new IdentityException('validation', 'Revisa el campo '.$field.'.');
        }

        return $value;
    }

    private function email(mixed $value): string
    {
        $email = mb_strtolower(trim((string) $value));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            throw new IdentityException('validation', 'El correo no es válido.');
        }

        return $email;
    }

    private function password(mixed $value): string
    {
        $password = (string) $value;
        if (strlen($password) < 12 || strlen($password) > 255) {
            throw new IdentityException('validation', 'La contraseña debe tener al menos 12 caracteres.');
        }

        return $password;
    }

    private function uuidField(mixed $value): string
    {
        $id = strtolower(trim((string) $value));
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id)) {
            throw new IdentityException('validation', 'Falta un identificador válido.');
        }

        return $id;
    }

    private function mustUser(string $id): array
    {
        $user = $this->one('SELECT * FROM users WHERE id = ?', [$id]);
        if ($user === null) {
            throw new IdentityException('not_found', 'No se encontró el usuario.', 404);
        }

        return $user;
    }

    private function mustOrganization(string $id): array
    {
        $organization = $this->one('SELECT * FROM organizations WHERE id = ?', [$id]);
        if ($organization === null) {
            throw new IdentityException('not_found', 'No se encontró el espacio.', 404);
        }

        return $organization;
    }

    private function one(string $sql, array $params): ?array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    private function value(string $sql, array $params): mixed
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchColumn();
    }

    private function now(): \DateTimeImmutable
    {
        return $this->now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    private function stamp(): string
    {
        return $this->now()->format('Y-m-d H:i:s');
    }

    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
