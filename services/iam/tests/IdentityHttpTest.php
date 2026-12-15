<?php

namespace Iam\Tests;

use Iam\Database;
use Iam\IdentityService;
use Iam\Kernel;
use Iam\Vault;
use PHPUnit\Framework\TestCase;

final class IdentityHttpTest extends TestCase
{
    private Kernel $kernel;

    protected function setUp(): void
    {
        $pdo = new \PDO('sqlite::memory:', null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        Database::migrate($pdo);
        $this->kernel = new Kernel(
            new IdentityService($pdo, Vault::fromMaterial('base64:'.base64_encode(random_bytes(32))), 30, 5, 4),
            'service-secret',
        );
    }

    public function test_public_registration_is_free_and_rejects_a_chosen_plan(): void
    {
        $created = $this->call('POST', '/v1/auth/registrar', [
            'organization' => 'Bufete Norte',
            'name' => 'Ana Admin',
            'email' => 'ana@bufete.test',
            'password' => 'clave-de-prueba-12',
        ]);

        $this->assertSame(201, $created['status']);
        $this->assertSame('free', $created['body']['organization']['plan']);
        $this->assertSame('administrator', $created['body']['user']['role']);
        $this->assertNotContains('documents.process', $created['body']['permissions']);
        $this->assertNotContains('search.use', $created['body']['permissions']);

        $rejected = $this->call('POST', '/v1/auth/registrar', [
            'organization' => 'Bufete Pro',
            'name' => 'Ana Admin',
            'email' => 'otra@bufete.test',
            'password' => 'clave-de-prueba-12',
            'plan' => 'pro',
        ]);
        $this->assertSame(422, $rejected['status']);
        $this->assertSame('prohibited_field', $rejected['body']['code']);
    }

    public function test_login_session_is_scoped_to_the_token_organization(): void
    {
        $this->call('POST', '/v1/auth/registrar', $this->signup('uno@bufete.test', 'Bufete Uno'));
        $login = $this->call('POST', '/v1/auth/iniciar-sesion', [
            'email' => 'uno@bufete.test',
            'password' => 'clave-de-prueba-12',
        ]);
        $this->assertSame(200, $login['status']);
        $token = $login['body']['accessToken'];
        $this->assertSame(64, strlen($token));

        $session = $this->call('GET', '/v1/sesion', null, $token);
        $this->assertSame($login['body']['organization']['id'], $session['body']['organization']['id']);
        $this->assertNotContains('assistant.use', $session['body']['permissions']);

        $other = $this->call('POST', '/v1/auth/registrar', $this->signup('dos@bufete.test', 'Bufete Dos'));
        $foreign = $this->call('GET', '/v1/usuarios/'.$other['body']['user']['id'], null, $token);
        $this->assertSame(404, $foreign['status']);

        $this->call('POST', '/v1/auth/cerrar-sesion', null, $token);
        $after = $this->call('GET', '/v1/sesion', null, $token);
        $this->assertSame(401, $after['status']);
    }

    public function test_free_plan_stops_at_three_seats_and_blocks_custom_roles(): void
    {
        $created = $this->call('POST', '/v1/auth/registrar', $this->signup('admin@bufete.test', 'Bufete Cupo'));
        $token = $this->call('POST', '/v1/auth/iniciar-sesion', [
            'email' => 'admin@bufete.test',
            'password' => 'clave-de-prueba-12',
        ])['body']['accessToken'];

        $this->assertSame(201, $this->call('POST', '/v1/usuarios', [
            'name' => 'Persona Dos',
            'email' => 'dos@bufete.test',
            'password' => 'clave-de-prueba-12',
            'role' => 'consultant',
        ], $token)['status']);
        $this->assertSame(201, $this->call('POST', '/v1/usuarios', [
            'name' => 'Persona Tres',
            'email' => 'tres@bufete.test',
            'password' => 'clave-de-prueba-12',
        ], $token)['status']);
        $limited = $this->call('POST', '/v1/usuarios', [
            'name' => 'Persona Cuatro',
            'email' => 'cuatro@bufete.test',
            'password' => 'clave-de-prueba-12',
        ], $token);
        $this->assertSame(422, $limited['status']);
        $this->assertSame('plan_user_limit', $limited['body']['code']);

        $roles = $this->call('PUT', '/v1/roles/consultant/permisos', ['permisos' => ['cases.read']], $token);
        $this->assertSame(422, $roles['status']);
        $this->assertSame('plan_custom_roles', $roles['body']['code']);
        $this->assertSame('free', $created['body']['organization']['plan']);
    }

    public function test_internal_provision_can_create_pro_and_import_keeps_ids(): void
    {
        $provision = $this->call('POST', '/v1/interno/inquilinos', [
            'organization' => 'Estudio Pro',
            'plan' => 'pro',
            'name' => 'Mario Pro',
            'email' => 'mario@estudio.test',
            'password' => 'clave-de-prueba-12',
        ], null, 'service-secret');
        $this->assertSame(201, $provision['status']);
        $this->assertSame('pro', $provision['body']['organization']['plan']);
        $this->assertContains('search.use', $provision['body']['permissions']);

        $withoutToken = $this->call('POST', '/v1/interno/inquilinos', [
            'organization' => 'Intruso',
            'plan' => 'enterprise',
            'name' => 'Intruso',
            'email' => 'intruso@estudio.test',
            'password' => 'clave-de-prueba-12',
        ]);
        $this->assertSame(401, $withoutToken['status']);

        $organizationId = '11111111-1111-4111-8111-111111111111';
        $userId = '22222222-2222-4222-8222-222222222222';
        $imported = $this->call('POST', '/v1/interno/identidad', [
            'organization' => [
                'id' => $organizationId,
                'name' => 'Importado',
                'slug' => 'importado',
                'plan' => 'enterprise',
                'status' => 'active',
                'icon' => 'balance',
            ],
            'users' => [[
                'id' => $userId,
                'name' => 'Rita Import',
                'email' => 'rita@import.test',
                'passwordHash' => password_hash('clave-de-prueba-12', PASSWORD_BCRYPT, ['cost' => 4]),
                'role' => 'administrator',
                'status' => 'active',
            ]],
        ], null, 'service-secret');
        $this->assertSame(200, $imported['status']);
        $this->assertSame($organizationId, $imported['body']['id']);

        $login = $this->call('POST', '/v1/auth/login', [
            'email' => 'rita@import.test',
            'password' => 'clave-de-prueba-12',
        ]);
        $this->assertSame(200, $login['status']);
        $this->assertSame($userId, $login['body']['user']['id']);
        $this->assertSame('enterprise', $login['body']['organization']['plan']);
        $this->assertContains('documents.process', $login['body']['permissions']);
    }

    /** @param  array<string, mixed>|null  $json */
    private function call(string $method, string $path, ?array $json = null, ?string $token = null, ?string $serviceToken = null): array
    {
        $headers = [];
        if ($token !== null) {
            $headers['authorization'] = 'Bearer '.$token;
        }
        if ($serviceToken !== null) {
            $headers['x-legalcloud-service-token'] = $serviceToken;
        }
        [$status, $body] = $this->kernel->handle($method, $path, [], $headers, $json);

        return ['status' => $status, 'body' => $body];
    }

    /** @return array<string, string> */
    private function signup(string $email, string $organization): array
    {
        return [
            'organization' => $organization,
            'name' => 'Admin',
            'email' => $email,
            'password' => 'clave-de-prueba-12',
        ];
    }
}
