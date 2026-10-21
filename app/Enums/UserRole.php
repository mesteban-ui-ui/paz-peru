<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Equipo = 'equipo';
    case Miembro = 'miembro';

    /**
     * Valores permitidos, útil para validaciones (Rule::enum, in:...).
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }

    /**
     * Opciones para el frontend: valor => etiqueta legible.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Admin->value => 'Administrador',
            self::Equipo->value => 'Equipo',
            self::Miembro->value => 'Miembro',
        ];
    }
}
