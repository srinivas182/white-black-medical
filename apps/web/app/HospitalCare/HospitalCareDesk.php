<?php

declare(strict_types=1);

namespace App\HospitalCare;

use App\Access\HqAbility;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** HQ beside a hospital in its first weeks. Everything here is written by HQ, and nothing is changed later. */
final readonly class HospitalCareDesk
{
    public function __construct(private CareRules $rules, private ActivityLog $log) {}

    /** One named person. Null: the first weeks are over. */
    public function care(string $centre, ?string $who, HqMember $me): void
    {
        $of = $this->hospital($centre);
        $who === null || $this->mayHelp($who) || throw ValidationException::withMessages(['who' => 'Choose somebody who answers hospitals.']);
        DB::transaction(function () use ($of, $who, $me): void {
            $this->alone($of->id);
            $now = DB::table('hospital_cares')->where('for_centre_id', $of->id)->orderByDesc('id')->value('hq_member_id');

            if ($now === $who) {
                return;
            }

            DB::table('hospital_cares')->insert(['for_centre_id' => $of->id, 'hq_member_id' => $who, 'by' => $me->name, 'created_at' => now()]);
            $this->log->hq($me, 'hospital-care.who', ['centre' => $of->name]);
        });
    }

    /** @param  array{words: string, next: ?string, promises: list<array{words: string, who: string, due: string}>, key: string}  $said */
    public function talk(string $centre, array $said, HqMember $me): void
    {
        $of = $this->hospital($centre);
        $today = Country::of($of->country)->today()->toDateString();
        $errors = array_filter(['next' => $said['next'] !== null && $said['next'] < $today ? 'Choose today or a day to come.' : null]);

        foreach ($said['promises'] as $i => $p) {
            $p['due'] < $today && $errors["promises.{$i}.due"] = 'Choose today or a day to come.';
        }

        $errors === [] || throw ValidationException::withMessages($errors);
        DB::transaction(function () use ($of, $said, $me): void {
            // The same tap twice is one talk.
            if (DB::table('hospital_talks')->insertOrIgnore(['id' => $said['key'], 'for_centre_id' => $of->id, 'words' => $said['words'], 'next_on' => $said['next'], 'by' => $me->name, 'made_by' => $me->id, 'created_at' => now()]) === 0) {
                return;
            }

            foreach ($said['promises'] as $p) {
                DB::table('hospital_promises')->insert(['id' => (string) str()->uuid(), 'talk_id' => $said['key'], 'for_centre_id' => $of->id, 'words' => $p['words'], 'who' => $p['who'], 'due_on' => $p['due'], 'created_at' => now()]);
            }

            $this->log->hq($me, 'hospital-care.talk', ['centre' => $of->name]);
        });
    }

    public function done(string $promise, ?string $words, HqMember $me): void
    {
        DB::table('hospital_promises')->where('id', $promise)->exists() || abort(404);
        DB::table('hospital_promises')->where('id', $promise)->whereNull('done_at')->update(['done_at' => now(), 'done_by' => $me->name, 'done_words' => $words]) === 1 || throw new Refusal('Somebody has ticked this already.');
    }

    /** @param  list<int>  $days  1 is Monday */
    public function time(array $days, int $from, int $until, string $who, HqMember $me): void
    {
        $this->mayHelp($who) || throw ValidationException::withMessages(['who' => 'Choose somebody who answers hospitals.']);
        $from !== $until || throw ValidationException::withMessages(['until' => 'Choose another end.']);
        DB::transaction(function () use ($days, $from, $until, $who, $me): void {
            $this->alone('support-times');
            DB::table('support_times')->whereNull('off_at')->count() + 2 * count($days) <= $this->rules->number('mostTimes') || throw new Refusal('This plan is full. Take something out first.');

            foreach ($days as $day) {
                // Over midnight: two lines, so that every hour stands on its own day.
                foreach ($from < $until ? [[$day, $from, $until]] : [[$day, $from, 1440], [$day % 7 + 1, 0, $until]] as [$d, $a, $b]) {
                    $a === $b || DB::table('support_times')->insert(['id' => (string) str()->uuid(), 'weekday' => $d, 'from_minute' => $a, 'until_minute' => $b, 'hq_member_id' => $who, 'by' => $me->name, 'created_at' => now()]);
                }
            }

            $this->log->hq($me, 'hospital-care.time', []);
        });
    }

    public function timeOff(string $id, HqMember $me): void
    {
        DB::table('support_times')->where('id', $id)->exists() || abort(404);
        DB::table('support_times')->where('id', $id)->whereNull('off_at')->update(['off_at' => now()]) === 0 || $this->log->hq($me, 'hospital-care.time', []);
    }

    private function mayHelp(string $id): bool
    {
        return HqMember::query()->find($id)?->may(HqAbility::HandleHelp) === true;
    }

    private function hospital(string $id): Centre
    {
        return Centre::query()->whereNull('practice_of')->findOrFail($id);
    }

    private function alone(string $what): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["hospital-care:{$what}"]);
    }
}
