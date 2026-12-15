<?php

namespace Iam;

final class Kernel
{
    public function __construct(
        private readonly IdentityService $identity,
        private readonly string $serviceToken,
    ) {}

    public static function fromEnvironment(string $root): self
    {
        self::loadEnv($root);
        $driver = getenv('IAM_DB_DRIVER') ?: 'sqlite';
        $sqlite = getenv('IAM_DB_PATH') ?: $root.'/storage/iam.sqlite';
        $pdo = Database::connect($driver === 'mysql' ? 'mysql' : 'sqlite', $sqlite, [
            'host' => getenv('IAM_DB_HOST') ?: '127.0.0.1',
            'port' => getenv('IAM_DB_PORT') ?: '3306',
            'database' => getenv('IAM_DB_DATABASE') ?: 'legalcloud_iam',
            'username' => getenv('IAM_DB_USERNAME') ?: 'legalcloud',
            'password' => getenv('IAM_DB_PASSWORD') ?: '',
        ]);

        return new self(
            new IdentityService(
                $pdo,
                Vault::fromMaterial((string) getenv('IAM_APP_KEY')),
                (int) (getenv('IAM_TOKEN_TTL_DAYS') ?: 30),
            ),
            (string) (getenv('IAM_SERVICE_TOKEN') ?: ''),
        );
    }

