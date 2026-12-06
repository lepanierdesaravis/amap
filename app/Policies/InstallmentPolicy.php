<?php

namespace App\Policies;

use App\Enums\PaymentMethod;
use App\Models\Installment;
use App\Models\User;

/**
 * Pointage : le producteur pointe tous ses paiements. Son référent pointe les chèques et les règlements
 * sur place, mais pas les virements : ils arrivent sur le compte du producteur, lui seul peut les confirmer.
 * L'adhérent voit ses échéances sans les modifier. L'administrateur a tous les droits (Gate::before).
 */
class InstallmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isReferent() || $user->hasProducerSpace();
    }

    public function view(User $user, Installment $installment): bool
    {
        return $this->isProducerOf($user, $installment)
            || $installment->producer->referent_id === $user->id
            || $installment->user_id === $user->id;
    }

    public function update(User $user, Installment $installment): bool
    {
        return $this->isProducerOf($user, $installment)
            || ($installment->producer->referent_id === $user->id && $installment->payment_method !== PaymentMethod::Transfer);
    }

    private function isProducerOf(User $user, Installment $installment): bool
    {
        return $user->isProducer() && $installment->producer->user_id === $user->id;
    }
}
