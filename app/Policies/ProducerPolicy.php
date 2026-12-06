<?php

namespace App\Policies;

use App\Models\Producer;
use App\Models\User;

/**
 * ADM-11 : l'administrateur crée les producteurs et les attribue à un ou plusieurs référents.
 * Seuls ces référents gèrent la fiche et la publient (ROL-10, ROL-17). L'administrateur a tous
 * les droits (Gate::before). Le producteur ne modifie pas sa fiche (Q-01).
 */
class ProducerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isReferent();
    }

    public function view(User $user, Producer $producer): bool
    {
        return $producer->isManagedBy($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Producer $producer): bool
    {
        return $producer->isManagedBy($user);
    }

    public function publish(User $user, Producer $producer): bool
    {
        return $producer->isManagedBy($user);
    }

    public function delete(User $user, Producer $producer): bool
    {
        return false;
    }
}
