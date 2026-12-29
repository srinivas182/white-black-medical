<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The ward calls a doctor, and somebody answers. The program never says who is in danger, and how fast somebody has to come: that is a rule of the hospital.
 * It is not the emergency call of the hospital, and every page says so.
 */
final readonly class CallDesk
{
    /** Nobody has to do anything any more. */
    public const array ENDED = ['said', 'here', 'off'];

    public function __construct(private ActivityLog $log, private Messenger $messenger, private Looks $looks, private WardGate $gate) {}

    public static function rule(): ?WardCallRule
    {
        return WardCallRule::query()->orderByDesc('id')->first();
    }

    /** @param  array{now: int, soon: int, today: int}  $minutes */
    public function write(array $minutes, string $name, string $phone, string $words, StaffMember $me): void
    {
        $minutes['now'] <= $minutes['soon'] && $minutes['soon'] <= $minutes['today'] || throw ValidationException::withMessages(['minutes.soon' => 'What is needed now cannot take longer than what is needed soon or today.']);
        WardCallRule::create(['minutes' => $minutes, 'next_name' => $name, 'next_phone' => $phone, 'words' => $words, 'made_by' => $me->id]);
        $this->log->centre($me, 'round.rule', ['why' => $words]);
    }

    /** @param  array{doctor: string, urgency: string, what: string, now: ?string, ask: string, key: string}  $said */
    public function ask(string $id, array $said, Centre $centre, StaffMember $me): WardCall
    {
        return DB::transaction(function () use ($id, $said, $centre, $me): WardCall {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["wardcall:{$said['key']}"]);
            // Tapped twice.
            $known = WardCall::query()->where('key', $said['key'])->first();

            if ($known !== null) {
                return $known;
            }

            $stay = RoundDesk::open($id);
            $doctor = $this->doctor($said['doctor'], $me);
            $minutes = self::rule()?->minutes[$said['urgency']] ?? null;
            $call = WardCall::create(['stay_id' => $stay->id, 'patient_id' => $stay->patient_id, 'urgency' => $said['urgency'], 'what' => $said['what'], 'now' => $said['now'], 'ask' => $said['ask'], 'made_by' => $me->id, 'doctor_id' => $doctor->id, 'limit_at' => $minutes === null ? null : now()->addMinutes((int) $minutes), 'key' => $said['key']]);
            $this->line($call, 'asked', null, $doctor->id, $me);
            // What can wait for the round stands on the page. A message would only be noise.
            $said['urgency'] === 'today' || $this->tell('ward_call', $doctor->phone, $call, $centre);
            $this->log->centre($me, 'round.called', ['person' => $this->name($call), 'doctor' => $doctor->name], patientId: $call->patient_id);

            return $call;
        });
    }

    /** @param  'coming'|'said'|'pass'|'here'|'off'  $step */
    public function step(string $id, string $step, ?string $words, ?string $to, Centre $centre, StaffMember $me): WardCall
    {
        return DB::transaction(function () use ($id, $step, $words, $to, $centre, $me): WardCall {
            $call = WardCall::query()->lockForUpdate()->findOrFail($id);
            $this->sees($call, $centre, $me) || abort(404);
            in_array($call->state, self::ENDED, true) && throw new Refusal('This call is finished. Is something new? Then call again.');
            in_array($step, ['coming', 'said', 'pass'], true) && ! $me->may(Ability::RoundWards) && throw new Refusal('A doctor has to answer this.');
            in_array($step, ['said', 'off'], true) && $words === null && throw ValidationException::withMessages(['words' => $step === 'said' ? 'Write what the ward has to do.' : 'Write why nobody is needed any more.']);

            if ($step === 'pass') {
                $next = $this->doctor((string) $to, null);
                $next->id === $call->doctor_id && throw new Refusal("It stands with {$next->name} already.");
                // The time runs on: for the patient it is one call.
                $call->update(['doctor_id' => $next->id, 'state' => 'open']);
                $this->line($call, 'pass', $words, $next->id, $me);
                $call->urgency === 'today' || $this->tell('ward_call', $next->phone, $call, $centre);
                $this->log->centre($me, 'round.passed', ['person' => $this->name($call), 'doctor' => $next->name], patientId: $call->patient_id);

                return $call;
            }

            $step === 'coming' && $call->state === 'coming' && $call->doctor_id === $me->id && throw new Refusal('You have said it already.');
            $call->update(['state' => $step, ...(in_array($step, ['coming', 'said'], true) ? ['doctor_id' => $me->id] : []), ...($call->answered_at === null && $step !== 'off' ? ['answered_at' => now(), 'answered_by' => $me->id] : [])]);
            $this->line($call, $step, $words, null, $me);
            $this->log->centre($me, "round.{$step}", ['person' => $this->name($call)], patientId: $call->patient_id);

            return $call;
        });
    }

    /** With whom it stands, who called, and everybody who sees this ward. */
    public function sees(WardCall $call, Centre $centre, StaffMember $me): bool
    {
        return in_array($me->id, [$call->doctor_id, $call->made_by], true) || $this->gate->shows($centre, $me, NewsReport::ward(Stay::query()->findOrFail($call->stay_id)));
    }

    /** Runs each minute, inside the centre. The person that the hospital named gets one message for each call. */
    public function late(Centre $centre): int
    {
        $rule = self::rule();

        if ($rule === null) {
            return 0;
        }

        $calls = WardCall::query()->where('state', 'open')->whereNull('told_next_at')->where('limit_at', '<', now())->orderBy('created_at')->orderBy('id')->limit(100)->lockForUpdate()->get();

        foreach ($calls as $call) {
            $call->update(['told_next_at' => now()]);
            $this->line($call, 'late', $rule->next_name, null, null);
            $this->tell('ward_call_late', $rule->next_phone, $call, $centre);
        }

        return $calls->count();
    }

    private function doctor(string $id, ?StaffMember $me): StaffMember
    {
        $doctor = StaffMember::query()->where('status', 'active')->find($id);
        $doctor !== null && $doctor->may(Ability::RoundWards) || throw ValidationException::withMessages([$me === null ? 'to' : 'doctor' => 'Choose a doctor.']);
        $doctor->id === $me?->id && throw ValidationException::withMessages(['doctor' => 'Choose somebody else than yourself.']);

        return $doctor;
    }

    private function line(WardCall $call, string $kind, ?string $words, ?string $to, ?StaffMember $me): void
    {
        WardCallLine::create(['call_id' => $call->id, 'kind' => $kind, 'words' => $words, 'to_id' => $to, 'made_by' => $me?->id]);
    }

    private function tell(string $text, string $phone, WardCall $call, Centre $centre): void
    {
        $phone === '' || $this->messenger->toStaff($text, ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.wardround')."#{$call->id}"], $phone);
    }

    private function name(WardCall $call): string
    {
        return Patient::query()->withoutGlobalScope('real')->findOrFail($call->patient_id)->name();
    }
}
