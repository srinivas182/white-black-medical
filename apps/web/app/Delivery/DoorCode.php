<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\OrderReturn;
use App\Service\Loan;
use App\Service\ServiceJob;
use Illuminate\Support\Facades\DB;

/** Six numbers that only the centre sees. Who says them has the goods in the hand. */
final readonly class DoorCode
{
    public function __construct(private DeliveryRules $rules) {}

    public static function make(): string
    {
        return str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Runs before the work itself and stays written, so a wrong try counts also when the rest is refused.
     */
    public function isRight(Delivery|SetupJob|ServiceJob|Loan|OrderReturn $of, string $typed): bool
    {
        return DB::transaction(function () use ($of, $typed): bool {
            $of = $of->newQuery()->lockForUpdate()->findOrFail($of->id);

            if ($of->code_tries < $this->rules->number('codeTries') && $of->code !== null && hash_equals($of->code, $typed)) {
                return true;
            }

            $of->update(['code_tries' => $of->code_tries + 1]);

            return false;
        });
    }

    public function words(Delivery|SetupJob|ServiceJob|Loan|OrderReturn $of): string
    {
        return $of->refresh()->code_tries >= $this->rules->number('codeTries') ? 'Too many tries. Go on without the code, and take a photo. The centre says yes later.' : 'This is not the code. Ask again, or go on without it.';
    }
}
