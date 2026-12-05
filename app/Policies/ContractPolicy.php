<?php

namespace App\Policies;

use App\Models\Contract;
use App\Models\User;

class ContractPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Confidential contracts are visible only to administrators, their owner and their creator. */
    public function view(User $user, Contract $contract): bool
    {
        return ! $contract->is_confidential
            || $user->isAdmin()
            || $contract->owner_id === $user->id
            || $contract->created_by === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->canEdit();
    }

    public function update(User $user, Contract $contract): bool
    {
        return $user->canEdit() && $this->view($user, $contract);
    }

    public function delete(User $user, Contract $contract): bool
    {
        return $user->isAdmin();
    }
}
