<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class SalidaPolicy
{
    /**
     * Todos los autenticados pueden consultar las salidas.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Admin y equipo pueden crear salidas.
     */
    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Equipo], true);
    }

    /**
     * Admin y equipo pueden editar salidas.
     */
    public function update(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Equipo], true);
    }

    /**
     * Solo admin puede eliminar salidas.
     */
    public function delete(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    /**
     * Cambiar el estado de una salida es una accion exclusiva del admin.
     */
    public function cambiarEstado(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }
}
