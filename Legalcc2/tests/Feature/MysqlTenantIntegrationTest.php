<?php

namespace Tests\Feature;

use App\Domain\Identity\ApiTokenService;
use App\Domain\Tenancy\TenantContext;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PDO;
use Tests\TestCase;

/**
 * Optional real-MySQL integration for Paso 8/8.
 * Enable with LEGALCLOUD_MYSQL_INTEGRATION=1. Creates and drops a disposable schema.
 */
class MysqlTenantIntegrationTest extends TestCase
{
    private string $database = '';

    private bool $ready = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (env('LEGALCLOUD_MYSQL_INTEGRATION') !== true && env('LEGALCLOUD_MYSQL_INTEGRATION') !== '1') {
            $this->markTestSkipped('MySQL integration disabled (set LEGALCLOUD_MYSQL_INTEGRATION=1).');
        }

        $host = (string) env('DB_HOST', '127.0.0.1');
        $user = (string) env('DB_USERNAME', 'root');
        $pass = (string) env('DB_PASSWORD', '');
        $this->database = 'legalcloud_tenant_it_'.bin2hex(random_bytes(4));

        try {
            $pdo = new PDO("mysql:host={$host}", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('CREATE DATABASE `'.$this->database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (\Throwable $exception) {
            $this->markTestSkipped('MySQL unreachable: '.$exception->getMessage());
        }

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => $host,
            'database.connections.mysql.port' => (int) env('DB_PORT', 3306),
            'database.connections.mysql.database' => $this->database,
            'database.connections.mysql.username' => $user,
            'database.connections.mysql.password' => $pass,
        ]);
        DB::purge('mysql');
        DB::reconnect('mysql');
        $this->artisan('migrate', ['--force' => true]);
        app(TenantContext::class)->clear();
        $this->ready = true;
    }

    protected function tearDown(): void
    {
        if ($this->ready && $this->database !== '') {
            try {
                DB::disconnect('mysql');
                $host = (string) env('DB_HOST', '127.0.0.1');
                $user = (string) env('DB_USERNAME', 'root');
                $pass = (string) env('DB_PASSWORD', '');
                $pdo = new PDO("mysql:host={$host}", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $pdo->exec('DROP DATABASE IF EXISTS `'.$this->database.'`');
            } catch (\Throwable) {
                // Best-effort cleanup.
            }
        }

        parent::tearDown();
    }

    public function test_mysql_enforces_organization_isolation_on_cases_and_documents(): void
    {
        $orgA = Organization::query()->create([
            'name' => 'MySQL Org A',
            'slug' => 'mysql-org-a',
            'status' => 'active',
        ]);
        $orgB = Organization::query()->create([
            'name' => 'MySQL Org B',
            'slug' => 'mysql-org-b',
            'status' => 'active',
        ]);

        $userA = User::queryWithoutTenant()->create([
            'organization_id' => $orgA->id,
            'name' => 'Admin A',
            'email' => 'mysql-a@example.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'administrator',
            'status' => 'active',
        ]);
        User::queryWithoutTenant()->create([
            'organization_id' => $orgB->id,
            'name' => 'Admin B',
            'email' => 'mysql-b@example.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'administrator',
            'status' => 'active',
        ]);

        app(TenantContext::class)->runAs($orgA->id, function () use ($orgA, $orgB): void {
            LegalCase::query()->create([
                'organization_id' => $orgA->id,
                'reference' => 'EXP-MYSQL-A',
                'title' => 'Caso A',
                'status' => 'open',
            ]);
            // BelongsToTenant forces org A even if a foreign id is supplied.
            LegalCase::query()->create([
                'organization_id' => $orgB->id,
                'reference' => 'EXP-MYSQL-FORCED-A',
                'title' => 'Intento B',
                'status' => 'open',
            ]);
        });

        app(TenantContext::class)->runAs($orgB->id, function () use ($orgB): void {
            $case = LegalCase::query()->create([
                'organization_id' => $orgB->id,
                'reference' => 'EXP-MYSQL-B',
                'title' => 'Caso B',
                'status' => 'open',
            ]);
            Document::query()->create([
                'organization_id' => $orgB->id,
                'case_id' => $case->id,
                'title' => 'Doc B',
                'mime_type' => 'application/pdf',
                'size_bytes' => 8,
                'status' => 'indexed',
            ]);
        });

        app(TenantContext::class)->boot($orgA->id);
        $this->assertSame(2, LegalCase::query()->count());
        $this->assertSame(0, Document::query()->count());
        $this->assertSame(1, User::query()->count());

        $token = app(ApiTokenService::class)->issue($userA)['plainTextToken'];
        $this->withToken($token)->getJson('/api/v1/expedientes')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }
}
