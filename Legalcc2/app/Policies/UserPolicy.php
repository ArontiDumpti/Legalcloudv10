<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->allows('users.manage');
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->allows('users.manage')
            && $actor->organization_id === $target->organization_id;
    }

    public function create(User $actor): bool
    {
        return $actor->allows('users.manage');
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->allows('users.manage')
            && $actor->organization_id === $target->organization_id;
    }

    public function delete(User $actor, User $target): bool
    {
        return $this->update($actor, $target) && ! $actor->is($target);
    }
}
