<?php

declare(strict_types=1);

namespace App\Lab;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Collecting\OutsideResults;
use App\FollowUps\ResultHands;
use App\LabTrial\LabTrialDesk;
use App\LabTrial\TrialState;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Validation\ValidationException;

/**
 * Results of the own laboratory. One person types, another one releases. What was typed is never changed.
 * A result that cannot wait stays open until somebody has read it back.
 */
final readonly class LabBench
{
    public const string UPDATE = 'lab-results';

    public function __construct(private ValueReader $reader, private MachineDesk $machines, private Messenger $messenger, private Looks $looks, private Updates $updates, private ActivityLog $log, private Signatures $signatures, private ResultHands $hands) {}

    /** A tube has come into our own laboratory. Each of its tests becomes one line of work. */
    public function arrived(LabSample $sample, Centre $centre): void
    {
        if (! $this->updates->has(self::UPDATE, $centre) || (! $sample->lab->own && ! app(OutsideResults::class)->on($centre))) {
            return;
        }

        $tests = LabTest::query()->where('lab_id', $sample->lab_id)->get();
        $order = $sample->order;

        foreach ($sample->tests as $i => $name) {
            $test = $tests->firstWhere('id', $sample->test_ids[$i] ?? null) ?? $tests->firstWhere('name', $name);

            if ($test === null) {
                continue;
            }

            $work = LabWork::query()->firstOrNew(['sample_id' => $sample->id, 'test_id' => $test->id]);

            // Refused by mistake, and then it was all right.
            if ($work->exists) {
                $work->state === 'off' && $work->update(['state' => 'todo']);

                continue;
            }

            $came = $sample->here_at ?? now();
            $work->fill(['patient_id' => $sample->patient_id, 'test' => $name, 'outside' => ! $sample->lab->own, 'machine_id' => $test->machine_id, 'ordered_by' => $order->ordered_by, 'urgent' => $order->urgent, 'careful' => $test->careful, 'came_at' => $came, 'due_at' => $test->ready_minutes === null ? null : $came->copy()->addMinutes($test->ready_minutes)])->save();
        }
    }

    /** The laboratory sees only now that the tube is no good. */
    public function gone(LabSample $sample): void
    {
        $works = LabWork::query()->where('sample_id', $sample->id)->lockForUpdate()->get();
        $works->contains(fn (LabWork $w): bool => $w->released_id !== null) && throw new Refusal('A result of this tube is out already. Correct the result, and say why.');
        $works->each(function (LabWork $w): void {
            $pilot = $w->state === 'pilot';
            $w->update(['state' => 'off']);
            $pilot && app(LabTrialDesk::class)->ours($w);
        });
    }

    /**
     * @param  array<string, mixed>  $typed
     * @param  string  $reason  Needed when a result is out already
     */
    public function type(LabWork $work, array $typed, string $words, string $reason, bool $sure, int $seen, StaffMember $me): LabWork
    {
        $now = $this->fresh($work, $seen);
        $now->state === 'off' && throw new Refusal('This tube was refused. It cannot be tested.');
        $now->state === 'typed' && $now->typed_by !== $me->id && throw new Refusal('A colleague has typed this already. Check it, or send it back.');
        $test = LabTest::query()->findOrFail($now->test_id);
        $parts = $test->parts ?? [];
        $parts === [] && throw new Refusal('Nobody has written down yet what a result of this test looks like.');
        $corrects = $now->released_id !== null;
        // Another system leads for this test: ours is only compared, and nobody outside the laboratory gets it.
        $pilot = ! $corrects && ! $now->outside && app(TrialState::class)->holds($test->id);
        $now->state === 'pilot' && ! $pilot && throw new Refusal('The other system has given this result. Here it is kept only to compare.');
        $now->state === 'pilot' && mb_strlen($reason) < 3 && throw ValidationException::withMessages(['reason' => 'Write why it is typed again.']);
        $corrects && mb_strlen($reason) < 3 && throw ValidationException::withMessages(['reason' => 'Write why it is corrected. The doctor reads it.']);
        $machine = $test->machine_id === null ? null : LabMachine::query()->findOrFail($test->machine_id);
        $machine !== null && $this->machines->state($machine, $this->machines->last($machine)) !== 'ready' && throw new Refusal("{$machine->name} has no good check now. Check the machine first.");
        $sample = LabSample::query()->findOrFail($now->sample_id);
        $values = $this->reader->read($parts, $typed, $this->person($now), $sample->taken_at ?? $now->came_at, $sure);
        $result = LabResult::create(['work_id' => $now->id, 'version' => $now->version + 1, 'values' => $values, 'words' => $words === '' ? null : $words, 'reason' => $corrects || $now->state === 'pilot' ? $reason : null, 'machine_id' => $machine?->id, 'typed_by' => $me->id]);
        $now->update(['state' => $pilot ? 'pilot' : 'typed', 'version' => $result->version, 'result_id' => $result->id, 'typed_by' => $me->id, 'typed_at' => now(), 'machine_id' => $machine?->id]);
        $pilot && app(LabTrialDesk::class)->ours($now);
        $this->line($now, "Typed, version {$result->version}".($pilot ? '. Only to compare, the other system leads' : '').($corrects ? ". Correction: {$reason}" : '').($sure ? '. A value that is hardly possible was looked at again' : ''), $me);

        return $now;
    }

    /** Is there nobody else today who may release? Then the same person types it a second time, without seeing the first. */
    public function isAlone(StaffMember $me): bool
    {
        return ! StaffMember::query()->where('status', 'active')->whereKeyNot($me->id)->get()->contains(fn (StaffMember $m): bool => $m->may(Ability::ReleaseResults));
    }

    /**
     * @param  array<string, mixed>  $again  Only from somebody who works alone
     * @param  string  $words  Of the person who signs, for the doctor
     * @param  bool  $now  The pathologist says that it cannot wait, whatever the limits say
     * @param  ?string  $group  Signed together with others
     */
    public function release(LabWork $work, array $again, int $seen, Centre $centre, StaffMember $me, string $words = '', bool $now = false, ?string $group = null): LabWork
    {
        $cannotWait = $now;
        $now = $this->fresh($work, $seen);
        $now->state === 'typed' || throw new Refusal('There is nothing to release. Look at the list again.');
        // It was changed after somebody signed, so the other system leads again.
        $now->released_id === null && ! $now->outside && app(TrialState::class)->holds($now->test_id) && throw new Refusal('This test was changed, so the other system leads again. Send it back, and it is typed only to compare.');
        $result = LabResult::query()->findOrFail($now->result_id);
        $twice = false;

        if ($result->typed_by === $me->id) {
            $this->isAlone($me) || throw new Refusal('You typed this. Somebody else has to compare it with the machine and release it.');
            $twice = true;

            foreach ($result->values as $v) {
                $said = str((string) ($again[$v['key']] ?? ''))->squish()->toString();
                ($v['kind'] === 'number' ? str_replace([',', ' '], ['.', ''], $said) : $said) === $v['value'] || throw ValidationException::withMessages(["values.{$v['key']}" => 'This is not what you typed the first time. Look at the machine, and send it back if the first one was wrong.']);
            }
        }

        $signing = $this->signatures->on($centre);
        $pathologist = $me->may(Ability::SignResults);
        $flag = $signing && $cannotWait && $pathologist ? 'call' : $result->flag();
        // Another laboratory has signed its report already.
        $needs = $signing && ! $now->outside && LabTest::query()->whereKey($now->test_id)->value('signer') === 'pathologist';
        // A life goes before a signature: what cannot wait goes out, and the pathologist signs as soon as possible.
        $needs && ! $pathologist && $flag !== 'call' && throw new Refusal('A pathologist signs this test. Only a result that cannot wait goes out before that.');
        $first = $now->released_id === null;
        $now->update(['state' => 'out', 'released_id' => $result->id, 'released_at' => now(), 'first_out_at' => $now->first_out_at ?? now(), 'flag' => $flag, 'call' => $flag === 'call' ? 'open' : '', 'called_at' => null, 'raised_at' => null, 'holder_id' => null, 'holder_at' => null, 'sign' => $needs ? ($pathologist ? 'done' : 'open') : '', 'doubt' => false, 'seen_at' => null, 'seen_by' => null]);
        $this->line($now, ($first ? 'Released' : 'The correction is released').", version {$result->version}".($twice ? '. Typed twice by the same person, because nobody else was there' : '').($group === null ? '' : '. Signed together with others').($needs && ! $pathologist ? '. It could not wait for the pathologist, who signs later' : '').($flag === 'call' && $result->flag() !== 'call' ? '. The pathologist says that it cannot wait' : ''), $me);
        $signing && $this->signatures->write($now, $result->id, 'sign', $words, $group, $me);
        $this->log->centre($me, 'lab.out', ['person' => $this->person($now)->name()], patientId: $now->patient_id);

        // It cannot wait: from now on it always stands with one person, by name.
        if ($flag === 'call' && $this->hands->on($centre)) {
            $this->hands->start($now, $centre);

            return $now;
        }

        // A result that cannot wait, and one that was wrong before. The words say nothing about whom or what.
        if ($flag === 'call' || ! $first) {
            $doctor = StaffMember::query()->whereKey($now->ordered_by)->where('status', 'active')->first();
            $doctor === null || $doctor->phone === '' || $doctor->id === $me->id || $this->messenger->toStaff('result_now', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.tests.result', $now->id)], $doctor->phone);
        }

        return $now;
    }

    /** It does not look right, or it does not fit what stands on the machine. */
    public function back(LabWork $work, string $why, int $seen, StaffMember $me): void
    {
        $now = $this->fresh($work, $seen);
        $now->state === 'typed' || throw new Refusal('There is nothing to send back. Look at the list again.');
        $now->update(['state' => 'todo']);
        $this->line($now, "Sent back: {$why}", $me);
    }

    /** @param  'phone'|'here'  $how */
    public function told(LabWork $work, string $who, string $how, bool $reached, bool $readBack, StaffMember $me): void
    {
        $now = LabWork::query()->lockForUpdate()->findOrFail($work->id);
        $now->call === 'open' || throw new Refusal('Nobody has to be called for this any more.');
        $reached && ! $readBack && throw ValidationException::withMessages(['read_back' => 'Let the person say patient and value back to you, then tick the box.']);
        $way = $how === 'here' ? 'in person' : 'by phone';
        $reached && $now->update(['call' => 'done', 'called_at' => now()]);
        $this->line($now, $reached ? "Told {$who} {$way}. Patient and value were read back" : "Not reached: {$who}", $me);
    }

    /** The doctor has read it, and says what happens now. */
    public function seen(LabWork $work, string $words, int $seen, StaffMember $me): void
    {
        $now = $this->fresh($work, $seen);
        $now->released_id === null && throw new Refusal('There is no result yet.');
        $now->update(['seen_at' => $now->seen_at ?? now(), 'seen_by' => $now->seen_by ?? $me->id, ...($now->call === 'open' ? ['call' => 'done', 'called_at' => now()] : [])]);
        $this->line($now, 'Read by the care team'.($words === '' ? '' : ". {$words}"), $me);
    }

    /** Only now the patient sees it, with words of the doctor beside the numbers. */
    public function show(LabWork $work, string $advice, bool $told, int $seen, StaffMember $me): void
    {
        $now = $this->fresh($work, $seen);
        $now->released_id === null && throw new Refusal('There is no result yet.');
        $now->state !== 'out' && throw new Refusal('This result is being corrected now. Wait for the new one.');
        $now->doubt && throw new Refusal('The machine failed its check after this result. The laboratory has to look at it first.');
        ($now->careful || $now->flag === 'call') && ! $told && throw ValidationException::withMessages(['told' => 'Tell the patient yourself first. Nobody should read this alone on a phone.']);
        mb_strlen($advice) < 3 && throw ValidationException::withMessages(['advice' => 'Write in simple words what it means and what to do.']);
        $now->update(['shown_id' => $now->released_id, 'shown_at' => now(), 'shown_by' => $me->id, 'advice' => $advice, 'seen_at' => $now->seen_at ?? now(), 'seen_by' => $now->seen_by ?? $me->id, ...($now->call === 'open' ? ['call' => 'done', 'called_at' => now()] : [])]);
        $this->line($now, 'Shown to the patient'.($told ? ', who has heard it in person' : ''), $me);
    }

    public function hide(LabWork $work, StaffMember $me): void
    {
        $now = LabWork::query()->lockForUpdate()->findOrFail($work->id);
        $now->shown_id === null && throw new Refusal('The patient does not see it.');
        $now->update(['shown_id' => null, 'shown_at' => null, 'shown_by' => null]);
        $this->line($now, 'Taken out of the app of the patient', $me);
    }

    /** After a machine failed: somebody has tested the tube again, or knows why the result is right. */
    public function sure(LabWork $work, string $why, StaffMember $me): void
    {
        $now = LabWork::query()->lockForUpdate()->findOrFail($work->id);
        $now->doubt || throw new Refusal('Somebody has looked at this already.');
        $now->update(['doubt' => false]);
        $this->line($now, "Looked at again, it stays: {$why}", $me);
    }

    /** The file of the patient, also when two files were joined later. */
    public function person(LabWork $work): Patient
    {
        $found = Patient::query()->withoutGlobalScope('real')->findOrFail($work->patient_id);

        return $found->merged_into === null ? $found : Patient::query()->withoutGlobalScope('real')->findOrFail($found->merged_into);
    }

    /** @param  int  $seen  The version on the page. Somebody else can have been faster */
    private function fresh(LabWork $work, int $seen): LabWork
    {
        $now = LabWork::query()->lockForUpdate()->findOrFail($work->id);

        return $now->version === $seen ? $now : throw new Refusal('Somebody has changed this result. Look at the new one first.');
    }

    private function line(LabWork $work, string $words, StaffMember $me): void
    {
        LabResultLine::create(['work_id' => $work->id, 'words' => $words, 'actor' => $me->name]);
    }
}
