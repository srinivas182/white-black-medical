<?php

declare(strict_types=1);

namespace App\Repeats;

use App\Centres\Centre;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Refusal;
use App\Scripts\Prescription;
use Illuminate\Support\Facades\DB;

/** Once for each pack, some days before it is due, and once when something waits at the counter. Never with the name of a medicine. */
final readonly class RepeatReminders
{
    public function __construct(private RepeatRules $rules, private AskDesk $asks, private Messenger $messenger, private Looks $looks) {}

    /** @return int How many went out */
    public function centre(Centre $centre): int
    {
        return $this->asks->on($centre) ? $this->due($centre) + $this->wait($centre) : 0;
    }

    private function due(Centre $centre): int
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $until = $today->copy()->addDays($this->rules->number('remindDays'))->toDateString();
        $held = Parcel::query()->whereIn('state', Parcel::OPEN)->pluck('prescription_id')->flip();
        $sent = 0;

        foreach (Prescription::query()->with(['patient', 'given'])->whereNull('stopped_at')->where('ends_on', '>=', $today->toDateString())->whereHas('given')->lazyById(200) as $script) {
            $due = $held->has($script->id) ? null : RepeatReport::firstDue($script, $country);

            // Long over: somebody at the centre calls, that is no matter for a machine.
            if ($due === null || $due > $until || $due < $today->copy()->subDays($this->rules->number('remindDays'))->toDateString()) {
                continue;
            }

            if (DB::table('repeat_calls')->insertOrIgnore(['centre_id' => $centre->id, 'prescription_id' => $script->id, 'due_on' => $due, 'created_at' => now()]) === 1) {
                $sent += $this->tell(fn () => $this->messenger->toPatient('repeat_due', ['centre' => $this->looks->of($centre)->name(), 'link' => route('me.scripts')], $script->patient));
            }
        }

        return $sent;
    }

    private function wait(Centre $centre): int
    {
        $sent = 0;

        foreach (Parcel::query()->with('patient')->where('state', 'ready')->whereNull('nudged_at')->where('created_at', '<=', now()->subDays($this->rules->number('waitDays')))->lazyById(200) as $parcel) {
            if (Parcel::query()->whereKey($parcel->id)->where('state', 'ready')->whereNull('nudged_at')->update(['nudged_at' => now()]) === 1) {
                $sent += $this->tell(fn () => $this->messenger->toPatient('parcel_waits', ['centre' => $this->looks->of($centre)->name(), 'name' => $parcel->who['pharmacy'], 'code' => $parcel->code], $parcel->patient));
            }
        }

        return $sent;
    }

    /** @param  callable(): mixed  $send */
    private function tell(callable $send): int
    {
        try {
            $send();

            return 1;
        } catch (Refusal) {
            // No phone number, or no messages wanted.
            return 0;
        }
    }
}
