<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** From "this is not right" to "it is repaired, and somebody has looked". The words of a finding are never changed. */
final readonly class FindingDesk
{
    public function __construct(private InspectionDesk $desk, private ActivityLog $log, private Messenger $messenger, private Looks $looks) {}

    /**
     * Null as person: the inspector writes it on the page.
     *
     * @param  array{subject: string, weight: string, words: string, due: string, key: string, for: ?string}  $said
     */
    public function add(string $inspectionId, array $said, Centre $centre, ?StaffMember $me): InspectionFinding
    {
        $finding = DB::transaction(function () use ($inspectionId, $said, $centre, $me): InspectionFinding {
            $i = Inspection::query()->lockForUpdate()->findOrFail($inspectionId);

            if (($first = InspectionFinding::query()->where('key', $said['key'])->first()) !== null) {
                return $first;
            }

            $said['due'] < $this->desk->today($centre) && throw new Refusal('Choose a day from today on.');
            $f = InspectionFinding::create(['inspection_id' => $i->id, 'key' => $said['key'], 'number' => (int) InspectionFinding::query()->where('inspection_id', $i->id)->max('number') + 1, 'subject' => $said['subject'], 'weight' => $said['weight'], 'words' => $said['words'], 'by_inspector' => $me === null, 'due_on' => $said['due'], 'for_id' => $said['for'] === null ? null : $this->person($said['for'])->id, 'state' => 'open']);
            $this->desk->line($i, "Finding {$f->number}", $me->name ?? $i->about['name'], $f->id);
            $this->log->centre($me, 'inspection.finding', ['number' => (string) $i->number], actor: "Inspector: {$i->about['name']}");

            return $f;
        });
        $finding->wasRecentlyCreated && $finding->for_id !== null && $this->tell($finding, $centre, $me);

        return $finding;
    }

    public function hand(string $id, string $for, string $due, Centre $centre, StaffMember $me): string
    {
        [$finding, $new] = DB::transaction(function () use ($id, $for, $due, $me): array {
            [$f, $i] = $this->at($id, ['open']);
            $person = $this->person($for);
            // A later day needs the inspector: the first one stays in the history.
            $due > $f->due_on && $f->by_inspector && $i->state === 'open' && throw new Refusal('The inspector has set this day. Ask on the page for a later one.');
            $new = $f->for_id !== $person->id;
            $f->update(['for_id' => $person->id, 'due_on' => $due]);
            $this->desk->line($i, "{$person->name} repairs it until ".Carbon::parse($due)->format('j F Y'), $me->name, $f->id);

            return [$f, $new];
        });
        $new && $this->tell($finding, $centre, $me);

        return $finding->inspection_id;
    }

    /** Whoever repairs it, or who looks after inspections, says what was done and where the proof is. */
    public function done(string $id, string $proof, bool $keeps, Centre $centre, StaffMember $me): string
    {
        return DB::transaction(function () use ($id, $proof, $keeps, $centre, $me): string {
            [$f, $i] = $this->at($id, ['open']);
            $keeps || $f->for_id === $me->id || abort(403);
            $f->update(['state' => 'done', 'proof' => $proof, 'done_by' => $me->id, 'done_on' => $this->desk->today($centre)]);
            $this->desk->line($i, "Repaired: {$proof}", $me->name, $f->id);

            return $i->id;
        });
    }

    /** The inspector on the page, or the centre from a letter of the office. Never the person who repaired it alone. */
    public function judge(string $id, bool $fine, string $words, ?StaffMember $me): string
    {
        return DB::transaction(function () use ($id, $fine, $words, $me): string {
            [$f, $i] = $this->at($id, ['done']);
            $me !== null && $me->id === $f->done_by && ! self::alone($me) && throw new Refusal('Somebody else has to look at it, not the person who repaired it.');
            $f->update($fine ? ['state' => 'closed', 'closed_at' => now(), 'closed_by_inspector' => $me === null] : ['state' => 'open', 'done_by' => null, 'done_on' => null]);
            $this->desk->line($i, ($fine ? 'It is fine' : 'Not yet').($words === '' ? '' : ": {$words}"), $me->name ?? $i->about['name'], $f->id);

            return $i->id;
        });
    }

    /** Nobody else here may say that a repair is fine. Then the same person has to, and the lines show it. */
    public static function alone(StaffMember $me): bool
    {
        return ! StaffMember::query()->where('status', 'active')->whereKeyNot($me->id)->get()->contains(fn (StaffMember $m): bool => $m->may(Ability::KeepInspections));
    }

    private function person(string $id): StaffMember
    {
        return StaffMember::query()->where('status', 'active')->find($id) ?? throw new Refusal('Choose somebody who works here now.');
    }

    private function tell(InspectionFinding $f, Centre $centre, ?StaffMember $me): void
    {
        $person = StaffMember::query()->findOrFail((string) $f->for_id);
        $person->id === $me?->id || $this->messenger->toStaff('finding_given', ['centre' => $this->looks->of($centre)->messageName(), 'day' => Carbon::parse($f->due_on)->format('j F Y'), 'link' => route('centre.inspections')], $person->phone);
    }

    /**
     * @param  list<string>  $states
     * @return array{InspectionFinding, Inspection}
     */
    private function at(string $id, array $states): array
    {
        $i = Inspection::query()->lockForUpdate()->findOrFail(InspectionFinding::query()->findOrFail($id)->inspection_id);
        $f = InspectionFinding::query()->lockForUpdate()->findOrFail($id);
        in_array($f->state, $states, true) || throw new Refusal('This finding is at another step now. Look at the page again.');

        return [$f, $i];
    }
}
