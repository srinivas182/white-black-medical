<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A phone without internet keeps its steps and sends them later, sometimes twice. Each one counts once. */
final readonly class CrewSteps
{
    public function __construct(private DeliveryRules $rules) {}

    /**
     * Writes the step down. False: this very step was here already, so there is nothing to do.
     *
     * @param  array<string, scalar|null>  $said  Never a name, a code or a place
     */
    public function first(string $key, CrewMember $by, string $kind, string $about, Carbon $at, array $said = []): bool
    {
        if (DB::table('crew_steps')->insertOrIgnore(['key' => $key, 'crew_id' => $by->id, 'kind' => $kind, 'about' => $about, 'said' => json_encode((object) $said, JSON_THROW_ON_ERROR), 'happened_at' => $at, 'heard_at' => now()]) === 1) {
            return true;
        }

        $same = DB::table('crew_steps')->where(['key' => $key, 'crew_id' => $by->id, 'kind' => $kind, 'about' => $about])->exists();

        return $same ? false : throw new Refusal('This step belongs to something else. Open the page again.');
    }

    /** The clock of a phone can be wrong. Never in the future, never before it began, never too long ago. */
    public function time(?string $at, ?Carbon $notBefore = null): Carbon
    {
        $time = $at === null ? now() : Carbon::parse($at)->utc();
        $least = now()->subDays($this->rules->number('lateDays'));
        $notBefore !== null && $notBefore->gt($least) && $least = $notBefore->copy();

        return $time->gt(now()) ? now() : ($time->lt($least) ? $least : $time);
    }
}
