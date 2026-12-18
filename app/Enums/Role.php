<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Cs = 'cs';
    case Gudang = 'gudang';
    case OperatorIklan = 'operator_iklan';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Cs => 'CS',
            self::Gudang => 'Tim Gudang',
            self::OperatorIklan => 'Operator Iklan',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
