<?php

declare(strict_types=1);

namespace App\Messages;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;

/**
 * @property ?string $patient_id
 * @property ?string $own_text
 */
final class CentreMessage extends Message
{
    use BelongsToCentre;

    protected $table = 'messages';

    public function __construct(array $attributes = [])
    {
        $this->attributes['own_text'] = null;
        parent::__construct($attributes);
    }

    public function ownText(): ?string
    {
        return $this->own_text;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'phone' => LockedByCentre::class, 'values' => LockedByCentre::class];
    }
}
