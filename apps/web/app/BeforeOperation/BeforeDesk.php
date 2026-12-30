<?php

declare(strict_types=1);

namespace App\BeforeOperation;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\HospitalApp\AppRules;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use App\Wards\PlanDesk;
use App\Wards\StayPlan;
use App\Wards\WardBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Who has an operation, when it begins, and what both sides have said before it. */
final readonly class BeforeDesk
{
    public const string UPDATE = 'before-operation';

    public function __construct(private BeforeRules $rules, private PlanDesk $plans, private WardBook $book, private Updates $updates, private Messenger $messenger, private Looks $looks, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->plans->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  ?string  $at  Y-m-d H:i, by the clock of the hospital */
    public function begin(string $planId, string $sheetId, ?string $at, Centre $centre, StaffMember $me): Operation
    {
        return $this->book->alone(function () use ($planId, $sheetId, $at, $centre, $me): Operation {
            $plan = StayPlan::query()->findOrFail($planId);
            $plan->state === 'planned' || throw new Refusal('This stay is not planned any more.');
            $there = Operation::query()->where('plan_id', $plan->id)->whereNull('off_at')->first();

            if ($there !== null) {
                return $there;
            }

            $sheet = $this->sheet($sheetId);
            $o = Operation::create(['plan_id' => $plan->id, 'sheet_id' => $sheet->id, 'at' => $this->fits($at, $plan, $centre), 'tell' => 'ahead', 'made_by' => $me->id]);
            $this->log->centre($me, 'operation.ahead', ['what' => $sheet->name], patientId: $plan->patient_id);

            return $o;
        });
    }

    public function time(string $id, ?string $at, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $at, $centre, $me): void {
            [$o, $plan] = $this->open($id);
            $new = $this->fits($at, $plan, $centre);

            if ($new?->getTimestamp() === $o->at?->getTimestamp()) {
                return;
            }

            // A person can lie here hungry, or eat too late. So a new time always tells.
            $o->update(['at' => $new, 'tell' => 'changed', 'reminded_for' => null]);
            $this->log->centre($me, 'operation.time', ['day' => $new === null ? 'nobody knows' : $new->copy()->setTimezone(Country::of($centre->country)->timezone)->format('j M, H:i')], patientId: $plan->patient_id);
        });
    }

    /** The day of the stay was moved. The old hour does not count, and nobody has said the new one. */
    public function moved(StayPlan $plan): void
    {
        Operation::query()->where('plan_id', $plan->id)->whereNull('off_at')->update(['at' => null, 'tell' => null, 'reminded_for' => null]);
    }

    public function off(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            [$o, $plan] = $this->open($id);
            $o->update(['off_by' => $me->id, 'off_at' => now(), 'tell' => null]);
            $this->log->centre($me, 'operation.off', [], patientId: $plan->patient_id);
        });
    }

    /**
     * From the patient, or from somebody of the hospital who writes down what the patient says.
     *
     * @param  'answers'|'times'|'read'|'ask'|'no'|'again'  $kind
     * @param  array<string, mixed>  $body
     */
    public function say(string $id, string $sheet, string $kind, array $body, string $by, string $key, ?StaffMember $staff = null): void
    {
        $this->book->alone(function () use ($id, $sheet, $kind, $body, $by, $key, $staff): void {
            [$o] = $this->open($id);

            if (OperationLine::query()->where('key', $key)->exists()) {
                return;
            }

            // Somebody has read old words, and the hospital has new ones.
            $o->sheet_id === $sheet || throw new Refusal('The hospital has new words. Read them first.');
            $of = OperationSheet::query()->findOrFail($o->sheet_id);
            $lines = self::lines($o);
            $last = $lines->whereIn('kind', ['no', 'again'])->last();

            if ($kind === 'answers') {
                $body = ['answers' => $this->answers($of, $body)];
            } elseif ($kind === 'times') {
                $o->at === null && throw new Refusal('The hospital has not said yet when it begins.');
                ($body['at'] ?? null) === $o->at->getTimestamp() || throw new Refusal('The time has changed. Read it again.');
            } elseif ($kind === 'ask') {
                $lines->where('kind', 'ask')->count() >= $this->rules->number('mostQuestions') && throw new Refusal('That are many questions. Please call the hospital.');
            } elseif (($kind === 'no' && $last?->kind === 'no') || ($kind === 'again' && $last?->kind !== 'no')) {
                return;
            }

            $this->write($o, $kind, $body, $by, $key, $staff);
        });
    }

    /** A person of the hospital has read an answer that needs somebody, or a no, and says what happened then. */
    public function seen(string $id, int $line, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $line, $words, $key, $me): void {
            [$o, $plan] = $this->open($id);
            $of = OperationLine::query()->where('operation_id', $o->id)->whereIn('kind', ['answers', 'no'])->findOrFail($line);

            if (! OperationLine::query()->where('key', $key)->exists()) {
                $this->write($o, 'seen', ['of' => $of->id, 'words' => $words], $me->name, $key, $me);
                $this->log->centre($me, 'operation.seen', [], patientId: $plan->patient_id);
            }
        });
    }

    /** @param  ?string  $words  Null: they have talked about it */
    public function reply(string $id, int $line, ?string $words, string $key, StaffMember $me, Centre $centre): bool
    {
        $plan = $this->book->alone(function () use ($id, $line, $words, $key, $me): ?StayPlan {
            [$o, $plan] = $this->open($id);
            $of = OperationLine::query()->where(['operation_id' => $o->id, 'kind' => 'ask'])->findOrFail($line);
            self::lines($o)->contains(fn (OperationLine $l): bool => $l->kind === 'reply' && $l->body['of'] === $of->id && $l->key !== $key) && throw new Refusal('Somebody has answered this already.');

            if (! OperationLine::query()->where('key', $key)->exists()) {
                $this->write($o, 'reply', ['of' => $of->id, 'words' => $words], $me->name, $key, $me);
                $this->log->centre($me, 'operation.replied', [], patientId: $plan->patient_id);

                return $plan;
            }

            return null;
        });

        // Without this nobody at home knows that there is an answer.
        return $plan !== null && $words !== null && $this->updates->has(AppRules::UPDATE, $centre) && $this->message($plan, 'operation_answer', $centre);
    }

    /**
     * Each hour in the daytime: what is new goes out, and once a reminder before the first thing that ends.
     *
     * @return int Messages
     */
    public function remind(Centre $centre): int
    {
        if (! $this->on($centre)) {
            return 0;
        }

        $country = Country::of($centre->country);
        $sent = 0;
        $plans = StayPlan::query()->where('state', 'planned')->where('day', '>=', $country->today()->toDateString())->get()->keyBy('id');
        $sheets = OperationSheet::query()->get()->keyBy('id');

        foreach (Operation::query()->whereNull('off_at')->whereIn('plan_id', $plans->keys())->where(fn ($q) => $q->whereNull('at')->orWhere('at', '>', now()))->orderBy('id')->limit(1000)->get() as $o) {
            $plan = $plans->firstOrFail('id', $o->plan_id);
            $sheet = $sheets->firstOrFail('id', $o->sheet_id);

            if ($o->tell !== null) {
                $out = $this->message($plan, $o->tell === 'changed' ? 'operation_changed' : 'operation_ahead', $centre);
                // Also when nothing could go out: the hospital sees who has not read it, and calls.
                $o->update(['tell' => null, ...($o->at !== null && now()->gte($this->remindAt($o, $sheet, $country)) ? ['reminded_for' => $o->at] : [])]);
                $sent += $out ? 1 : 0;

                continue;
            }

            if ($o->at !== null && $o->reminded_for?->getTimestamp() !== $o->at->getTimestamp() && $sheet->body['stops'] !== [] && now()->gte($this->remindAt($o, $sheet, $country))) {
                $o->update(['reminded_for' => $o->at]);
                $sent += $this->message($plan, 'operation_soon', $centre) ? 1 : 0;
            }
        }

        return $sent;
    }

    /** The day before in the afternoon, and never later than some hours before the first thing that ends. */
    private function remindAt(Operation $o, OperationSheet $sheet, Country $country): Carbon
    {
        $at = $o->at ?? now();
        $before = $at->copy()->setTimezone($country->timezone)->subDay()->setTime($this->rules->number('remindHour'), 0);
        $first = $at->copy()->subMinutes(max(0, ...array_column($sheet->body['stops'], 'minutes')))->subHours($this->rules->number('remindAhead'));

        return $before->lt($first) ? $before : $first;
    }

    /** No illness, and not that it is an operation. */
    private function message(StayPlan $plan, string $template, Centre $centre): bool
    {
        try {
            $values = ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me.operation')];
            $this->messenger->toPatient($template, $template === 'operation_answer' ? $values : [...$values, 'day' => Carbon::parse($plan->day)->format('D j M')], Patient::query()->findOrFail($plan->patient_id));

            return true;
        } catch (Refusal) {
            return false;
        }
    }

    /** @return Collection<int, OperationLine> In the order in which they were said */
    public static function lines(Operation $o): Collection
    {
        return OperationLine::query()->where('operation_id', $o->id)->orderBy('id')->get()->toBase();
    }

    /** @param  array<string, mixed>  $body */
    private function write(Operation $o, string $kind, array $body, string $by, string $key, ?StaffMember $staff): void
    {
        OperationLine::create(['operation_id' => $o->id, 'sheet_id' => $o->sheet_id, 'key' => $key, 'kind' => $kind, 'body' => $body, 'by' => $by, 'staff_id' => $staff?->id]);
    }

    /**
     * Every question of the hospital needs an answer. "I do not know" is one.
     *
     * @param  array<string, mixed>  $said
     * @return array<string, string>
     */
    private function answers(OperationSheet $sheet, array $said): array
    {
        $out = $errors = [];

        foreach ($sheet->body['questions'] as $q) {
            $a = is_string($said[$q['key']] ?? null) ? trim($said[$q['key']]) : '';
            $fits = $q['kind'] === 'yesno' ? in_array($a, ['yes', 'no', 'unknown'], true) : $a !== '' && mb_strlen($a) <= 400;
            $fits || $errors["answers.{$q['key']}"] = $q['kind'] === 'yesno' ? 'Choose an answer. "I do not know" is one too.' : 'Write an answer, at most 400 letters. If there is nothing, write that.';
            $out[$q['key']] = $a;
        }

        $errors === [] || throw ValidationException::withMessages($errors);

        return $out;
    }

    private function sheet(string $id): OperationSheet
    {
        return OperationSheet::query()->whereNotNull('signed_at')->whereNull('off_at')->find($id) ?? throw new Refusal('This sheet is not signed, or there is a new version. Choose again.');
    }

    private function fits(?string $at, StayPlan $plan, Centre $centre): ?Carbon
    {
        if ($at === null) {
            return null;
        }

        $when = Carbon::parse($at, Country::of($centre->country)->timezone);
        $when->isPast() && throw new Refusal('This time is over.');
        $when->toDateString() < $plan->day && throw new Refusal('The operation cannot begin before the day of the stay.');
        $when->gt(Carbon::parse($plan->day, $when->timezone)->addDays(30)) && throw new Refusal('This is more than 30 days after the first day of the stay.');

        return $when->utc();
    }

    /** @return array{Operation, StayPlan} */
    private function open(string $id): array
    {
        $o = Operation::query()->whereNull('off_at')->find($id) ?? throw new Refusal('This is not planned any more.');
        $plan = StayPlan::query()->findOrFail($o->plan_id);
        $plan->state === 'planned' || throw new Refusal('This can not be changed here any more. Talk to the people at the hospital.');

        return [$o, $plan];
    }
}
