<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Scripts\ScriptCode;
use App\Start\PracticeGate;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Lets one named inspector in, after somebody here has seen the card and the letter. Only chosen lists, and files only one by one. */
final readonly class InspectionDesk
{
    public const string UPDATE = 'inspectors';

    public function __construct(private InspectionRules $rules, private Updates $updates, private PracticeGate $practice, private ActivityLog $log, private ScriptCode $codes, private FileCopy $copy) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && ! $this->practice->isHere();
    }

    /** @param  array{office: string, officeName: string, law: string, why: string, name: string, card: string, letter: string, letterOn: string, called: bool, subjects: list<string>, recordsFrom: string, recordsUntil: string, from: string, until: string}  $said */
    public function open(array $said, Centre $centre, StaffMember $me): Inspection
    {
        $today = $this->today($centre);
        $said['until'] < $today && throw new Refusal('The last day is over already.');
        Carbon::parse($said['from'])->diffInDays(Carbon::parse($said['until'])) > $this->rules->number('mostDays') && throw new Refusal("At most {$this->rules->number('mostDays')} days. You can let the same person in again.");
        Carbon::parse($said['recordsFrom'])->addMonthsNoOverflow($this->rules->number('periodMost'))->lt(Carbon::parse($said['recordsUntil'])) && throw new Refusal('Show at most 5 years at once.');
        $office = $this->rules->offices($centre->country)[$said['office']] ?? null;

        return DB::transaction(function () use ($said, $office, $centre, $me): Inspection {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["inspections:{$centre->id}"]);
            $i = Inspection::create([
                'number' => (int) Inspection::query()->max('number') + 1, 'office' => $said['office'], 'subjects' => $said['subjects'], 'records_from' => $said['recordsFrom'], 'records_until' => $said['recordsUntil'], 'from' => $said['from'], 'until' => $said['until'], 'called' => $said['called'], 'checked_by' => $me->id, 'checked_at' => now(), 'state' => 'open',
                'about' => ['office' => $office['title'] ?? $said['officeName'], 'law' => $office['law'] ?? $said['law'], 'why' => $said['why'], 'name' => $said['name'], 'card' => $said['card'], 'letter' => $said['letter'], 'letterOn' => $said['letterOn']],
            ]);
            $this->line($i, "Saw the card and the letter of {$said['name']}".($said['called'] ? ', and called the office' : ''), $me->name);
            $this->log->centre($me, 'inspection.open', ['number' => (string) $i->number, 'office' => $i->about['office']]);

            return $i;
        });
    }

    /**
     * A new link and a new code. The ones before stop.
     *
     * @return array{link: string, code: string} Shown once. We keep only prints of them
     */
    public function door(string $id, Centre $centre, StaffMember $me): array
    {
        return DB::transaction(function () use ($id, $centre, $me): array {
            $i = $this->working($id);
            $i->until < $this->today($centre) && throw new Refusal('The last day is over. Change the days first.');
            [$token, $code] = [bin2hex(random_bytes(20)), $this->codes->fresh()];
            DB::table('inspection_links')->where('inspection_id', $i->id)->delete();
            DB::table('inspection_links')->insert(['fingerprint' => self::linkPrint($token), 'for_centre_id' => $i->centre_id, 'inspection_id' => $i->id, 'ends_at' => $this->ends($i, $centre)]);
            $i->update(['code_print' => self::codePrint($code), 'tries' => 0, 'stopped_at' => null, 'stopped_why' => null]);
            $this->line($i, 'Opened the page for the inspector', $me->name);
            $this->log->centre($me, 'inspection.door', ['number' => (string) $i->number]);

            return ['link' => route('inspector.enter', $token), 'code' => substr($code, 0, 5).'-'.substr($code, 5)];
        });
    }

    public function stop(string $id, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $me): void {
            $i = Inspection::query()->lockForUpdate()->findOrFail($id);

            if ($i->code_print !== null && $i->stopped_at === null) {
                $i->update(['stopped_at' => now(), 'stopped_why' => 'centre']);
                $this->line($i, 'Closed the page of the inspector', $me->name);
                $this->log->centre($me, 'inspection.stop', ['number' => (string) $i->number]);
            }
        });
    }

    /**
     * Which lists, and until when. Who comes and why is never changed: that would be another inspection.
     *
     * @param  list<string>  $subjects
     */
    public function change(string $id, array $subjects, string $until, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $subjects, $until, $centre, $me): void {
            $i = $this->working($id);
            ($until < $this->today($centre) || Carbon::parse($i->from)->diffInDays(Carbon::parse($until)) > $this->rules->number('mostDays')) && throw new Refusal("Choose a day from today on, at most {$this->rules->number('mostDays')} days after the first one.");
            $i->update(['subjects' => $subjects, 'until' => $until]);
            DB::table('inspection_links')->where('inspection_id', $i->id)->update(['ends_at' => $this->ends($i, $centre)]);
            $this->line($i, 'May see until '.Carbon::parse($until)->format('j F Y').': '.(implode(', ', array_map(fn (string $s): string => mb_strtolower($this->rules->subjects[$s]['title']), $subjects)) ?: 'no list'), $me->name);
        });
    }

    /** The findings came in writing. For some offices the law gives days for an answer. */
    public function report(string $id, string $on, Centre $centre, StaffMember $me): void
    {
        $this->dated($id, 'report_on', $on, 'The findings came in writing', $centre, $me);
    }

    public function answered(string $id, string $on, Centre $centre, StaffMember $me): void
    {
        $this->dated($id, 'answered_on', $on, 'Sent the answer', $centre, $me);
    }

    /** Over. The page closes, and what is still open goes on. */
    public function close(string $id, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $me): void {
            $i = $this->working($id);
            InspectionAsk::query()->where('inspection_id', $i->id)->whereNull('answered_at')->exists() && throw new Refusal('The inspector still waits for an answer.');
            $i->update(['state' => 'closed', 'closed_at' => now(), ...($i->stopped_at === null ? ['stopped_at' => now(), 'stopped_why' => 'centre'] : [])]);
            $this->line($i, 'The visit is over', $me->name);
            $this->log->centre($me, 'inspection.close', ['number' => (string) $i->number]);
        });
    }

    /** @param  array{parts: list<string>, from: string, until: string, why: string, named: bool, quiet: ?string}  $said */
    public function want(string $id, string $patientId, array $said, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $patientId, $said, $me): void {
            $i = $this->working($id);
            $patient = Patient::query()->findOrFail($patientId);
            $said['from'] < $i->records_from && throw new Refusal('This is before the time that the inspection is about.');
            InspectionFile::query()->where('inspection_id', $i->id)->whereNot('state', 'off')->count() >= $this->rules->number('filesMost') && throw new Refusal("At most {$this->rules->number('filesMost')} files for one inspection. Ask the office to say which ones it needs.");
            InspectionFile::create(['inspection_id' => $i->id, 'patient_id' => $patient->id, 'number' => (int) InspectionFile::query()->where('inspection_id', $i->id)->max('number') + 1, ...$said, 'state' => 'wanted', 'asked_by' => $me->id]);
            $this->line($i, 'Asked for parts of one file', $me->name);
        });
    }

    /** @return array{who: string, entries: list<array{day: string, title: string, lines: list<string>}>, left: int} What would be shown. For who may read notes */
    public function preview(InspectionFile $f, Centre $centre): array
    {
        return $f->body ?? $this->copy->make(Patient::query()->withoutGlobalScope('real')->findOrFail($f->patient_id), $f->parts, $f->from, $f->until, $f->named, $f->number, $centre);
    }

    /** What was read is what is released: a note that came in between needs another look. */
    public function release(string $fileId, string $seen, bool $needed, Centre $centre, StaffMember $me): string
    {
        return $this->file($fileId, 'wanted', function (InspectionFile $f, Inspection $i) use ($seen, $needed, $centre, $me): void {
            $body = $this->preview($f, $centre);
            hash_equals(self::print($body), $seen) || throw new Refusal('Something new stands in the file. Read it again.');
            $body['entries'] === [] && throw new Refusal('There is nothing of this kind in these days.');
            $needed || ! $this->copy->tellsMuch($body) || throw new Refusal('Something very private stands in it. If the inspector cannot do the work without it, tick that it is needed.');
            $f->update(['state' => 'ready', 'body' => $body, 'done_by' => $me->id, 'done_at' => now()]);
            $this->line($i, "Released patient {$f->number}", $me->name);
            $this->log->centre($me, 'inspection.file', ['number' => (string) $i->number], patientId: $f->patient_id);
        });
    }

    public function refuse(string $fileId, StaffMember $me): string
    {
        return $this->file($fileId, 'wanted', function (InspectionFile $f, Inspection $i) use ($me): void {
            $f->update(['state' => 'no', 'done_by' => $me->id, 'done_at' => now()]);
            $this->line($i, "Did not release patient {$f->number}", $me->name);
        });
    }

    public function takeAway(string $fileId, StaffMember $me): string
    {
        return $this->file($fileId, null, function (InspectionFile $f, Inspection $i) use ($me): void {
            $f->update(['state' => 'off']);
            $this->line($i, "Took patient {$f->number} away", $me->name);
        });
    }

    public function answer(string $askId, string $words, StaffMember $me): string
    {
        return DB::transaction(function () use ($askId, $words, $me): string {
            $ask = InspectionAsk::query()->lockForUpdate()->findOrFail($askId);
            $ask->answered_at === null || throw new Refusal('Somebody has answered already.');
            $ask->update(['answer' => $words, 'answered_by' => $me->id, 'answered_at' => now()]);

            return $ask->inspection_id;
        });
    }

    public function line(Inspection $i, string $words, string $actor, ?string $finding = null): void
    {
        InspectionLine::create(['inspection_id' => $i->id, 'finding_id' => $finding, 'words' => $words, 'actor' => $actor]);
    }

    public function today(Centre $centre): string
    {
        return Country::of($centre->country)->today()->toDateString();
    }

    /** @param  array<string, mixed>  $body */
    public static function print(array $body): string
    {
        return hash('sha256', json_encode($body, JSON_THROW_ON_ERROR));
    }

    public static function codePrint(string $code): string
    {
        return hash_hmac('sha256', 'inspection-code:'.ScriptCode::plain($code), config()->string('app.key'));
    }

    public static function linkPrint(string $token): string
    {
        return hash_hmac('sha256', 'inspection-link:'.$token, config()->string('app.key'));
    }

    private function dated(string $id, string $field, string $on, string $words, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $field, $on, $words, $centre, $me): void {
            $i = Inspection::query()->lockForUpdate()->findOrFail($id);
            ($on > $this->today($centre) || $on < $i->from) && throw new Refusal('Choose a day between the visit and today.');
            $field === 'answered_on' && $i->report_on === null && throw new Refusal('First write down when the findings came.');
            $i->update([$field => $on]);
            $this->line($i, "{$words}, ".Carbon::parse($on)->format('j F Y'), $me->name);
        });
    }

    private function ends(Inspection $i, Centre $centre): Carbon
    {
        return Carbon::parse($i->until, Country::of($centre->country)->timezone)->addDay()->utc();
    }

    private function working(string $id): Inspection
    {
        $i = Inspection::query()->lockForUpdate()->findOrFail($id);

        return $i->state === 'open' ? $i : throw new Refusal('This inspection is over.');
    }

    /** @param  callable(InspectionFile, Inspection): void  $work */
    private function file(string $fileId, ?string $state, callable $work): string
    {
        return DB::transaction(function () use ($fileId, $state, $work): string {
            $i = $this->working(InspectionFile::query()->findOrFail($fileId)->inspection_id);
            $f = InspectionFile::query()->lockForUpdate()->findOrFail($fileId);
            $state === null || $f->state === $state || throw new Refusal('Somebody has decided already.');
            $work($f, $i);

            return $i->id;
        });
    }
}
