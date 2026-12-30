<?php

declare(strict_types=1);

namespace App\Lab;

use App\Access\Ability;
use App\Activity\Activity;
use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FollowUps\FollowDesk;
use App\FollowUps\FollowRules;
use App\LocalLab\SameTests;
use App\Patients\Patient;
use App\Refusal;
use App\Scripts\ScriptCode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * Orders of tests and the way of each tube. A tube has no code, and so no label, before somebody asked the patient
 * for name and birth date. And nobody holds labels of two patients at the same time.
 */
final readonly class LabBook
{
    public const string UPDATE = 'laboratory';

    public function __construct(private LabRules $rules, private LabCode $codes, private LabBench $bench, private ActivityLog $log, private FollowDesk $follow, private FollowRules $followRules) {}

    /**
     * @param  array{tests: list<string>, reason: string, urgent: bool, in_app: bool, by: string, who: string, sure: bool, key: string, talked?: bool}  $said
     * @return LabOrder|list<string> Tests that need a second look first
     */
    public function order(Patient $patient, array $said, Centre $centre, StaffMember $me): LabOrder|array
    {
        $first = LabOrder::query()->where('key', $said['key'])->first();

        if ($first !== null) {
            $had = LabSample::query()->where('order_id', $first->id)->whereNull('replaces_id')->get(['id', 'centre_id', 'test_ids'])->flatMap(fn (LabSample $s): array => $s->test_ids ?? []);
            // The same tap twice is one order. Other tests with the old mark would get lost without a word.
            $had->isNotEmpty() && $had->diff($said['tests'])->merge(collect($said['tests'])->diff($had))->isNotEmpty() && throw new Refusal("This page has sent order {$first->number} already. Load it again, then order the other tests.");

            return $first;
        }

        $patient->unchecked && throw new Refusal('First check who this is. The label carries this name.');
        $tests = LabTest::query()->with('lab')->whereKey($said['tests'])->where('active', true)->orderBy('name')->get();
        $tests->count() === count(array_unique($said['tests'])) && $tests->every(fn (LabTest $t): bool => $t->lab->active) || throw new Refusal('One of these tests is not on the list any more. Look at the list again.');
        $outside = $tests->contains(fn (LabTest $t): bool => ! $t->lab->own);
        $outside && $said['by'] === '' && throw ValidationException::withMessages(['by' => 'Name and sample go to another company. Ask first, then choose who said yes.']);
        $said['by'] !== '' && $said['by'] !== 'patient' && mb_strlen($said['who']) < 2 && throw ValidationException::withMessages(['who' => 'Write the name of who said yes.']);
        $careful = $tests->where('careful', true);

        // An HIV test, for example: the talk before it cannot be left out, and its name is not for a phone that lies on a table.
        if ($careful->isNotEmpty()) {
            ($said['talked'] ?? false) || throw ValidationException::withMessages(['talked' => 'Talk with the patient alone first. Then tick that the patient said yes to this test.']);
            $said['in_app'] && throw ValidationException::withMessages(['in_app' => "Leave {$careful->pluck('name')->join(', ')} out of the app, or order it apart from the others."]);
        }

        $doubts = $said['sure'] ? [] : $this->again($patient, $tests, $centre);

        if ($doubts !== []) {
            return $doubts;
        }

        return DB::transaction(function () use ($patient, $said, $tests, $careful, $centre, $me): LabOrder {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["lab:{$centre->id}"]);
            $order = LabOrder::create([
                'number' => (int) LabOrder::query()->max('number') + 1, 'patient_id' => $patient->id, 'urgent' => $said['urgent'], 'in_app' => $said['in_app'], 'ordered_by' => $me->id, 'key' => $said['key'],
                'about' => ['reason' => $said['reason'], 'prepare' => array_values($tests->pluck('prepare')->filter()->unique()->all()), 'by' => $said['by'], 'who' => $said['who'], ...($careful->isEmpty() ? [] : ['talked' => $me->name])],
            ]);
            // Tests that fit into one tube share it. The shortest time counts.
            $tubes = $tests->groupBy(fn (LabTest $t): string => $t->alone ? $t->id : "{$t->lab_id}:{$t->tube}:{$t->keep}");

            foreach ($tubes as $together) {
                $one = $together->firstOrFail();
                $hours = $together->whereNotNull('hours')->min('hours');
                $sample = LabSample::create(['order_id' => $order->id, 'patient_id' => $patient->id, 'lab_id' => $one->lab_id, 'tests' => array_values($together->pluck('name')->all()), 'test_ids' => array_values($together->modelKeys()), 'tube' => $one->tube, 'keep' => $one->keep, 'hours' => $hours === null ? null : (int) $hours]);
                $this->wrote($sample, "Ordered, number {$order->number}".($said['urgent'] ? '. Urgent' : ''), $me->name);
            }

            $this->log->centre($me, 'lab.wrote', ['person' => $patient->name()], patientId: $patient->id);

            if ($this->follow->on($centre)) {
                $this->follow->ordered($patient, array_values($tests->modelKeys()), $order->number, $me);
                $this->paper($patient, $tests, $order, $centre, $me);
            }

            return $order;
        });
    }

    /**
     * Another laboratory sends its result by paper or e-mail, and our program does not see it. So somebody has to look for it.
     *
     * @param  Collection<int, LabTest>  $tests
     */
    private function paper(Patient $patient, Collection $tests, LabOrder $order, Centre $centre, StaffMember $me): void
    {
        $outside = $tests->filter(fn (LabTest $t): bool => ! $t->lab->own);

        if ($outside->isEmpty() || ! $me->may(Ability::FollowUp)) {
            return;
        }

        $what = $outside->contains('careful', true) ? 'a test with rules of its own' : $outside->pluck('name')->join(', ');
        $this->follow->give($patient, "Has the result come? Order {$order->number}, {$what}", $me->id, Country::of($centre->country)->today()->addDays($this->followRules->outsideDays)->toDateString(), Uuid::uuid5($order->id, 'paper')->toString(), $centre, $me, ['source' => 'order']);
    }

    /**
     * The same test a short time ago costs the patient blood and money. It can still be right.
     *
     * @param  Collection<int, LabTest>  $tests
     * @return list<string>
     */
    private function again(Patient $patient, Collection $tests, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $names = $tests->pluck('name')->all();
        // The same test at another laboratory, often under another name.
        $twins = app(SameTests::class)->twins(array_values($tests->pluck('id')->all()), $centre);
        $said = [];

        foreach (LabSample::query()->with(['order', 'lab'])->whereIn('patient_id', CareBook::files($patient))->whereIn('state', ['wait', 'label', 'taken', 'sent', 'here'])->where('created_at', '>', now()->subDays($this->rules->repeatDays))->latest()->get() as $s) {
            foreach (array_intersect($s->tests, $names) as $name) {
                $said[$name] ??= "{$name} was ordered on {$s->order->created_at->copy()->setTimezone($country->timezone)->format('j M')} already.";
            }

            foreach ($tests as $t) {
                $at = array_search(true, array_map(fn (string $id): bool => in_array($id, $twins[$t->id] ?? [], true), $s->test_ids ?? []), true);
                $at === false || $said[$t->name] ??= "{$t->name} was ordered on {$s->order->created_at->copy()->setTimezone($country->timezone)->format('j M')} already, as {$s->tests[$at]} at {$s->lab->name}.";
            }
        }

        return array_values($said);
    }

    /**
     * The person says name and birth date. Only then the tubes get a code. The page does not show the birth date before.
     *
     * @param  list<string>  $ids
     * @param  string  $way  How the person was known: said, paper or other. Empty: an old app does not say it
     * @return bool Does the birth date fit?
     */
    public function check(Patient $patient, string $born, array $ids, StaffMember $me, string $way = ''): bool
    {
        // One list of labels per person: two taps at the same moment wait for each other.
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["labels:{$me->id}"]);
        $files = CareBook::files($patient);
        $fresh = now()->subMinutes($this->rules->labelMinutes);
        $mine = LabSample::query()->with('patient')->where('state', 'label')->where('checked_by', $me->id)->whereNotIn('patient_id', $files)->where('checked_at', '>', $fresh)->first();
        $mine !== null && throw new Refusal("You still have labels of {$mine->patient->name()}. Finish there first, or throw those labels away. Two patients at once is how tubes get mixed up.");
        $samples = LabSample::query()->whereIn('patient_id', $files)->whereIn('state', ['wait', 'label'])->whereKey($ids)->lockForUpdate()->get();
        $samples->count() === count(array_unique($ids)) && $ids !== [] || throw new Refusal('Somebody has changed this list. Look at it again.');
        $other = $samples->first(fn (LabSample $s): bool => $s->state === 'label' && $s->checked_by !== $me->id && $s->checked_at?->gt($fresh));
        $other !== null && throw new Refusal('A colleague is taking these samples now.');

        if (! hash_equals($patient->birth_date, $born)) {
            $samples->each(fn (LabSample $s) => $this->wrote($s, 'The birth date did not fit. No label was made', $me->name));

            return false;
        }

        $said = $way === '' ? '' : ". {$this->rules->ways[$way]}";
        // We cannot see if somebody really asked. But who had the birth date on the screen a moment ago is written down.
        $open = Activity::query()->where('staff_member_id', $me->id)->whereIn('patient_id', $files)->where('created_at', '>', now()->subMinutes(10))->whereNot('action', 'like', 'lab.%')->exists() ? '. The file was open here a short time before' : '';

        foreach ($samples as $s) {
            $s->update(['check_way' => $way === '' ? null : $way, 'state' => 'label', 'checked_by' => $me->id, 'checked_at' => now(), ...$this->newCode($s)]);
            $this->wrote($s, "Name and birth date asked{$said}{$open}. Label {$s->code}", $me->name);
        }

        return true;
    }

    /** A label got wet, or fell down. The old one does not count any more. */
    public function relabel(LabSample $sample, StaffMember $me): LabSample
    {
        $now = $this->mine($sample, $me);
        $now->update($this->newCode($now));
        $this->wrote($now, 'New label '.$now->code.'. The old one does not count any more', $me->name);

        return $now;
    }

    /** Not today: the patient went away, or there is no vein. */
    public function putBack(Patient $patient, StaffMember $me): void
    {
        foreach (LabSample::query()->whereIn('patient_id', CareBook::files($patient))->where(['state' => 'label', 'checked_by' => $me->id])->lockForUpdate()->get() as $s) {
            $s->update(['state' => 'wait', 'code' => null, 'old_codes' => [...$s->old_codes, (string) $s->code], 'checked_by' => null, 'checked_at' => null]);
            $this->wrote($s, 'Not taken. The label does not count any more', $me->name);
        }
    }

    /**
     * The tube is full and carries its label. Scan it, or type its last four signs.
     *
     * @param  bool  $sticker  The tube carries a number of the laboratory in place of our label
     */
    public function take(LabSample $sample, string $typed, bool $sticker, StaffMember $me): LabSample
    {
        $said = ScriptCode::plain($typed);
        $seen = LabSample::query()->findOrFail($sample->id);

        // Sent twice, because the phone heard no answer.
        if ($seen->state === 'taken' && $seen->taken_by === $me->id && ($said === $seen->code || (! $sticker && $said === substr((string) $seen->code, -4)))) {
            return $seen;
        }

        $now = $this->mine($sample, $me);
        $code = $now->code;

        if ($sticker) {
            (strlen($said) < 5 || strlen($said) > 24) && throw ValidationException::withMessages(['code' => 'Scan the sticker of the laboratory, or type its whole number.']);
            $twin = LabSample::query()->where('code', $said)->orWhereJsonContains('old_codes', $said)->exists();
            $twin && throw ValidationException::withMessages(['code' => $said === $code ? 'This is our own label. Choose "Our label".' : 'This number is on another tube already. Take a new sticker.']);
            $code = $said;
        } elseif ($said !== $code && $said !== substr((string) $code, -4)) {
            throw ValidationException::withMessages(['code' => $this->wrongLabel($said, $now)]);
        }

        $at = now();
        $now->update(['state' => 'taken', 'code' => $code, 'sticker' => $sticker, 'taken_by' => $me->id, 'taken_at' => $at, 'due_at' => $now->hours === null ? null : $at->copy()->addHours($now->hours)]);
        $this->wrote($now, $sticker ? "Taken. Sticker of the laboratory {$code}" : 'Taken, the label on the tube was read', $me->name);

        return $now;
    }

    private function wrongLabel(string $said, LabSample $now): string
    {
        if (in_array($said, $now->old_codes, true) || in_array($said, array_map(fn (string $c): string => substr($c, -4), $now->old_codes), true)) {
            return 'This is an old label. Take it off, and stick the new one on.';
        }

        $other = strlen($said) === 4 ? null : LabSample::query()->where('code', $said)->first();

        return match (true) {
            $other === null => 'This is not the label of this tube. Scan the tube, or type the last four signs under the bars.',
            in_array($other->patient_id, CareBook::filesOf($now->patient_id), true) => 'This label belongs to another tube of this patient. Look at the colour.',
            default => 'Stop. This label belongs to another patient. Take it off.',
        };
    }

    /** A label counts for half an hour, and only for the person who asked the patient. */
    private function mine(LabSample $sample, StaffMember $me): LabSample
    {
        $now = LabSample::query()->with('patient')->lockForUpdate()->findOrFail($sample->id);
        $now->state === 'label' && $now->checked_by === $me->id && $now->checked_at?->gt(now()->subMinutes($this->rules->labelMinutes)) || throw new Refusal('Ask for name and birth date again. The label was open for too long, or a colleague has it.');

        return $now;
    }

    /** @return array{code: string, old_codes: list<string>} */
    private function newCode(LabSample $s): array
    {
        return ['code' => $this->codes->fresh(), 'old_codes' => $s->code === null ? $s->old_codes : [...$s->old_codes, $s->code]];
    }

    /** @param  list<string>  $ids */
    public function pack(array $ids, string $carrier, Carbon $expected, string $key, StaffMember $me): LabBag
    {
        $first = LabBag::query()->where('key', $key)->first();

        if ($first !== null) {
            return $first;
        }

        $samples = LabSample::query()->with('lab')->whereKey($ids)->lockForUpdate()->get();
        $one = $samples->first() ?? throw new Refusal('Choose at least one tube.');
        $samples->count() === count(array_unique($ids)) && $samples->every(fn (LabSample $s): bool => $s->state === 'taken') || throw new Refusal('One of these tubes is gone already. Look at the list again.');
        $samples->every(fn (LabSample $s): bool => $s->lab_id === $one->lab_id && $s->keep === $one->keep) || throw new Refusal('One bag goes to one laboratory, and is kept in one way. Make two bags.');
        $samples->contains(fn (LabSample $s): bool => $s->isLate($this->rules->waitDays)) && throw new Refusal('One tube is too old for this laboratory. It has to be taken again.');
        $expected->isPast() && throw ValidationException::withMessages(['expected' => 'This time is over.']);
        $due = $samples->whereNotNull('due_at')->min('due_at');
        $due instanceof Carbon && $expected->gt($due) && throw ValidationException::withMessages(['expected' => 'This is too late for one of the tubes. The laboratory needs it before the time on the list.']);
        $bag = LabBag::create(['lab_id' => $one->lab_id, 'keep' => $one->keep, 'code' => $this->codes->fresh(), 'carrier' => $carrier, 'sent_at' => now(), 'expected_at' => $expected, 'packed_by' => $me->id, 'key' => $key]);
        $one->lab->own || $this->codes->door($bag, $this->rules->doorDays);

        foreach ($samples as $s) {
            $s->update(['state' => 'sent', 'bag_id' => $bag->id]);
            $this->wrote($s, "Gone to {$one->lab->name} with {$carrier}", $me->name);
        }

        return $bag;
    }

    /**
     * What the laboratory says about one tube.
     *
     * @param  string  $to  here, refused or lost
     * @param  string  $words  Needed when somebody else tells it for the laboratory
     */
    public function answer(LabSample $sample, string $to, string $refusal, string $words, string $actor): LabSample
    {
        $now = LabSample::query()->with(['lab', 'patient'])->lockForUpdate()->findOrFail($sample->id);

        if ($now->state === $to) {
            return $now;
        }

        // A tube that was lost can turn up. One that the laboratory has can still turn out to be clotted.
        $may = ['here' => ['taken', 'sent', 'lost'], 'refused' => ['taken', 'sent', 'here', 'lost'], 'lost' => ['taken', 'sent']];
        in_array($now->state, $may[$to], true) || throw new Refusal('This tube is not on its way. Look at it again.');
        $now->state === 'lost' && $now->settled && throw new Refusal('This tube was taken again already. Throw the old one away as the laboratory does.');
        $to === 'refused' && ! isset($this->rules->refusals[$refusal]) && throw ValidationException::withMessages(['refusal' => 'Choose why.']);
        $to === 'refused' && $refusal === 'other' && mb_strlen($words) < 3 && throw ValidationException::withMessages(['words' => 'Write what is wrong with it.']);
        $to === 'refused' && $this->bench->gone($now);
        $late = $to === 'here' && $now->due_at?->isPast();
        $why = trim(($to === 'refused' && $refusal !== 'other' ? $this->rules->refusals[$refusal].'. ' : '').$words, ' .');
        $now->update(['state' => $to, 'refusal' => $to === 'refused' ? $refusal : null, 'problem' => $why === '' || $to === 'here' ? null : $why, 'here_at' => $to === 'here' ? now() : $now->here_at, 'ended_at' => $to === 'here' ? null : now()]);
        $this->wrote($now, match ($to) {
            'here' => 'The laboratory has it'.($late ? ', later than its handbook allows' : ''), 'refused' => 'Refused', default => 'Not found',
        }.($why === '' ? '' : ". {$why}"), $actor);
        $to === 'here' && $this->bench->arrived($now, Centre::query()->whereKey($now->getAttribute('centre_id'))->sole());
        $this->close($now->bag_id);

        return $now;
    }

    /**
     * All tubes of a bag at once. Whoever says so has to count them.
     *
     * @return int How many
     */
    public function allHere(LabBag $bag, int $counted, string $actor): int
    {
        $left = LabSample::query()->where(['bag_id' => $bag->id, 'state' => 'sent'])->get();
        $left->isEmpty() && throw new Refusal('Every tube of this bag has an answer already.');
        $left->count() === $counted || throw ValidationException::withMessages(['counted' => "You count {$counted}, and there should be {$left->count()}. Go through them one by one."]);
        $left->each(fn (LabSample $s) => $this->answer($s, 'here', '', '', $actor));

        return $left->count();
    }

    private function close(?string $bagId): void
    {
        $bagId === null || LabSample::query()->where(['bag_id' => $bagId, 'state' => 'sent'])->exists() || LabBag::query()->whereKey($bagId)->whereNull('here_at')->update(['here_at' => now()]);
    }

    /** The same tests in a new tube. The old one stays as it is. */
    public function takeAgain(LabSample $sample, StaffMember $me): LabSample
    {
        $now = $this->unsolved($sample);
        $new = LabSample::create([...$now->only(['order_id', 'patient_id', 'lab_id', 'tests', 'test_ids', 'tube', 'keep', 'hours']), 'replaces_id' => $now->id]);
        $now->update(['settled' => true]);
        $this->wrote($now, 'It is taken again', $me->name);
        $this->wrote($new, 'Has to be taken again. '.($now->state === 'lost' ? 'The first tube was not found' : 'The first tube was refused').($now->problem === null ? '' : ": {$now->problem}"), $me->name);

        return $new;
    }

    public function notNeeded(LabSample $sample, string $why, StaffMember $me): void
    {
        $now = LabSample::query()->lockForUpdate()->findOrFail($sample->id);

        if (in_array($now->state, ['wait', 'label'], true)) {
            $now->update(['state' => 'off', 'code' => null, 'old_codes' => $now->code === null ? $now->old_codes : [...$now->old_codes, $now->code], 'problem' => $why, 'ended_at' => now(), 'settled' => true]);
            $this->wrote($now, "Cancelled. {$why}", $me->name);

            return;
        }

        $this->unsolved($now)->update(['settled' => true]);
        $this->wrote($now, "Not taken again. {$why}", $me->name);
    }

    private function unsolved(LabSample $sample): LabSample
    {
        $now = LabSample::query()->lockForUpdate()->findOrFail($sample->id);
        in_array($now->state, ['refused', 'lost'], true) && ! $now->settled || throw new Refusal('Somebody has solved this already. Look at it again.');

        return $now;
    }

    private function wrote(LabSample $sample, string $words, string $actor): void
    {
        LabLine::create(['sample_id' => $sample->id, 'words' => $words, 'actor' => $actor]);
    }
}
