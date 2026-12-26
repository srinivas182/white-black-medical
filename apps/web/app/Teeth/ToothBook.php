<?php

declare(strict_types=1);

namespace App\Teeth;

use App\Care\CareBook;
use App\Care\Treatment;
use App\Care\WhoSaidYes;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Patients\Patient;
use App\Prices\Money;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Refusal;
use App\Specialists\SpecialistBook;
use App\Specialists\SpecialistRules;
use Illuminate\Support\Facades\DB;

/**
 * The chart of teeth, and plans with a price. It writes down and compares. What a tooth needs, a dentist decides.
 *
 * @phpstan-type Now array{what: string, title: string, look: string, surfaces: list<string>, words: string, mark: string}
 * @phpstan-type ItemSaid array{step: int, tooth: ?int, surfaces: list<string>, job: string, words: string, service: ?string}
 */
final readonly class ToothBook
{
    public const string UPDATE = 'teeth';

    public function __construct(private SpecialistRules $rules, private SpecialistBook $book, private CareBook $care, private Looks $looks) {}

    /** @param  list<string>  $surfaces */
    public function mark(Patient $patient, int $tooth, string $what, array $surfaces, string $words, string $key, StaffMember $me): void
    {
        if (ToothMark::query()->where('key', $key)->exists()) {
            return;
        }

        $find = $this->rules->finds[$what] ?? throw new Refusal('Choose what you see.');
        SpecialistRules::isTooth($tooth) || throw new Refusal('There is no tooth with this number.');
        ($find['words'] ?? false) && $words === '' && throw new Refusal('Write down where it stands.');
        $now = $this->now($patient)[$tooth] ?? [];
        in_array('missing', array_column($now, 'what'), true) && ! in_array($what, ['missing', 'implant', 'bridge', 'denture'], true) && throw new Refusal("Tooth {$tooth} is missing in the chart. If that is wrong, take that line back first.");
        $surfaces = $find['surfaces'] ? $surfaces : [];
        array_any($now, fn (array $n): bool => $n['what'] === $what && $n['surfaces'] === $surfaces && $n['words'] === $words) && throw new Refusal('This stands in the chart already.');
        ToothMark::create(['patient_id' => $patient->id, 'about' => ['tooth' => $tooth, 'what' => $what, 'surfaces' => $surfaces, 'words' => $words, 'settles' => []], 'made_by' => $me->id, 'key' => $key]);
        $this->book->wrote('teeth', $patient, "Tooth {$tooth}: {$find['title']}".self::sides($surfaces), $me);
    }

    public function takeBack(Patient $patient, string $id, string $why, StaffMember $me): void
    {
        $mark = ToothMark::query()->whereIn('patient_id', CareBook::files($patient))->whereNull('undoes_id')->findOrFail($id);
        $mark->item_id !== null && throw new Refusal('This is work of a plan. Take it back in the plan.');
        $this->undo($mark, $why, $me);
        $this->book->wrote('teeth', $patient, "Tooth {$mark->about['tooth']}: taken back, {$this->rules->finds[$mark->about['what']]['title']}. {$why}", $me);
    }

    /**
     * What each tooth looks like now, from all lines in their order.
     *
     * @return array<int, list<Now>>
     */
    public function now(Patient $patient): array
    {
        $marks = ToothMark::query()->whereIn('patient_id', CareBook::files($patient))->orderBy('created_at')->orderBy('id')->get();
        $gone = $marks->pluck('undoes_id')->filter()->flip();
        $teeth = [];

        foreach ($marks as $m) {
            if ($m->undoes_id !== null || $gone->has($m->id)) {
                continue;
            }

            ['tooth' => $tooth, 'what' => $what, 'surfaces' => $sides, 'words' => $words, 'settles' => $settles] = $m->about;
            $find = $this->rules->finds[$what];
            // A filling on one side does not settle decay on another side.
            $stays = $what === 'missing' ? [] : array_filter($teeth[$tooth] ?? [], fn (array $n): bool => ! ($n['what'] === $what && array_diff($n['surfaces'], $sides) === []) && ! (in_array($n['what'], $settles, true) && ($sides === [] || array_diff($n['surfaces'], $sides) === [])));
            $teeth[$tooth] = [...array_values($stays), ['what' => $what, 'title' => $find['title'], 'look' => $find['look'], 'surfaces' => $sides, 'words' => $words, 'mark' => $m->id]];
        }

        return $teeth;
    }

    /**
     * A plan stays a draft until it is shown to the patient. Until then it can be changed freely.
     *
     * @param  array{title: string, other: string, risks: string}  $about
     * @param  list<ItemSaid>  $items
     */
    public function plan(Patient $patient, ?DentalPlan $plan, array $about, array $items, string $key, StaffMember $me): DentalPlan
    {
        $first = DentalPlan::query()->where('key', $key)->first();

        if ($plan === null && $first !== null) {
            return $first;
        }

        $items === [] && throw new Refusal('Put at least one thing in the plan.');
        $offered = Service::query()->where('offered', true)->whereIn('id', array_filter(array_column($items, 'service')))->pluck('id')->flip();

        foreach ($items as $i) {
            $job = $this->rules->jobs[$i['job']] ?? throw new Refusal('Choose what to do.');
            $i['tooth'] === null && ! ($job['mouth'] ?? false) && throw new Refusal("{$job['title']}: choose the tooth.");
            $i['tooth'] !== null && ! SpecialistRules::isTooth($i['tooth']) && throw new Refusal('There is no tooth with this number.');
            ($job['words'] ?? false) && $i['words'] === '' && throw new Refusal('Write down what you mean with something else.');
            $i['service'] !== null && ! $offered->has($i['service']) && throw new Refusal('A service in this plan is no longer offered.');
        }

        return DB::transaction(function () use ($patient, $plan, $about, $items, $key, $me): DentalPlan {
            $new = $plan === null;
            $plan = $plan === null ? DentalPlan::create(['patient_id' => $patient->id, 'about' => $about, 'made_by' => $me->id, 'key' => $key]) : $this->locked($plan, ['draft'], 'The patient has seen this plan. Take it back first, then change it.');
            $plan->update(['about' => $about]);
            // Nobody but the dentist has seen a draft, so its lines may go.
            DentalItem::query()->where('plan_id', $plan->id)->delete();

            foreach ($items as $n => $i) {
                $surfaces = $this->rules->jobs[$i['job']]['surfaces'] ? $i['surfaces'] : [];
                DentalItem::create(['patient_id' => $patient->id, 'plan_id' => $plan->id, 'step' => $i['step'], 'position' => $n, 'about' => ['tooth' => $i['tooth'], 'surfaces' => $surfaces, 'job' => $i['job'], 'words' => $i['words']], 'service_id' => $i['service']]);
            }

            $this->book->wrote('teeth', $patient, ($new ? 'New plan: ' : 'Plan changed: ').$about['title'], $me);

            return $plan;
        });
    }

    /** From now on the price stands still, whatever happens to the price list. */
    public function offer(DentalPlan $plan, int $expected, bool $inApp, Centre $centre, StaffMember $me): bool
    {
        $country = Country::of($centre->country);
        $patient = $plan->patient;
        $inApp && ! $this->book->sees($patient) && throw new Refusal('The file is not in the app of the patient. Show the plan at the desk, or connect the app first.');
        DB::transaction(function () use ($plan, $expected, $inApp, $country, $patient, $me): void {
            $now = $this->locked($plan, ['draft'], 'The patient has seen this plan already.');
            $total = 0;

            foreach ($this->prices($now, $patient, $country) as $id => $price) {
                $price ?? throw new Refusal('One thing in the plan has no price yet. Choose a service with a price for each, so the patient knows all of the cost.');
                $total += $price;
                DentalItem::query()->whereKey($id)->update(['price_cents' => $price]);
            }

            $total === $expected || throw new Refusal('A price has changed. The plan costs '.Money::text($total, $country->sign).' now. Look at it again.');
            $now->update(['state' => 'offered', 'total_cents' => $total, 'offered_on' => $country->today()->toDateString(), 'until' => $country->today()->addDays((int) $this->rules->teeth['offerDays'])->toDateString(), 'in_app' => $inApp, 'answer' => null, 'answered_at' => null]);
            $this->book->wrote('teeth', $patient, "Shown to the patient: {$now->about['title']}, ".Money::text($total, $country->sign), $me);
        });

        return $inApp && $this->book->tell($patient, 'plan_offer', ['centre' => $this->looks->of($centre)->name(), 'link' => route('me.treatment')]);
    }

    /** To change it. The patient sees it no longer. */
    public function withdraw(DentalPlan $plan, StaffMember $me): void
    {
        DB::transaction(function () use ($plan, $me): void {
            $now = $this->locked($plan, ['offered', 'no'], 'Only a plan without a yes can be taken back. Close this one and make a new one.');
            $now->update(['state' => 'draft', 'until' => null, 'offered_on' => null, 'total_cents' => 0, 'in_app' => false]);
            DentalItem::query()->where('plan_id', $now->id)->update(['price_cents' => null]);
            $this->book->wrote('teeth', $now->patient, "Taken back to change it: {$now->about['title']}", $me);
        });
    }

    /**
     * @param  array{by: string, who: string, way: string, because: string}  $answer
     * @param  ?StaffMember  $me  Null: the patient, in the app
     */
    public function answer(DentalPlan $plan, bool $yes, array $answer, int $seen, Country $country, ?StaffMember $me): void
    {
        $today = $country->today()->toDateString();
        $yes && WhoSaidYes::check($plan->patient, $answer, $today);
        DB::transaction(function () use ($plan, $yes, $answer, $seen, $country, $today, $me): void {
            $now = $this->locked($plan, ['offered'], 'This plan has an answer already, or was taken back.');
            $now->until < $today && throw new Refusal('The price of this plan has ended. Ask the dentist for a new one.');
            $now->total_cents === $seen || throw new Refusal('This is not the plan that you saw. Open it again.');
            $now->update(['state' => $yes ? 'yes' : 'no', 'answer' => $answer, 'answered_at' => now()]);
            $this->book->wrote('teeth', $now->patient, ($yes ? 'Yes to: ' : 'No to: ')."{$now->about['title']}, ".Money::text($now->total_cents, $country->sign).($answer['way'] === 'desk' ? ". At the desk, {$answer['who']}" : ''), $me);
        });
    }

    /** @return string What the person must know about the bill */
    public function done(DentalItem $item, ?int $typed, string $words, string $key, Country $country, StaffMember $me): string
    {
        return DB::transaction(function () use ($item, $typed, $words, $key, $country, $me): string {
            $plan = $this->locked($item->plan, ['yes'], 'The patient has not said yes to this plan. Ask first, and write the answer down.');
            $now = DentalItem::query()->lockForUpdate()->findOrFail($item->id);
            $now->state === 'open' || throw new Refusal('This is not open any more.');
            ['tooth' => $tooth, 'surfaces' => $sides, 'job' => $key2] = $now->about;
            $job = $this->rules->jobs[$key2];
            $tooth !== null && $typed !== $tooth && throw new Refusal("The number you typed is not the tooth in the plan. The plan says {$tooth}. Stop, look at the tooth and at the plan again.");
            $patient = $plan->patient;
            $has = array_column($tooth === null ? [] : ($this->now($patient)[$tooth] ?? []), 'what');
            in_array('missing', $has, true) && ! in_array($job['key'], ['implant', 'denture'], true) && throw new Refusal("Tooth {$tooth} is missing in the chart. One of the two is wrong. Look again.");
            $what = $job['title'].($tooth === null ? '' : ", tooth {$tooth}").self::sides($sides);
            $said = $this->care->treat($patient, $now->service_id, implode('. ', array_filter([$what, $now->about['words'], $words])), [], $key, $country, $me);
            $now->update(['state' => 'done', 'done_on' => $country->today()->toDateString(), 'done_by' => $me->id, 'why' => $words === '' ? null : $words, 'treatment_id' => Treatment::query()->where('key', $key)->valueOrFail('id')]);

            if ($tooth !== null && isset($job['makes'])) {
                ToothMark::create(['patient_id' => $patient->id, 'about' => ['tooth' => $tooth, 'what' => $job['makes'], 'surfaces' => $sides, 'words' => '', 'settles' => $job['settles'] ?? []], 'item_id' => $now->id, 'made_by' => $me->id, 'key' => (string) str()->uuid()]);
            }

            $this->book->wrote('teeth', $patient, "Done: {$what}", $me);

            return $said;
        });
    }

    public function back(DentalItem $item, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($item, $why, $me): void {
            $now = DentalItem::query()->with('plan')->lockForUpdate()->findOrFail($item->id);
            $now->state === 'done' && $now->treatment_id !== null || throw new Refusal('Only what is done can be taken back.');
            $now->plan->state === 'yes' || throw new Refusal('This plan is closed.');
            $this->care->undo($now->treatment_id, $now->plan->patient, $why, $me);
            $mark = ToothMark::query()->where('item_id', $now->id)->whereNull('undoes_id')->whereNotIn('id', ToothMark::query()->whereNotNull('undoes_id')->select('undoes_id'))->first();
            $mark === null || $this->undo($mark, $why, $me);
            $now->update(['state' => 'open', 'done_on' => null, 'done_by' => null, 'why' => null, 'treatment_id' => null]);
            $this->book->wrote('teeth', $now->plan->patient, 'Taken back: '.$this->rules->jobs[$now->about['job']]['title'].($now->about['tooth'] === null ? '' : ", tooth {$now->about['tooth']}").". {$why}", $me);
        });
    }

    public function drop(DentalItem $item, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($item, $why, $me): void {
            $plan = $this->locked($item->plan, ['yes'], 'This plan is not open.');
            $now = DentalItem::query()->lockForUpdate()->findOrFail($item->id);
            $now->state === 'open' || throw new Refusal('This is not open any more.');
            $now->update(['state' => 'dropped', 'why' => $why]);
            $this->book->wrote('teeth', $plan->patient, 'Left out: '.$this->rules->jobs[$now->about['job']]['title'].($now->about['tooth'] === null ? '' : ", tooth {$now->about['tooth']}").". {$why}", $me);
        });
    }

    public function end(DentalPlan $plan, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($plan, $why, $me): void {
            $now = $this->locked($plan, ['draft', 'offered', 'yes', 'no'], 'This plan is closed already.');
            $now->update(['state' => 'ended']);
            $this->book->wrote('teeth', $now->patient, "Closed: {$now->about['title']}. {$why}", $me);
        });
    }

    /** @return array<string, ?int> What each thing in the plan costs this patient today */
    public function prices(DentalPlan $plan, Patient $patient, Country $country): array
    {
        $list = PriceList::load();
        $today = $country->today()->toDateString();
        $prices = [];

        foreach ($plan->items()->get() as $i) {
            $prices[$i->id] = $i->service_id === null ? null : $list->on($today, $i->service_id, Payer::from($patient->payer), $plan->made_by);
        }

        return $prices;
    }

    /** @param  list<string>  $states */
    private function locked(DentalPlan $plan, array $states, string $words): DentalPlan
    {
        $now = DentalPlan::query()->with('patient')->lockForUpdate()->findOrFail($plan->id);

        return in_array($now->state, $states, true) ? $now : throw new Refusal($words);
    }

    private function undo(ToothMark $mark, string $why, StaffMember $me): void
    {
        ToothMark::query()->where('undoes_id', $mark->id)->exists() && throw new Refusal('This was taken back already.');
        ToothMark::create(['patient_id' => $mark->patient_id, 'about' => [...$mark->about, 'words' => $why], 'undoes_id' => $mark->id, 'made_by' => $me->id, 'key' => (string) str()->uuid()]);
    }

    /** @param  list<string>  $surfaces */
    private static function sides(array $surfaces): string
    {
        return $surfaces === [] ? '' : ' ('.implode(' ', $surfaces).')';
    }
}
