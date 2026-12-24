<?php

declare(strict_types=1);

namespace App\Bills;

/** How money reached the centre. We only write it down: it goes straight to the centre. */
enum PayWay: string
{
    case Cash = 'cash';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case MedicalAid = 'medical_aid';
    /** Written by the payment service only, never by hand. */
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash', self::Card => 'Card', self::BankTransfer => 'Bank transfer', self::MedicalAid => 'Medical aid', self::Online => 'Online',
        };
    }
}
