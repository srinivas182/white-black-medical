<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\CodeChoice;
use App\Claims\CodeHints;
use App\Claims\CodeReturn;
use App\Claims\CodeTeacher;
use App\Country\Country;
use App\Notes\Note;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Help with codes, two months of it. Goes on top of DemoClaims. Every code, note and number is made up. */
final readonly class DemoCodes
{
    public function __construct(private Updates $updates, private CodeTeacher $teacher) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => CodeHints::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $this->teacher->teach('Dry cough, no fever', ['QX1.0'], 'Take the exact one. The short code for cough alone is sent back.', $owner);
        $this->teacher->teach('Broken wrist after a fall', ['SX1.0', 'WX1.0'], 'An injury needs a second code that says how it happened.', $owner);

        // The one that waits longest has a note that does not say left or right.
        $bheki = Claim::query()->where('state', 'open')->whereNull('confirmed_at')->oldest('day')->firstOrFail();
        Note::create(['patient_id' => $bheki->patient_id, 'written_by' => $owner->id, 'body' => ['reason' => 'Ear', 'think' => 'Pain in the ear. Maybe an infection'], 'closed' => false, 'about_day' => $bheki->day, 'key' => (string) str()->uuid()]);

        $other = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->id !== $owner->id && in_array('doctor-and-solo-gp', $m->roles, true));
        $claims = Claim::query()->where('state', 'closed')->oldest('created_at')->limit(43)->get();

        foreach ($claims as $i => $c) {
            $by = $i % 3 === 0 ? $other : $owner;
            $offered = $i % 6 === 5 ? 0 : 2 + $i % 3;
            $took = $offered > 0 && $i % 7 !== 3 ? 1 : 0;
            $this->line($c, $by, 'first', $offered, $took, 1 - $took, $offered > 0 && $i % 4 === 0 ? [['not_this', 'too_much', 'too_open'][$i % 3] => 1] : [], null, $c->created_at, $i % 5 === 0 ? ['cough', 'dry'] : ['pressu', 'blood']);

            if ($i % 9 === 4) {
                $this->line($c, $by, $i % 2 === 0 ? 'back' : 'asked', $offered, 1, 0, [], ['more_exact', 'cause', 'more_exact', 'wrong_illness', 'order'][intdiv($i, 9)], $c->created_at->copy()->addDays(3), []);
                $return = new CodeReturn(['claim_id' => $c->id, 'person_id' => $by->id, 'source' => $i % 2 === 0 ? 'back' : 'asked', 'made_by' => $owner->id]);
                $return->setAttribute('created_at', $c->created_at->copy()->addDays(2));
                $return->save();
            }
        }
    }

    /**
     * @param  array<string, int>  $refused
     * @param  list<string>  $words
     */
    private function line(Claim $c, StaffMember $by, string $kind, int $offered, int $taken, int $own, array $refused, ?string $why, Carbon $at, array $words): void
    {
        $code = in_array('cough', $words, true) ? ['code' => 'QX1.0', 'words' => 'Demo: cough, dry'] : ['code' => 'QX2.0', 'words' => 'Demo: high blood pressure'];
        $choice = new CodeChoice(['claim_id' => $c->id, 'person_id' => $by->id, 'kind' => $kind, 'about' => ['words' => $words, 'taken' => [$code], 'offered' => [], 'refused' => []], 'offered' => $offered, 'taken' => $taken, 'own' => $own, 'refused' => $refused, 'why' => $why]);
        $choice->setAttribute('created_at', $at);
        $choice->save();
    }
}
