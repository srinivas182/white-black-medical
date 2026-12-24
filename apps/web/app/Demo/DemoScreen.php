<?php

declare(strict_types=1);

namespace App\Demo;

/** The clickable screens used to test the first journeys with patients and pilot staff. */
enum DemoScreen: string
{
    case Patient = 'patient';
    case Reception = 'reception';
    case Nurse = 'nurse';
    case Doctor = 'doctor';
    case Owner = 'owner';
    case Kit = 'kit';

    /** The Inertia page in resources/js/pages. */
    public function page(): string
    {
        return ucfirst($this->value);
    }
}
