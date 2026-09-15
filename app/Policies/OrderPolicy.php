<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;

class OrderPolicy
{
    public function create(User $user): bool
    {
        return $user->hasPermission('comandas.crear');
    }

    public function update(User $user, Order $order): bool
    {
        return $user->hasPermission('comandas.modificar') || $user->hasPermission('comandas.crear');
    }

    public function cancelItem(User $user, OrderItem $orderItem): bool
    {
        return $user->hasPermission('comandas.cancelar');
    }
}
