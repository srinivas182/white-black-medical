<?php

declare(strict_types=1);

namespace App\Employers;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Phone;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The list of people of an employer, days for a group, times, and who came. */
final readonly class GroupDesk
{
    public function __construct(private EmployerRules $rules, private EmployerDesk $desk, private ActivityLog $log, private Messenger $messenger, private Looks $looks) {}

    /**
     * Somebody who stands in the list already is not written twice.
     *
     * @param  list<array{name: string, number: ?string, job: string, phone: ?string}>  $people
     * @return int How many are new
     */
    public function addWorkers(string $employerId, array $people, Centre $centre): int
    {
        return DB::transaction(function () use ($employerId, $people, $centre): int {
            $employer = $this->desk->current($employerId, $centre);
            $this->oneAtATime($employer->id);
            $here = EmployerWorker::query()->where(['employer_id' => $employer->id, 'state' => 'on'])->get();
            $key = fn (string $name, ?string $number): string => ($number ?? '') !== '' ? 'n:'.mb_strtolower((string) $number) : 'm:'.mb_strtolower($name);
            $known = $here->mapWithKeys(fn (EmployerWorker $w): array => [$key($w->name, $w->staff_number) => true])->all();
            $new = 0;

            foreach ($people as $p) {
                $this->rules->tellsIllness($p['job']) && throw new Refusal("Write only the work of {$p['name']}, nothing about health.");
                $k = $key($p['name'], $p['number']);

                if (isset($known[$k])) {
                    continue;
                }

                $known[$k] = true;
                $here->count() + ++$new > $this->rules->number('workersMost') && throw new Refusal("At most {$this->rules->number('workersMost')} people can stand in the list. Take out who left.");
                EmployerWorker::create(['employer_id' => $employer->id, 'name' => $p['name'], 'staff_number' => $p['number'], 'job' => $p['job'], 'phone' => $p['phone']]);
            }

            return $new;
        });
    }

    /** Left the employer. Papers and times before stay. */
    public function workerOff(string $employerId, string $workerId, Centre $centre): void
    {
        DB::transaction(function () use ($employerId, $workerId, $centre): void {
            $worker = EmployerWorker::query()->where('employer_id', $employerId)->findOrFail($workerId);
            $worker->update(['state' => 'off']);
            EmployerSeat::query()->where(['worker_id' => $worker->id, 'state' => 'booked'])->whereIn('day_id', EmployerDay::query()->where('day', '>=', $this->desk->today($centre))->select('id'))->update(['state' => 'off']);
        });
    }

    /** @param  array{day: string, starts: string, ends: string, minutes: int, at_once: int, place: string, address: ?string, check: string}  $about */
    public function openDay(string $employerId, array $about, Centre $centre, StaffMember $me): EmployerDay
    {
        $employer = $this->desk->current($employerId, $centre);
        $today = $this->desk->today($centre);
        ($about['day'] < $today || $about['day'] > $employer->until) && throw new Refusal('Choose a day from today until the last day of the agreement.');
        $check = array_values(array_filter($employer->checks, fn (array $c): bool => $c['key'] === $about['check']))[0] ?? throw new Refusal('Choose what is done on this day.');
        $day = new EmployerDay(['employer_id' => $employer->id, ...array_diff_key($about, ['check' => 0]), 'check_name' => $check['name'], 'cents' => $check['cents'], 'vat_kind' => $check['vat_kind'], 'made_by' => $me->id]);
        $day->times() === [] && throw new Refusal('The end has to be later than the beginning, with room for one person at least.');
        $day->save();
        $this->log->centre($me, 'employer.day', ['name' => $employer->name, 'day' => Carbon::parse($day->day)->format('j M')]);

        return $day;
    }

    /** Everybody who has a time hears that it does not take place. */
    public function closeDay(string $dayId, Centre $centre, StaffMember $me): int
    {
        return DB::transaction(function () use ($dayId, $centre, $me): int {
            $day = EmployerDay::query()->lockForUpdate()->findOrFail($dayId);
            $day->state === 'open' || throw new Refusal('This day is closed already.');
            $seats = EmployerSeat::query()->with('worker')->where('day_id', $day->id)->where('state', '<>', 'off')->get();
            $seats->where('state', 'came')->isNotEmpty() && throw new Refusal('Somebody has come on this day already. Take out only who does not come.');
            $day->update(['state' => 'off']);
            EmployerSeat::query()->where('day_id', $day->id)->update(['state' => 'off']);
            $told = 0;

            foreach ($day->day >= $this->desk->today($centre) ? $seats->where('state', 'booked') : [] as $seat) {
                $told += $this->tell('group_off', $seat, $day, $centre) ? 1 : 0;
            }

            $this->log->centre($me, 'employer.day_off', ['name' => Employer::query()->findOrFail($day->employer_id)->name, 'day' => Carbon::parse($day->day)->format('j M')]);

            return $told;
        });
    }

    /**
     * Gives each person the next free time, in the order of the list.
     *
     * @param  list<string>  $workers
     * @return int How many got a time
     */
    public function book(string $employerId, string $dayId, array $workers, string $by, Centre $centre): int
    {
        return DB::transaction(function () use ($employerId, $dayId, $workers, $by, $centre): int {
            [$day, $free] = $this->room($employerId, $dayId, $centre);
            $here = EmployerSeat::query()->where('day_id', $day->id)->where('state', '<>', 'off')->pluck('worker_id')->all();
            $people = EmployerWorker::query()->where(['employer_id' => $employerId, 'state' => 'on'])->whereKey($workers)->get()->keyBy('id');
            $new = array_values(array_filter(array_unique($workers), fn (string $w): bool => $people->has($w) && ! in_array($w, $here, true)));
            count($new) > count($free) && throw new Refusal(count($free) === 0 ? 'This day is full.' : 'Only '.count($free).' times are free. Choose fewer people, or ask the centre for another day.');

            foreach ($new as $i => $worker) {
                $seat = EmployerSeat::create(['day_id' => $day->id, 'worker_id' => $worker, 'at' => $free[$i], 'booked_by' => $by]);
                $this->tell('group_time', $seat->setRelation('worker', $people[$worker]), $day, $centre);
            }

            return count($new);
        });
    }

    public function move(string $employerId, string $seatId, string $at, Centre $centre): void
    {
        DB::transaction(function () use ($employerId, $seatId, $at, $centre): void {
            $seat = EmployerSeat::query()->with('worker')->findOrFail($seatId);
            [$day, $free] = $this->room($employerId, $seat->day_id, $centre);
            $seat->refresh()->state === 'booked' || throw new Refusal('This time cannot be moved any more.');
            in_array($at, $free, true) || throw new Refusal('This time is full now. Choose another one.');
            $seat->update(['at' => $at]);
            $this->tell('group_time', $seat, $day, $centre);
        });
    }

    public function off(string $employerId, string $seatId): void
    {
        $seat = EmployerSeat::query()->whereHas('group', fn ($q) => $q->where('employer_id', $employerId))->findOrFail($seatId);
        EmployerSeat::query()->whereKey($seat->id)->where('state', 'booked')->update(['state' => 'off']) === 1 || throw new Refusal('This person has been marked already.');
    }

    /** came, missed, or booked again after a wrong tap */
    public function mark(string $seatId, string $state, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($seatId, $state, $centre, $me): void {
            $seat = EmployerSeat::query()->with('group')->lockForUpdate()->findOrFail($seatId);
            $seat->state === 'off' && throw new Refusal('This person was taken off the list.');
            $seat->group->day > $this->desk->today($centre) && throw new Refusal('This day has not come yet.');
            $seat->invoice_id !== null && throw new Refusal('This stands on an invoice. Take the invoice back first.');
            $state !== 'came' && FitPaper::query()->where('seat_id', $seat->id)->exists() && throw new Refusal('A doctor has signed a paper for this visit already.');
            $seat->update($state === 'booked' ? ['state' => 'booked', 'marked_at' => null, 'marked_by' => null] : ['state' => $state, 'marked_at' => now(), 'marked_by' => $me->id]);
        });
    }

    /** Whose file it is. Checked with the ID by a person: number and birth date have to fit. */
    public function file(string $workerId, int $number, string $birthDate, StaffMember $me): Patient
    {
        return DB::transaction(function () use ($workerId, $number, $birthDate, $me): Patient {
            $worker = EmployerWorker::query()->lockForUpdate()->findOrFail($workerId);
            $patient = Patient::query()->where('file_number', $number)->first();
            ($patient === null || $patient->birth_date !== $birthDate) && throw new Refusal('This number and this birth date do not belong together. Look at the file once more.');
            $patient->unchecked && throw new Refusal('First look at the ID of this person. Until then nobody knows whose file it is.');
            Carbon::parse($patient->birth_date)->age < $this->rules->number('youngest') && throw new Refusal("This person is younger than {$this->rules->number('youngest')}. Is it the right file?");
            FitPaper::query()->where('worker_id', $worker->id)->where('patient_id', '<>', $patient->id)->exists() && throw new Refusal('A paper is signed for another file already. Take this person off the list, and write a new line.');
            EmployerWorker::query()->where(['employer_id' => $worker->employer_id, 'patient_id' => $patient->id])->whereKeyNot($worker->id)->exists() && throw new Refusal('Another line of this employer has this file already.');
            $worker->update(['patient_id' => $patient->id]);
            $this->log->centre($me, 'employer.file', ['name' => Employer::query()->findOrFail($worker->employer_id)->name, 'person' => $patient->name()], patientId: $patient->id);

            return $patient;
        });
    }

    /**
     * Free places, the earliest first. A time with room for two stands there twice.
     *
     * @return list<string>
     */
    public function free(EmployerDay $day): array
    {
        $taken = array_count_values(EmployerSeat::query()->where('day_id', $day->id)->where('state', '<>', 'off')->pluck('at')->all());
        $found = [];

        foreach ($day->times() as $at) {
            array_push($found, ...array_fill(0, max(0, $day->at_once - ($taken[$at] ?? 0)), $at));
        }

        return $found;
    }

    /** @return array{EmployerDay, list<string>} */
    private function room(string $employerId, string $dayId, Centre $centre): array
    {
        $this->desk->current($employerId, $centre);
        $day = EmployerDay::query()->where('employer_id', $employerId)->lockForUpdate()->findOrFail($dayId);
        ($day->state !== 'open' || $day->day < $this->desk->today($centre)) && throw new Refusal('This day is over.');

        return [$day, $this->free($day)];
    }

    /** Only the time and the place. Nothing about health, and no name of the employer: others read phones. */
    private function tell(string $template, EmployerSeat $seat, EmployerDay $day, Centre $centre): bool
    {
        if ($seat->worker->phone === null) {
            return false;
        }

        $this->messenger->toStaff($template, ['name' => explode(' ', $seat->worker->name)[0], 'centre' => $this->looks->of($centre)->messageName(), 'day' => Carbon::parse($day->day)->format('j F'), 'time' => $seat->at], $seat->worker->phone);

        return true;
    }

    private function oneAtATime(string $employerId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["employer:{$employerId}"]);
    }

    /**
     * One person in each line: name; staff number; work; phone.
     *
     * @return list<array{name: string, number: ?string, job: string, phone: ?string}>
     */
    public function lines(string $typed, string $country): array
    {
        $rows = array_values(array_filter(array_map(trim(...), preg_split('/\R/u', $typed) ?: []), fn (string $l): bool => $l !== ''));
        count($rows) > $this->rules->number('listMost') && throw new Refusal("At most {$this->rules->number('listMost')} people at once. Add the others after that.");

        return array_map(function (string $row, int $i): array {
            $cells = array_map(fn (string $c): string => trim($c, " \"\u{a0}"), preg_split('/[;\t]/u', $row) ?: []);
            [$name, $number, $job, $phone] = [$cells[0], $cells[1] ?? '', $cells[2] ?? '', $cells[3] ?? ''];
            $line = 'Line '.($i + 1);
            (mb_strlen($name) < 2 || mb_strlen($name) > 100) && throw new Refusal("{$line}: type a name first.");
            (mb_strlen($job) < 2 || mb_strlen($job) > 80) && throw new Refusal("{$line}, {$name}: what is the work of this person? Write it after the staff number, with ; between.");
            mb_strlen($number) > 40 && throw new Refusal("{$line}, {$name}: the staff number is too long.");

            try {
                $phone = $phone === '' ? null : (string) Phone::from($phone);
            } catch (\Throwable) {
                throw new Refusal("{$line}, {$name}: look at the phone number again. Or leave it out.");
            }

            return ['name' => $name, 'number' => $number === '' ? null : $number, 'job' => $job, 'phone' => $phone];
        }, $rows, array_keys($rows));
    }
}
