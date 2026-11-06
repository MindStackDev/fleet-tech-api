<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case ADMIN = 'admin';
    case SUPERVISOR = 'supervisor';
    case OPERATOR = 'operator';
    case TECHNICIAN = 'technician';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'Administrador',
            self::SUPERVISOR => 'Supervisor de Operaciones',
            self::OPERATOR => 'Inspector de Patio',
            self::TECHNICIAN => 'Técnico Instalador / Mecánico',
        };
    }
}
