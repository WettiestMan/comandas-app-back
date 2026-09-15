<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\User;

class AccountPolicy
{
    public function create(User $user): bool
    {
        return $user->hasPermission('cuentas.gestionar');
    }

    public function update(User $user, Account $account): bool
    {
        return $user->hasPermission('cuentas.gestionar');
    }

    public function charge(User $user, Account $account): bool
    {
        return $user->hasPermission('ventas.cobrar');
    }
}
