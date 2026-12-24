<?php

declare(strict_types=1);

namespace App\Prices;

enum Payer: string
{
    case Cash = 'cash';
    case MedicalAid = 'medical_aid';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'cash price',
            self::MedicalAid => 'medical aid price',
        };
    }
}
