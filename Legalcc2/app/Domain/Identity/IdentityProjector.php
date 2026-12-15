<?php

namespace App\Domain\Identity;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Copia en la base de la aplicación el inquilino y el usuario que IAM acaba de confirmar.
 * Los expedientes siguen apuntando a esos ids locales.
 */
final class IdentityProjector
{
    /** @param  array<string, mixed>  $session */
    public function fromSession(array $session): User
    {
        $organization = $this->organization(is_array($session['organization'] ?? null) ? $session['organization'] : []);
        $userPayload = is_array($session['user'] ?? null) ? $session['user'] : [];
        $userId = (string) ($userPayload['id'] ?? '');
        $user = User::queryWithoutTenant()->where('public_id', $userId)->first() ?? new User();

        if (! $user->exists) {
            $user->public_id = $userId;
            $user->organization_id = $organization->id;
            $user->password = Str::password(32);
        }

        $user->name = (string) ($userPayload['name'] ?? 'Usuario');
        $user->email = (string) ($userPayload['email'] ?? '');
        $user->role = (string) ($userPayload['role'] ?? 'consultant');
        $user->status = (string) ($userPayload['status'] ?? 'active');
        $user->save();

        return $user->setRelation('organization', $organization);
    }

    /** @param  array<string, mixed>  $payload */
    private function organization(array $payload): Organization
    {
        $id = (string) ($payload['id'] ?? '');
        $organization = Organization::query()->find($id) ?? new Organization();
        if (! $organization->exists) {
            $organization->id = $id;
        }

        $slug = Str::slug((string) ($payload['slug'] ?? $payload['name'] ?? 'espacio')) ?: 'espacio';
        if (Organization::query()->where('slug', $slug)->where('id', '!=', $id)->exists()) {
            $slug .= '-'.substr($id, 0, 8);
        }

        $plan = (string) ($payload['plan'] ?? 'free');
        if (! in_array($plan, Organization::PLANS, true)) {
            $plan = 'free';
        }
        $icon = (string) ($payload['icon'] ?? 'building');
        if (! in_array($icon, Organization::ICONS, true)) {
            $icon = 'building';
        }
        $status = (string) ($payload['status'] ?? 'active');
        if (! in_array($status, ['active', 'suspended'], true)) {
            $status = 'active';
        }

        $organization->forceFill([
            'name' => (string) ($payload['name'] ?? 'Espacio'),
            'slug' => $slug,
            'plan' => $plan,
            'icon' => $icon,
            'status' => $status,
        ])->save();

        return $organization->refresh();
    }
}
