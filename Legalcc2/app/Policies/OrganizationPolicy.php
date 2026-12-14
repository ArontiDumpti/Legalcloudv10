<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function view(User $user, Organization $organization): bool
    {
        return $user->organization_id === $organization->id;
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->organization_id === $organization->id
            && $user->allows('users.manage');
    }

    public function deactivate(User $user, Organization $organization): bool
    {
        return $this->update($user, $organization);
    }
}
