<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class InventarioPolicy
{
    /**
     * Todos los autenticados pueden consultar el inventario.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Solo admin puede crear inventarios.
     */
    public function create(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    /**
     * Solo admin puede editar inventarios.
     */
    public function update(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    /**
     * Solo admin puede eliminar inventarios.
     */
    public function delete(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }
}
