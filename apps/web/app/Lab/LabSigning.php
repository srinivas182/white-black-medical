<?php

declare(strict_types=1);

namespace App\Lab;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** What a pathologist does: several usual results together, a signature that comes later, and words for the doctor. */
final readonly class LabSigning
{
    public function __construct(private LabBench $bench, private Signatures $signatures, private SignReport $report, private LabRules $rules, private Messenger $messenger, private Looks $looks) {}

    /**
     * Each one is looked at again here, because the page can be old. What does not fit is left out and stays on the list.
     *
     * @param  list<array{id: string, seen: int}>  $rows
     * @return array{signed: int, left: int}
     */
    public function together(array $rows, Centre $centre, StaffMember $me): array
    {
        count($rows) > $this->rules->mostTogether && throw new Refusal("Sign at most {$this->rules->mostTogether} together, so that each one is really looked at.");
        $seen = array_column($rows, 'seen', 'id');
        $works = LabWork::query()->whereKey(array_keys($seen))->where('state', 'typed')->orderBy('id')->lockForUpdate()->get();
        $works->pluck('test_id')->unique()->count() > 1 && throw new Refusal('Sign one kind of test at a time.');
        $why = $this->report->why($works, $me);
        $group = (string) str()->uuid();
        $signed = 0;

        foreach ($works as $work) {
            if ($why[$work->id] !== []) {
                continue;
            }

            try {
                DB::transaction(fn () => $this->bench->release($work, [], (int) $seen[$work->id], $centre, $me, group: $group));
                $signed++;
            } catch (Refusal) {
                // Somebody was faster. It stays on the list with its new version.
            }
        }

        return ['signed' => $signed, 'left' => count($seen) - $signed];
    }

    /** It could not wait and is out already. Now the pathologist looks at it. */
    public function later(LabWork $work, string $words, int $seen, StaffMember $me): void
    {
        $now = $this->fresh($work, $seen);
        ($now->sign !== 'open' || $now->state !== 'out') && throw new Refusal('There is nothing to sign here any more.');
        LabResult::query()->findOrFail($now->released_id)->typed_by === $me->id && throw new Refusal('You typed this. Somebody else has to sign it.');
        // Words can change what the doctor does, so it has to be read again.
        $now->update(['sign' => 'done', ...($words === '' ? [] : ['seen_at' => null, 'seen_by' => null])]);
        $this->signatures->write($now, (string) $now->released_id, 'sign', $words, null, $me);
        $this->line($now, 'Signed by the pathologist, after it was out', $me->name);
    }

    /** More words for a result that is out. The old ones stay. */
    public function add(LabWork $work, string $words, int $seen, StaffMember $me): void
    {
        $now = $this->fresh($work, $seen);
        $now->state === 'out' || throw new Refusal('Words can be added to a result that is out. This one is being worked on.');
        $now->update(['seen_at' => null, 'seen_by' => null]);
        $this->signatures->write($now, (string) $now->released_id, 'more', $words, null, $me);
        $this->line($now, 'Words for the doctor were added', $me->name);
    }

    /** Nobody has confirmed it in time: every doctor who may act on it and every pathologist gets a message, once. */
    public function watch(Centre $centre): int
    {
        if (! $this->signatures->on($centre) || $centre->practice_of !== null) {
            return 0;
        }

        $late = LabWork::query()->where('call', 'open')->whereNull('raised_at')->where('released_at', '<=', now()->subMinutes($this->rules->callMinutes))->oldest('released_at')->limit(50)->lockForUpdate()->get();

        if ($late->isEmpty()) {
            return 0;
        }

        $people = StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->phone !== '' && ($m->may(Ability::ShowResults) || $m->may(Ability::SignResults)));
        $sent = 0;

        foreach ($late as $work) {
            $work->update(['raised_at' => now()]);
            // Whoever asked for it comes first. At most ten, so that everybody still takes such a message seriously.
            $told = $people->sortBy(fn (StaffMember $m): string => ($m->id === $work->ordered_by ? '0' : '1').$m->name)->take(10);

            foreach ($told as $m) {
                $this->messenger->toStaff('result_now', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route($m->may(Ability::ShowResults) ? 'centre.tests.result' : 'centre.bench.work', $work->id)], $m->phone);
                $sent++;
            }

            $this->line($work, "Nobody confirmed it for {$this->rules->callMinutes} minutes. ".($told->count() === 1 ? '1 person' : "{$told->count()} people").' got a message', 'The program');
        }

        return $sent;
    }

    private function fresh(LabWork $work, int $seen): LabWork
    {
        $now = LabWork::query()->lockForUpdate()->findOrFail($work->id);
        $now->released_id === null && throw new Refusal('There is no result yet.');

        return $now->version === $seen ? $now : throw new Refusal('Somebody has changed this result. Look at the new one first.');
    }

    private function line(LabWork $work, string $words, string $actor): void
    {
        LabResultLine::create(['work_id' => $work->id, 'words' => $words, 'actor' => $actor]);
    }
}
