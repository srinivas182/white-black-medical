<?php

declare(strict_types=1);

namespace App\Matching;

use App\AfterCare\CareFirst;
use App\Centres\Centre;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Support\Carbon;

/** One friendly message before a day of a plan, and one after a missed day. No amount, and no word about a debt. Then a person calls. */
final readonly class PlanReminders
{
    public function __construct(private RemitDesk $desk, private PlanDesk $plans, private MatchRules $rules, private Messenger $messenger, private Looks $looks, private CareFirst $first) {}

    public function centre(Centre $centre): int
    {
        if (! $this->desk->on($centre)) {
            return 0;
        }

        $country = Country::of($centre->country);
        $soon = $country->today()->addDays($this->rules->plan['tellDays'])->toDateString();
        $all = PayPlan::query()->with(['days', 'bills'])->where('state', 'agreed')->orderBy('id')->get()->toBase();
        $stands = $this->plans->stand($all, $country);
        $sent = 0;

        foreach ($all as $p) {
            foreach ($p->days as $i => $d) {
                $state = $stands[$p->id]['days'][$i]['state'];
                [$column, $template] = match (true) {
                    $state === 'late' && $d->late_at === null => ['late_at', 'plan_missed'],
                    in_array($state, ['now', 'later'], true) && $d->due_on <= $soon && $d->told_at === null => ['told_at', 'plan_day'],
                    default => [null, ''],
                };

                if ($column === null) {
                    continue;
                }

                // Somebody in an emergency hears nothing about money. The next morning looks again.
                if ($this->first->waits($p->patient_id)) {
                    break;
                }

                // Written down first: better one message too few than the same one each morning.
                PayPlanDay::query()->whereKey($d->id)->update([$column => now()]);
                $patient = Patient::query()->find($p->patient_id);

                try {
                    $patient === null || $this->messenger->toPatient($template, ['centre' => $this->looks->of($centre)->messageName(), 'day' => Carbon::parse($d->due_on)->format('j F'), 'link' => route('me.money')], $patient);
                    $sent++;
                } catch (Refusal) {
                    // No phone, or no messages wanted. The day stands on the page of the desk.
                }

                break;
            }
        }

        return $sent;
    }
}
