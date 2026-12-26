<?php

declare(strict_types=1);

namespace App\Identity;

use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The sign-in of one phone. For work it also remembers when the second step was done.
 *
 * @property ?Carbon $second_step_at
 * @property ?string $app patient, care or delivery
 * @property ?string $app_version
 * @property bool $door_open The birth date was typed on this phone
 */
final class AppToken extends PersonalAccessToken
{
    public const int DAYS = 90;

    /** One shift. After that the second step is asked again. */
    private const int HOURS_FOR_WORK = 12;

    protected $table = 'personal_access_tokens';

    protected $casts = ['abilities' => 'json', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'second_step_at' => 'datetime', 'door_open' => 'boolean'];

    public function mayWork(): bool
    {
        return $this->second_step_at !== null && $this->second_step_at->gt(now()->subHours(self::HOURS_FOR_WORK));
    }

    public function passedSecondStep(): void
    {
        $this->forceFill(['second_step_at' => now()])->save();
    }
}
