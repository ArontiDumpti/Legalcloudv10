<?php

namespace App\Console\Commands;

use App\Domain\Identity\IamClient;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Console\Command;

class ImportIdentityToIam extends Command
{
    protected $signature = 'legalcloud:iam-import';

    protected $description = 'Copia organizaciones y usuarios al servicio de identidad, conservando sus ids';

    public function handle(IamClient $iam): int
    {
        if (! $iam->enabled()) {
            $this->error('Define IAM_BASE_URL y IAM_SERVICE_TOKEN antes de importar.');

            return self::FAILURE;
        }

        $organizations = Organization::query()->orderBy('created_at')->get();
        $imported = 0;
        foreach ($organizations as $organization) {
            $users = User::queryWithoutTenant()
                ->where('organization_id', $organization->id)
                ->get()
                ->map(function (User $user): ?array {
                    $passwordHash = (string) $user->password;
                    if (! str_starts_with($passwordHash, '$')) {
                        return null;
                    }

                    return [
                        'id' => $user->public_id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'passwordHash' => $passwordHash,
                        'role' => $user->role,
                        'status' => $user->status,
                    ];
                })
                ->filter()
                ->values()
                ->all();

            if ($users === []) {
                $this->warn('Sin usuarios para '.$organization->name.'.');

                continue;
            }

            $iam->importIdentity([
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'plan' => $organization->planKey(),
                'status' => $organization->status,
                'icon' => $organization->iconKey(),
                'rolePermissions' => $organization->role_permissions,
            ], $users);
            $imported++;
            $this->line($organization->name.' · '.count($users).' cuentas');
        }

        $this->info('Espacios copiados: '.$imported.'.');

        return self::SUCCESS;
    }
}
