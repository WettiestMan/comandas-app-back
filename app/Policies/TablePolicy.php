<?php

namespace App\Policies;

use App\Models\Table;
use App\Models\User;

class TablePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('mesas.ver');
    }

    public function view(User $user, Table $table): bool
    {
        return $user->hasPermission('mesas.ver');
    }

    public function open(User $user, Table $table): bool
    {
        return $user->hasPermission('mesas.sesion');
    }

    public function close(User $user, Table $table): bool
    {
        return $user->hasPermission('mesas.sesion');
    }
}
