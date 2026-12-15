<?php

namespace Iam;

final class Database
{
    public static function connect(string $driver, string $sqlitePath, array $mysql): \PDO
    {
        if ($driver === 'mysql') {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $mysql['host'],
                (int) $mysql['port'],
                $mysql['database'],
            );
            $pdo = new \PDO($dsn, (string) $mysql['username'], (string) $mysql['password'], [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
        } else {
            if ($sqlitePath !== ':memory:') {
                $directory = dirname($sqlitePath);
                if (! is_dir($directory)) {
                    mkdir($directory, 0700, true);
                }
            }
            $pdo = new \PDO('sqlite:'.$sqlitePath, null, null, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON');
        }

        self::migrate($pdo);

        return $pdo;
    }

    public static function migrate(\PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS organizations (
    id TEXT PRIMARY KEY,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    status TEXT NOT NULL,
    plan TEXT NOT NULL,
    icon TEXT NOT NULL,
    role_permissions TEXT,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
)
SQL);
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS users (
    id TEXT PRIMARY KEY,
    organization_id TEXT NOT NULL,
    name_ciphertext TEXT NOT NULL,
    email_ciphertext TEXT NOT NULL,
    email_hash TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL,
    status TEXT NOT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    FOREIGN KEY (organization_id) REFERENCES organizations(id)
)
SQL);
        self::index($pdo, 'users_organization_id_index', 'CREATE INDEX users_organization_id_index ON users (organization_id)');
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS access_tokens (
    id TEXT PRIMARY KEY,
    user_id TEXT NOT NULL,
    name TEXT NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    last_used_at TEXT,
    created_at TEXT NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id)
)
SQL);
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS login_attempts (
    id TEXT PRIMARY KEY,
    email_hash TEXT NOT NULL,
    ip TEXT NOT NULL,
    attempted_at TEXT NOT NULL
)
SQL);
        self::index($pdo, 'login_attempts_lookup', 'CREATE INDEX login_attempts_lookup ON login_attempts (email_hash, ip, attempted_at)');
    }

    private static function index(\PDO $pdo, string $name, string $sql): void
    {
        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec('CREATE INDEX IF NOT EXISTS '.$name.' ON '.substr($sql, strpos($sql, ' ON ') + 4));

            return;
        }

        $statement = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND index_name = ?');
        $statement->execute([$name]);
        if ((int) $statement->fetchColumn() === 0) {
            $pdo->exec($sql);
        }
    }
}