    private static function loadEnv(string $root): void
    {
        $file = $root.DIRECTORY_SEPARATOR.'.env';
        if (! is_file($file)) {
            return;
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $separator = strpos($line, '=');
            if ($separator === false) {
                continue;
            }
            $name = trim(substr($line, 0, $separator));
            $value = trim(substr($line, $separator + 1));
            if ($name !== '' && getenv($name) === false) {
                putenv($name.'='.$value);
            }
        }
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>|null  $json
     * @return array{0: int, 1: array<string, mixed>|null}
     */
    public function handle(string $method, string $path, array $query, array $headers, ?array $json, string $ip = '127.0.0.1'): array
    {
        $method = strtoupper($method);
        $path = '/'.trim($path, '/');
        if ($path === '/') {
            $path = '/';
        }

        try {
            if ($method === 'GET' && $path === '/v1/salud') {
                return [200, ['status' => 'ok', 'service' => 'iam']];
            }
            if ($method === 'POST' && $path === '/v1/auth/registrar') {
                return [201, $this->identity->register($json ?? [])];
            }
            if ($method === 'POST' && ($path === '/v1/auth/iniciar-sesion' || $path === '/v1/auth/login')) {
                return [200, $this->identity->login((string) ($json['email'] ?? ''), (string) ($json['password'] ?? ''), $ip)];
            }
            if ($method === 'POST' && $path === '/v1/interno/inquilinos') {
                $this->assertService($headers);

                return [201, $this->identity->provision($json ?? [])];
            }
            if ($method === 'POST' && $path === '/v1/interno/identidad') {
                $this->assertService($headers);

                return [200, $this->identity->importIdentity(
                    is_array($json['organization'] ?? null) ? $json['organization'] : [],
                    is_array($json['users'] ?? null) ? $json['users'] : [],
                )];
            }

            $actor = $this->identity->authenticate($this->bearer($headers));

            if ($method === 'POST' && ($path === '/v1/auth/cerrar-sesion' || $path === '/v1/auth/logout')) {
                $this->identity->logout($this->bearer($headers));

                return [204, null];
            }
            if ($method === 'GET' && $path === '/v1/sesion') {
                return [200, $actor];
            }
            if ($method === 'GET' && $path === '/v1/usuarios') {
                return [200, ['data' => $this->identity->listUsers($actor, isset($query['role']) ? (string) $query['role'] : null)]];
            }
            if ($method === 'POST' && $path === '/v1/usuarios') {
                return [201, ['data' => $this->identity->createUser($actor, $json ?? [])]];
            }
            if ($method === 'GET' && preg_match('#^/v1/usuarios/([0-9a-fA-F-]{36})$#', $path, $matches)) {
                return [200, ['data' => $this->identity->showUser($actor, strtolower($matches[1]))]];
            }
            if ($method === 'PATCH' && preg_match('#^/v1/usuarios/([0-9a-fA-F-]{36})$#', $path, $matches)) {
                return [200, ['data' => $this->identity->updateUser($actor, strtolower($matches[1]), $json ?? [])]];
            }
            if ($method === 'POST' && preg_match('#^/v1/usuarios/([0-9a-fA-F-]{36})/suspender$#', $path, $matches)) {
                return [200, ['data' => $this->identity->changeStatus($actor, strtolower($matches[1]), 'suspended')]];
            }
            if ($method === 'POST' && preg_match('#^/v1/usuarios/([0-9a-fA-F-]{36})/reactivar$#', $path, $matches)) {
                return [200, ['data' => $this->identity->changeStatus($actor, strtolower($matches[1]), 'active')]];
            }
            if ($method === 'PUT' && preg_match('#^/v1/usuarios/([0-9a-fA-F-]{36})/roles$#', $path, $matches)) {
                $roles = $json['roles'] ?? null;

                return [200, ['data' => $this->identity->replaceRole($actor, strtolower($matches[1]), is_array($roles) ? $roles : [])]];
            }
            if ($method === 'DELETE' && preg_match('#^/v1/usuarios/([0-9a-fA-F-]{36})$#', $path, $matches)) {
                $this->identity->deleteUser($actor, strtolower($matches[1]));

                return [204, null];
            }
            if ($method === 'GET' && $path === '/v1/organizacion') {
                return [200, ['data' => $this->identity->organization($actor)]];
            }
            if ($method === 'PATCH' && $path === '/v1/organizacion') {
                return [200, ['data' => $this->identity->updateOrganization($actor, $json ?? [])]];
            }
            if ($method === 'GET' && $path === '/v1/roles') {
                return [200, ['data' => $this->identity->roles($actor)]];
            }
            if ($method === 'GET' && $path === '/v1/permisos') {
                return [200, ['data' => $this->identity->permissionCatalog($actor)]];
            }
            if ($method === 'GET' && preg_match('#^/v1/roles/([a-z_]+)$#', $path, $matches)) {
                return [200, ['data' => $this->identity->role($actor, $matches[1])]];
            }
            if ($method === 'PATCH' && preg_match('#^/v1/roles/([a-z_]+)$#', $path, $matches)) {
                return [200, ['data' => $this->identity->renameRole($actor, $matches[1], (string) ($json['label'] ?? ''))]];
            }
            if ($method === 'PUT' && preg_match('#^/v1/roles/([a-z_]+)/permisos$#', $path, $matches)) {
                $permissions = $json['permisos'] ?? null;

                return [200, ['data' => $this->identity->replacePermissions($actor, $matches[1], is_array($permissions) ? $permissions : [])]];
            }

            return [404, ['code' => 'not_found', 'message' => 'No existe esa ruta.']];
        } catch (IdentityException $exception) {
            return [$exception->status, ['code' => $exception->errorCode, 'message' => $exception->getMessage()]];
        }
    }

    /** @param  array<string, string>  $headers */
    private function bearer(array $headers): string
    {
        $header = $headers['authorization'] ?? $headers['Authorization'] ?? '';
        if (! str_starts_with($header, 'Bearer ')) {
            throw new IdentityException('unauthenticated', 'The supplied credentials are invalid.', 401);
        }

        return trim(substr($header, 7));
    }

    /** @param  array<string, string>  $headers */
    private function assertService(array $headers): void
    {
        $given = $headers['x-legalcloud-service-token'] ?? $headers['X-Legalcloud-Service-Token'] ?? '';
        if ($this->serviceToken === '' || $given === '' || ! hash_equals($this->serviceToken, $given)) {
            throw new IdentityException('unauthenticated', 'The supplied credentials are invalid.', 401);
        }
    }
}
