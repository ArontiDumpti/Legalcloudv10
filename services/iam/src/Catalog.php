<?php

namespace Iam;

/**
 * Planes y roles que el resto de servicios debe consultar, no redefinir.
 * La sesión devuelve los permisos ya recortados por el plan.
 */
final class Catalog
{
    /** @var array<string, array{storage_bytes: int|null, custom_roles: bool, seats: int|null, permissions: list<string>|string}> */
    public const PLANS = [
        'free' => [
            'storage_bytes' => 1073741824,
            'custom_roles' => false,
            'seats' => 3,
            'permissions' => [
                'users.manage',
                'cases.read',
                'cases.write',
                'documents.read',
                'documents.write',
                'categories.read',
                'categories.manage',
                'notifications.read',
            ],
        ],
        'pro' => [
            'storage_bytes' => 107374182400,
            'custom_roles' => true,
            'seats' => 10,
            'permissions' => '*',
        ],
        'enterprise' => [
            'storage_bytes' => null,
            'custom_roles' => true,
            'seats' => null,
            'permissions' => '*',
        ],
    ];

    /** @var list<string> */
    public const PERMISSIONS = [
        'users.manage',
        'cases.read',
        'cases.write',
        'documents.read',
        'documents.write',
        'documents.process',
        'categories.read',
        'categories.manage',
        'search.use',
        'assistant.use',
        'audit.read',
        'notifications.read',
    ];

    /** @var array<string, array{label: string, home: string, permissions: list<string>}> */
    public const ROLES = [
        'administrator' => [
            'label' => 'Administrador',
            'home' => '/dashboard',
            'permissions' => ['users.manage', 'cases.read', 'cases.write', 'documents.read', 'documents.write', 'documents.process', 'categories.read', 'categories.manage', 'search.use', 'assistant.use', 'audit.read', 'notifications.read'],
        ],
        'records_manager' => [
            'label' => 'Responsable documental',
            'home' => '/dashboard',
            'permissions' => ['cases.read', 'cases.write', 'documents.read', 'documents.write', 'documents.process', 'categories.read', 'search.use', 'assistant.use', 'audit.read', 'notifications.read'],
        ],
        'analyst' => [
            'label' => 'Especialista / analista',
            'home' => '/dashboard',
            'permissions' => ['cases.read', 'cases.write', 'documents.read', 'documents.write', 'documents.process', 'categories.read', 'search.use', 'assistant.use', 'notifications.read'],
        ],
        'consultant' => [
            'label' => 'Usuario consultor',
            'home' => '/dashboard',
            'permissions' => ['cases.read', 'documents.read', 'categories.read', 'search.use', 'assistant.use', 'notifications.read'],
        ],
    ];

    /** @var list<string> */
    public const ICONS = ['building', 'balance', 'shield', 'landmark', 'book', 'folder', 'users', 'seal'];

    public static function plan(string $plan): array
    {
        return self::PLANS[$plan] ?? self::PLANS['free'];
    }

    public static function grants(string $plan, string $permission): bool
    {
        $allowed = self::plan($plan)['permissions'];

        return $allowed === '*' || in_array($permission, $allowed, true);
    }

    public static function allowsCustomRoles(string $plan): bool
    {
        return (bool) self::plan($plan)['custom_roles'];
    }

    public static function seatLimit(string $plan): ?int
    {
        return self::plan($plan)['seats'];
    }

    /**
     * @param  array<string, mixed>|null  $overrides
     * @return list<string>
     */
    public static function effectivePermissions(string $plan, string $role, ?array $overrides): array
    {
        $defined = self::ROLES[$role]['permissions'] ?? [];
        $override = is_array($overrides[$role] ?? null) ? $overrides[$role] : null;
        $permissions = is_array($override['permissions'] ?? null) ? $override['permissions'] : $defined;

        return array_values(array_filter(
            $permissions,
            fn (string $permission): bool => self::grants($plan, $permission),
        ));
    }

    /**
     * @param  array<string, mixed>|null  $overrides
     * @return list<array{id: string, label: string, permissions: list<string>}>
     */
    public static function roles(?array $overrides): array
    {
        $roles = [];
        foreach (self::ROLES as $id => $role) {
            $override = is_array($overrides[$id] ?? null) ? $overrides[$id] : [];
            $roles[] = [
                'id' => $id,
                'label' => (string) ($override['label'] ?? $role['label']),
                'permissions' => array_values($override['permissions'] ?? $role['permissions']),
            ];
        }

        return $roles;
    }
}
