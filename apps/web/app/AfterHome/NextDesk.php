<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Exchange\ExchangeRules;
use App\GoingHome\HomeDesk;
use App\GoingHome\HomePages;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Deaths;
use App\Patients\Patient;
use App\Refusal;
use App\Scripts\ScriptCode;
use App\Wards\Stay;
use App\Wards\WardBook;
use Illuminate\Support\Facades\DB;

/** The medical report for the next doctor. One yes counts for one report and one named doctor. */
final readonly class NextDesk
{
    public function __construct(private WardBook $book, private AfterRules $rules, private HomePages $pages, private ScriptCode $codes, private ExchangeRules $private, private ActivityLog $log, private Messenger $messenger, private Looks $looks) {}

    /** @param  array{parts: array<string, string>, asks: list<array{words: string, day: ?string}>, contact: array{name: string, phone: string}}  $body */
    public function write(string $stayId, array $body, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $body, $key, $me): void {
            $stay = $this->stay($stayId);

            if (NextReport::query()->where('key', $key)->exists()) {
                return;
            }

            NextReport::query()->where('stay_id', $stay->id)->whereNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            NextReport::create(['stay_id' => $stay->id, 'key' => $key, 'body' => $body, 'made_by' => $me->id]);
            $this->log->centre($me, 'next.written', [], patientId: $stay->patient_id);
        });
    }

    /** The medicines of this moment go into it. A yes to the old version does not count for the new one. */
    public function sign(string $id, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $centre, $me): void {
            $report = NextReport::query()->whereNull('off_at')->findOrFail($id);
            $report->signed_at === null || throw new Refusal('This is signed already.');
            $stay = $this->stay($report->stay_id);

            foreach (NextReport::query()->where('stay_id', $stay->id)->whereNotNull('signed_at')->whereNull('off_at')->get() as $old) {
                NextDoor::query()->where('report_id', $old->id)->whereNotIn('state', ['no', 'stopped'])->get()->each(fn (NextDoor $d) => $d->update(['state' => 'stopped', 'stopped_why' => 'newer']));
                $old->update(['off_by' => $me->id, 'off_at' => now()]);
            }

            $report->update(['medicines' => $this->pages->list($stay, $centre, Country::of($centre->country)), 'signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'next.signed', [], patientId: $stay->patient_id);
        });
    }

    /**
     * @param  array{name: string, practice: string, phone: string}  $who
     * @return bool Whether a message went to the patient
     */
    public function ask(string $reportId, array $who, string $key, Centre $centre, StaffMember $me): bool
    {
        $patient = $this->book->alone(function () use ($reportId, $who, $key, $me): ?Patient {
            $report = $this->live($reportId);
            $stay = $this->stay($report->stay_id);

            if (NextDoor::query()->where('key', $key)->exists()) {
                return null;
            }

            NextDoor::query()->where('report_id', $report->id)->whereIn('state', ['asked', 'yes', 'open'])->count() >= $this->rules->number('doors') && throw new Refusal('Three doctors stand there already. Stop one first.');
            NextDoor::create(['report_id' => $report->id, 'key' => $key, 'who' => $who, 'made_by' => $me->id]);
            $this->log->centre($me, 'next.asked', ['name' => $who['name']], patientId: $stay->patient_id);

            return Patient::query()->withoutGlobalScope('real')->findOrFail($stay->patient_id);
        });

        if ($patient === null || ! $this->pages->inApp([$patient->id])->has($patient->id)) {
            return false;
        }

        try {
            $this->messenger->toPatient('next_doctor', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me.gohome')], $patient);

            return true;
        } catch (Refusal) {
            return false;
        }
    }

    /** At the bed, at the phone, or in the app. The patient has read it, or somebody has read it aloud. */
    public function answer(string $doorId, bool $yes, string $by, string $how, ?StaffMember $me): NextDoor
    {
        return $this->book->alone(function () use ($doorId, $yes, $by, $how, $me): NextDoor {
            $door = NextDoor::query()->findOrFail($doorId);
            $report = $this->live($door->report_id);
            $stay = $this->stay($report->stay_id);
            $door->state === 'asked' || throw new Refusal('This is answered already.');
            $door->update(['state' => $yes ? 'yes' : 'no', 'answer' => ['by' => $by, 'how' => $how], 'answered_at' => now()]);
            $this->log->centre($me, $yes ? 'next.yes' : 'next.no', ['name' => $door->who['name']], actor: $by, patientId: $stay->patient_id);

            return $door;
        });
    }

    /** @return array{link: string, code: string} Shown once. We keep only prints of them */
    public function open(string $doorId, Centre $centre, StaffMember $me): array
    {
        return $this->book->alone(function () use ($doorId, $me): array {
            $door = NextDoor::query()->findOrFail($doorId);
            $stay = $this->stay($this->live($door->report_id)->stay_id);
            // Again after the first time: the old link and the old code are gone.
            in_array($door->state, ['yes', 'open'], true) || throw new Refusal($door->state === 'asked' ? 'The patient has not said yes yet.' : 'This doctor may not read it.');
            $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($stay->patient_id);
            $this->private->tooYoung($patient->birth_date) && throw new Refusal('For somebody from 12 to 17 years nothing goes out by a link: who may say yes has to be answered by a health lawyer. Give the paper by hand.');
            [$token, $code] = [bin2hex(random_bytes(20)), $this->codes->fresh()];
            $until = now()->addDays($this->rules->number('doorDays'));
            DB::table('next_door_links')->where('door_id', $door->id)->delete();
            $door->update(['state' => 'open', 'code_print' => self::codePrint($code), 'tries' => 0, 'opened_at' => $door->opened_at ?? now(), 'until' => $until]);
            DB::table('next_door_links')->insert(['fingerprint' => self::linkPrint($token), 'for_centre_id' => $door->centre_id, 'door_id' => $door->id, 'ends_at' => $until]);
            $this->log->centre($me, 'next.opened', ['name' => $door->who['name']], patientId: $stay->patient_id);

            return ['link' => route('next.enter', $token), 'code' => substr($code, 0, 5).'-'.substr($code, 5)];
        });
    }

    /** @param  'centre'|'patient'  $why */
    public function stop(string $doorId, string $why, string $by, ?StaffMember $me): NextDoor
    {
        return $this->book->alone(function () use ($doorId, $why, $by, $me): NextDoor {
            $door = NextDoor::query()->findOrFail($doorId);

            if (! in_array($door->state, ['no', 'stopped'], true)) {
                $door->update(['state' => 'stopped', 'stopped_why' => $why]);
                $this->log->centre($me, 'next.stopped', ['name' => $door->who['name']], actor: $by, patientId: Stay::query()->findOrFail(NextReport::query()->findOrFail($door->report_id)->stay_id)->patient_id);
            }

            return $door;
        });
    }

    public function reply(string $doorId, int $line, string $words, string $key, StaffMember $me): NextDoor
    {
        return $this->book->alone(function () use ($doorId, $line, $words, $key, $me): NextDoor {
            $door = NextDoor::query()->findOrFail($doorId);
            $of = NextLook::query()->where(['door_id' => $door->id, 'what' => 'asked'])->findOrFail($line);
            $there = NextLook::query()->where(['door_id' => $door->id, 'what' => 'answered'])->get()->first(fn (NextLook $l): bool => ($l->words['of'] ?? null) === $of->id);

            if ($there !== null) {
                return $there->key === $key ? $door : throw new Refusal('Somebody has answered this already.');
            }

            NextLook::create(['door_id' => $door->id, 'key' => $key, 'what' => 'answered', 'words' => ['of' => $of->id, 'words' => $words], 'by' => $me->name, 'staff_id' => $me->id]);

            return $door;
        });
    }

    /** Words about HIV, the mind, abuse, birth or addiction. A list can miss something, so a person looks too. */
    public function veryPrivate(NextReport $report): bool
    {
        $words = [...array_values($report->body['parts']), ...array_column($report->body['asks'], 'words')];

        foreach ($report->medicines['lines'] ?? [] as $l) {
            array_push($words, $l['name'], $l['for']);
        }

        return $this->private->staysHere(implode(' ', $words));
    }

    public static function codePrint(string $code): string
    {
        return hash_hmac('sha256', 'next-code:'.ScriptCode::plain($code), config()->string('app.key'));
    }

    public static function linkPrint(string $token): string
    {
        return hash_hmac('sha256', 'next-link:'.$token, config()->string('app.key'));
    }

    private function live(string $id): NextReport
    {
        return NextReport::query()->whereNotNull('signed_at')->whereNull('off_at')->find($id) ?? throw new Refusal('There is a newer report. Ask the patient about that one.');
    }

    private function stay(string $id): Stay
    {
        $stay = Stay::query()->findOrFail($id);
        HomeDesk::goes($stay) && ! Deaths::has($stay->patient_id) || throw new Refusal('This page is for somebody who goes home.');

        return $stay;
    }
}
