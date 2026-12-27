<?php

declare(strict_types=1);

namespace App\LabQuality;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabMachineCheck;
use App\Lab\LabResult;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Quality\QualityRules;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Repairs in the laboratory. It ends only when somebody else than the one who did it has looked at the proof. */
final readonly class FixDesk
{
    public const string UPDATE = 'lab-quality';

    public function __construct(private QualityRules $quality, private Updates $updates, private Messenger $messenger, private Looks $looks) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** Works in the laboratory, or looks after it. */
    public static function inLab(StaffMember $m): bool
    {
        return $m->may(Ability::TypeResults) || $m->may(Ability::ReleaseResults) || $m->may(Ability::KeepLab);
    }

    /** @param  ?string  $about  Number of the result, the check, the tube or the test */
    public function open(string $kind, ?string $about, string $title, string $for, string $due, string $key, Centre $centre, StaffMember $me): LabFix
    {
        $due < $this->today($centre) && throw new Refusal('Choose a day that has not passed.');
        $person = StaffMember::query()->where('status', 'active')->find($for);
        ($person === null || ! self::inLab($person)) && throw new Refusal('Choose somebody who works in the laboratory.');

        return DB::transaction(function () use ($kind, $about, $title, $person, $due, $key, $centre, $me): LabFix {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["lab-fixes:{$centre->id}"]);
            $first = LabFix::query()->where('key', $key)->first();

            if ($first !== null) {
                return $first;
            }

            $source = $this->source($kind, $about);

            foreach (array_intersect_key($source, ['result_id' => 0, 'check_id' => 0, 'sample_id' => 0]) as $column => $id) {
                LabFix::query()->where($column, $id)->where('step', '<>', 'closed')->exists() && throw new Refusal('Somebody works on this already. Look at the list.');
            }

            $fix = LabFix::create([...$source, 'number' => (int) LabFix::query()->max('number') + 1, 'kind' => $kind, 'title' => $title, 'for_id' => $person->id, 'due_on' => $due, 'made_by' => $me->id, 'key' => $key]);
            $this->line($fix, "{$person->name} takes care of it until ".Carbon::parse($due)->format('j M Y'), $me);
            $person->id === $me->id || $this->messenger->toStaff('task_given', ['centre' => $this->looks->of($centre)->messageName(), 'day' => Carbon::parse($due)->format('j F'), 'link' => route('centre.lab-quality.fix', $fix->id)], $person->phone);

            return $fix;
        });
    }

    /** Why it happened, and what we do so that it does not happen again. */
    public function plan(string $id, string $cause, string $why, string $what, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $cause, $why, $what, $me): void {
            $fix = $this->mine($id, ['open', 'doing'], $me);
            $fix->update(['cause' => $cause, 'why' => $why, 'what' => $what, 'step' => 'doing']);
            $this->line($fix, "Why: {$this->quality->causes()[$cause]}. {$why}", $me);
            $this->line($fix, "What we do: {$what}", $me);
        });
    }

    public function done(string $id, string $proof, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $proof, $me): void {
            $fix = $this->mine($id, ['doing'], $me);
            $fix->update(['proof' => $proof, 'step' => 'proof', 'done_at' => now(), 'done_by' => $me->id]);
            $this->line($fix, "Done. Proof: {$proof}", $me);
        });
    }

    /** Never the one who did it. */
    public function judge(string $id, bool $worked, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $worked, $words, $me): void {
            $fix = LabFix::query()->lockForUpdate()->findOrFail($id);
            $fix->step === 'proof' || throw new Refusal('There is no proof to look at now.');
            $fix->done_by === $me->id && throw new Refusal('You did it yourself. Somebody else has to look at the proof.');
            $fix->update($worked ? ['step' => 'closed', 'closed_at' => now(), 'closed_by' => $me->id] : ['step' => 'doing', 'proof' => null, 'done_at' => null, 'done_by' => null]);
            $this->line($fix, ($worked ? 'It worked, closed' : 'Not enough, it goes on').($words === '' ? '' : ": {$words}"), $me);
        });
    }

    /** Somebody else, or another day. */
    public function hand(string $id, string $for, string $due, Centre $centre, StaffMember $me): void
    {
        $due < $this->today($centre) && throw new Refusal('Choose a day that has not passed.');
        $person = StaffMember::query()->where('status', 'active')->find($for);
        ($person === null || ! self::inLab($person)) && throw new Refusal('Choose somebody who works in the laboratory.');
        DB::transaction(function () use ($id, $person, $due, $centre, $me): void {
            $fix = LabFix::query()->lockForUpdate()->findOrFail($id);
            $fix->step === 'closed' && throw new Refusal('This is closed already.');
            $other = $fix->for_id !== $person->id;
            $fix->update(['for_id' => $person->id, 'due_on' => $due]);
            $this->line($fix, "{$person->name} takes care of it until ".Carbon::parse($due)->format('j M Y'), $me);
            $other && $person->id !== $me->id && $this->messenger->toStaff('task_given', ['centre' => $this->looks->of($centre)->messageName(), 'day' => Carbon::parse($due)->format('j F'), 'link' => route('centre.lab-quality.fix', $fix->id)], $person->phone);
        });
    }

    /** @return array<string, string|int|null> */
    private function source(string $kind, ?string $about): array
    {
        if ($kind === 'other' || $about === null || $about === '') {
            return $kind === 'other' ? [] : throw new Refusal('Open it from the list, so that everybody sees what it is about.');
        }

        if ($kind === 'machine') {
            $check = LabMachineCheck::query()->where('ok', false)->findOrFail((int) $about);

            return ['check_id' => $check->id, 'machine_id' => $check->machine_id];
        }

        if ($kind === 'correction') {
            $result = LabResult::query()->whereNotNull('reason')->findOrFail($about);

            return ['result_id' => $result->id, 'test_id' => LabWork::query()->findOrFail($result->work_id)->test_id];
        }

        return $kind === 'sample' ? ['sample_id' => LabSample::query()->where('state', 'refused')->findOrFail($about)->id] : ['test_id' => LabTest::query()->findOrFail($about)->id];
    }

    /** @param  list<string>  $steps */
    private function mine(string $id, array $steps, StaffMember $me): LabFix
    {
        $fix = LabFix::query()->lockForUpdate()->findOrFail($id);
        $fix->for_id === $me->id || $me->may(Ability::KeepLab) || throw new Refusal('Somebody else takes care of this.');
        in_array($fix->step, $steps, true) || throw new Refusal('This step is over already. Look at the page again.');

        return $fix;
    }

    private function today(Centre $centre): string
    {
        return Country::of($centre->country)->today()->toDateString();
    }

    private function line(LabFix $fix, string $words, StaffMember $me): void
    {
        LabFixLine::create(['fix_id' => $fix->id, 'words' => $words, 'actor' => $me->name]);
    }
}
