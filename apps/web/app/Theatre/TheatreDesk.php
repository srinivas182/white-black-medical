<?php

declare(strict_types=1);

namespace App\Theatre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\BeforeOperation\BeforeDesk;
use App\BeforeOperation\Operation;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FirstHour\Arrival;
use App\Monitors\MonitorLink;
use App\Refusal;
use App\TheatreCount\CountDesk;
use App\TheatrePlan\TheatreSlot;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\StayPlan;
use App\Wards\WardBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Around one operation: the yes, the mark, three checks and the note.
 *
 * The program never says that somebody may be operated on, and it never holds up an emergency: for each step there is a way on, with a reason that stays.
 */
final readonly class TheatreDesk
{
    public const string UPDATE = 'theatre';

    public function __construct(private TheatreRules $rules, private TheatreFormDesk $forms, private WardBook $book, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * @param  'operation'|'stay'|'arrival'  $from
     * @param  array{what: string, side: string, urgent: ?string, at: ?string, surgeon: string, key: string}  $said
     */
    public function begin(string $from, string $id, array $said, Centre $centre, StaffMember $me): TheatreCase
    {
        return $this->book->alone(function () use ($from, $id, $said, $centre, $me): TheatreCase {
            $there = TheatreCase::query()->where('key', $said['key'])->first();

            if ($there !== null) {
                return $there;
            }

            $country = Country::of($centre->country);
            [$patient, $arrival, $operation, $day, $at] = [null, null, null, $country->today()->toDateString(), null];

            if ($from === 'operation') {
                $o = Operation::query()->whereNull('off_at')->findOrFail($id);
                $plan = StayPlan::query()->whereIn('state', ['planned', 'here'])->findOrFail($o->plan_id);
                TheatreCase::query()->where('operation_id', $o->id)->whereNull('off_at')->exists() && throw new Refusal('This operation is on the list already.');
                [$patient, $operation, $at] = [$plan->patient_id, $o->id, $o->at];
                $day = $o->at?->copy()->setTimezone($country->timezone)->toDateString() ?? $plan->day;
            } elseif ($from === 'stay') {
                $patient = Stay::query()->whereIn('state', ['asked', 'in'])->findOrFail($id)->patient_id;
            } else {
                $a = Arrival::query()->where('state', 'on')->findOrFail($id);
                [$arrival, $patient] = [$a->id, $a->patient_id];
            }

            if ($from !== 'operation' && $said['at'] !== null) {
                $at = Carbon::parse($said['at'], $country->timezone);
                $day = $at->toDateString();
                $at = $at->utc();
            }

            $case = TheatreCase::create(['key' => $said['key'], 'patient_id' => $patient, 'arrival_id' => $arrival, 'operation_id' => $operation, 'what' => $said['what'], 'side' => $said['side'], 'urgent' => $said['urgent'], 'day' => $day, 'at' => $at, 'surgeon_id' => $this->doctor($said['surgeon'])->id, 'made_by' => $me->id]);
            $this->log->centre($me, 'theatre.case', ['person' => $case->name()], patientId: $patient);

            return $case;
        });
    }

    /** Another operation, side, time or surgeon. A yes and a mark count only for exactly what was said then. */
    public function change(string $id, string $what, string $side, ?string $at, string $surgeon, string $key, Centre $centre, StaffMember $me): bool
    {
        return $this->book->alone(function () use ($id, $what, $side, $at, $surgeon, $key, $centre, $me): bool {
            $case = $this->open($id);

            if ($this->done($key)) {
                return false;
            }

            $country = Country::of($centre->country);
            $new = $at === null ? null : Carbon::parse($at, $country->timezone);
            $other = $what !== $case->what || $side !== $case->side;
            $this->write($case, 'changed', null, ['from' => $case->what, 'fromSide' => $case->side, 'to' => $what, 'toSide' => $side, 'other' => $other], $key, $me);
            $case->update(['what' => $what, 'side' => $side, 'at' => $new?->copy()->utc(), 'surgeon_id' => $this->doctor($surgeon)->id, 'version' => $case->version + ($other ? 1 : 0)]);
            TheatreSlot::follow($case, $me->id);

            return $other;
        });
    }

    public function off(string $id, string $words, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $words, $me): void {
            $case = $this->open($id);
            $this->lines($case)->contains(fn (TheatreLine $l): bool => $l->kind === 'check' && $l->moment !== 'sleep') && throw new Refusal('The operation has begun. Write a note, also when it was stopped.');
            $case->update(['off_by' => $me->id, 'off_at' => now(), 'off_words' => $words]);
            MonitorLink::endAll($case->id, 'off', $me);
            $this->log->centre($me, 'theatre.off', ['person' => $case->name()], patientId: $case->patient_id);
        });
    }

    /**
     * Somebody says yes, after a doctor has talked with this person.
     *
     * @param  array{version: int, who: string, name: string, relation: string, why: string, beside: string, lang: string, helper: string, way: 'screen'|'paper', form: ?string, lines: list<list<array{int, int}>>, where: string}  $said
     */
    public function yes(string $id, array $said, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $said, $key, $me): void {
            $case = $this->same($id, $said['version']);

            if ($this->done($key)) {
                return;
            }

            $file = $case->file();
            $said['who'] === 'patient' && $file !== null && Carbon::parse($file->birth_date)->diffInYears(now()) < $this->rules->number('signAge') && throw new Refusal("This patient is younger than {$this->rules->number('signAge')}. A parent or guardian says yes.");

            if ($said['way'] === 'screen') {
                $form = $this->forms->counts('consent', $said['lang']) ?? throw new Refusal('Your hospital has signed no words in this language. Use your paper.');
                $form->id === $said['form'] || throw new Refusal('There are new words. Read them together first.');
                array_sum(array_map(count(...), $said['lines'])) >= 8 || throw new Refusal('This is not a signature yet. Please sign again.');
            }

            $this->write($case, 'yes', null, ['who' => $said['who'], 'name' => $said['who'] === 'patient' && $file !== null ? $file->name() : $said['name'], 'relation' => $said['relation'], 'why' => $said['why'], 'beside' => $said['beside'], 'lang' => $said['lang'], 'helper' => $said['helper'], 'way' => $said['way'], 'form' => $said['way'] === 'screen' ? $said['form'] : null, 'lines' => $said['way'] === 'screen' ? $said['lines'] : [], 'where' => $said['where'], 'what' => $case->what, 'side' => $case->side], $key, $me);
            $this->log->centre($me, 'theatre.yes', ['person' => $case->name()], patientId: $case->patient_id);
        });
    }

    /** Taken back. At any time, without a reason. */
    public function back(string $id, string $by, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $by, $words, $key, $me): void {
            $case = $this->open($id);

            if (! $this->done($key)) {
                $this->write($case, 'back', null, ['by' => $by, 'words' => $words], $key, $me);
                $this->log->centre($me, 'theatre.back', ['person' => $case->name()], patientId: $case->patient_id);
            }
        });
    }

    /** Nobody can be asked, and it cannot wait. Never against a no. */
    public function without(string $id, int $version, string $why, string $second, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $version, $why, $second, $key, $me): void {
            $case = $this->same($id, $version);

            if ($this->done($key)) {
                return;
            }

            $this->said($case, $this->lines($case)) === 'back' && throw new Refusal('This person has said no. Going on without a yes is only for somebody who cannot be asked.');
            $this->write($case, 'without', null, ['why' => $why, 'second' => $second], $key, $me);
            $this->log->centre($me, 'theatre.without', ['person' => $case->name()], patientId: $case->patient_id);
        });
    }

    /** @param  ?string  $side  Null: it was not marked, and why */
    public function mark(string $id, int $version, ?string $side, string $words, bool $awake, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $version, $side, $words, $awake, $key, $me): void {
            $case = $this->same($id, $version);

            if ($this->done($key)) {
                return;
            }

            $side === null || $side === $case->side || throw new Refusal("Stop. The operation is planned for \"{$this->rules->sides[$case->side]}\". Ask the patient, look at the pictures, and find out which one is wrong.");
            $this->write($case, $side === null ? 'unmark' : 'mark', null, $side === null ? ['words' => $words] : ['side' => $side, 'words' => $words, 'awake' => $awake], $key, $me);
        });
    }

    /**
     * One of the three moments. Each line was read aloud and answered.
     *
     * @param  array<string, mixed>  $answers
     * @param  array<string, mixed>  $words
     * @param  list<string>  $people
     */
    public function check(string $id, string $moment, int $version, string $form, array $answers, array $words, array $people, ?string $at, string $key, Centre $centre, StaffMember $me): bool
    {
        return $this->book->alone(function () use ($id, $moment, $version, $form, $answers, $words, $people, $at, $key, $centre, $me): bool {
            $case = $this->same($id, $version);

            if ($this->done($key)) {
                return true;
            }

            $counts = $this->forms->counts('check') ?? throw new Refusal('Your hospital has not signed its check yet. Use your paper.');
            $counts->id === $form || throw new Refusal('There is a new version of the check. Read it again.');
            $lines = $this->lines($case);
            $this->turn($case, $lines, $moment);
            $out = [];
            $open = 0;

            foreach ($counts->lines($moment) as $l) {
                $a = $answers[$l['key']] ?? '';
                in_array($a, ['yes', 'no', ...($l['na'] ? ['na'] : [])], true) || throw new Refusal('One line has no answer. Read each one aloud.');
                $note = trim(is_string($words[$l['key']] ?? null) ? $words[$l['key']] : '');
                $a === 'no' && $l['want'] && $open++;
                $a === 'no' && $l['want'] && mb_strlen($note) < 3 && throw new Refusal('Write what is wrong at each line with "no".');
                $out[] = ['words' => $l['words'], 'answer' => $a, 'bad' => $a === 'no' && $l['want'], 'note' => mb_substr($note, 0, 200)];
            }

            $this->write($case, 'check', $moment, ['lines' => $out, 'people' => $people, 'open' => $open, 'form' => $form], $key, $me, $this->when($at, $case, $centre));

            return $open === 0;
        });
    }

    /** It goes on although a check is not done, or something in it was wrong. With a reason and a name. */
    public function goOn(string $id, string $moment, string $why, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $moment, $why, $key, $me): void {
            $case = $this->open($id);

            if ($this->done($key)) {
                return;
            }

            $this->write($case, 'on', $moment, ['why' => $why], $key, $me);
            $this->log->centre($me, 'theatre.on', ['person' => $case->name()], patientId: $case->patient_id);
        });
    }

    /**
     * @param  array<string, string>  $fields
     * @param  string  $side  Chosen by hand, never filled in
     */
    public function note(string $id, string $side, string $differs, array $fields, bool $sign, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $side, $differs, $fields, $sign, $key, $me): void {
            $case = $this->open($id);

            if ($this->done($key)) {
                return;
            }

            $sign && $case->surgeon_id !== $me->id && throw new Refusal('Only the person who operated signs. Save it, and ask this person. Did somebody else operate? Change that first.');
            $sign && $side !== $case->side && mb_strlen($differs) < 3 && throw new Refusal('This is not the side that was planned. Write what happened.');
            $holds = $sign ? app(CountDesk::class)->holds($case) : null;
            $holds === null || throw new Refusal($holds);
            $this->write($case, $sign ? 'signed' : 'note', null, ['side' => $side, 'differs' => $side === $case->side ? '' : $differs, 'fields' => $fields], $key, $me);

            if ($sign) {
                $case->update(['closed_at' => now()]);
                MonitorLink::endAll($case->id, 'closed', $me);
                $this->log->centre($me, 'theatre.signed', ['person' => $case->name()], patientId: $case->patient_id);
            }
        });
    }

    /** A signed note is never changed. Something is added below it, with name and time. */
    public function add(string $id, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $words, $key, $me): void {
            $case = TheatreCase::query()->whereNotNull('closed_at')->findOrFail($id);
            $this->lines($case)->where('kind', 'added')->count() >= $this->rules->number('mostAdded') && throw new Refusal('Too much was added. Write a letter to the file.');
            $this->done($key) || $this->write($case, 'added', null, ['words' => $words], $key, $me);
        });
    }

    /** @return Collection<int, TheatreLine> In the order in which they were written */
    public function lines(TheatreCase $case): Collection
    {
        return TheatreLine::query()->where('case_id', $case->id)->orderBy('id')->get()->toBase();
    }

    /**
     * Does a yes count now? Only for exactly this operation and this side, and only until somebody says no, here or at home.
     *
     * @param  Collection<int, TheatreLine>  $lines
     * @return 'yes'|'without'|'back'|'old'|'none'
     */
    public function said(TheatreCase $case, Collection $lines): string
    {
        $last = $lines->whereIn('kind', ['yes', 'back', 'without'])->last();
        $home = $case->operation_id === null ? new Collection : BeforeDesk::lines((new Operation)->forceFill(['id' => $case->operation_id]))->whereIn('kind', ['no', 'again']);
        $no = $home->where('kind', 'no')->last();

        // Said at home, and nobody has written a new yes since then. Who prepares again has still not said yes.
        if ($no !== null && ($last === null || $no->created_at->gt($last->created_at))) {
            return $home->last()?->kind === 'no' ? 'back' : 'none';
        }

        return match (true) {
            $last === null => 'none',
            $last->kind === 'back' => 'back',
            $last->version !== $case->version => 'old',
            default => $last->kind === 'yes' ? 'yes' : 'without',
        };
    }

    /**
     * @param  Collection<int, TheatreLine>  $lines
     * @return 'done'|'without'|'old'|'none'
     */
    public function marked(TheatreCase $case, Collection $lines): string
    {
        $last = $lines->whereIn('kind', ['mark', 'unmark'])->last();

        return match (true) {
            $last === null => 'none',
            $last->version !== $case->version => 'old',
            default => $last->kind === 'mark' ? 'done' : 'without',
        };
    }

    /**
     * @param  Collection<int, TheatreLine>  $lines
     * @return 'done'|'late'|'open'|'on'|'none'
     */
    public function moment(TheatreCase $case, Collection $lines, string $moment): string
    {
        $mine = $lines->where('moment', $moment);
        $last = $mine->last();

        return match (true) {
            $last === null => 'none',
            $last->kind === 'on' => 'on',
            // Something else is planned now. What was checked before the change does not count, except when the operation has begun.
            $last->version !== $case->version && $moment === 'sleep' && $lines->where('moment', 'cut')->isEmpty() => 'none',
            $last->body['open'] > 0 => 'open',
            default => $last->late() ? 'late' : 'done',
        };
    }

    /** @param  Collection<int, TheatreLine>  $lines */
    private function turn(TheatreCase $case, Collection $lines, string $moment): void
    {
        $keys = array_keys($this->rules->moments);
        $before = $keys[(int) array_search($moment, $keys, true) - 1] ?? null;
        $before !== null && in_array($this->moment($case, $lines, $before), ['none', 'open'], true) && throw new Refusal("\"{$this->rules->moments[$before]['title']}\" is not finished. Do it, or say below it why it goes on.");

        if ($moment !== 'cut') {
            return;
        }

        in_array($this->said($case, $lines), ['yes', 'without'], true) || throw new Refusal('No yes counts for this operation. Look at the first step. It cannot wait and nobody can be asked? Write that there.');
        in_array($this->marked($case, $lines), ['done', 'without'], true) || throw new Refusal('The mark is not written down. Look at the second step.');
    }

    private function when(?string $at, TheatreCase $case, Centre $centre): Carbon
    {
        if ($at === null) {
            return now();
        }

        $when = Carbon::parse($at, Country::of($centre->country)->timezone)->utc();
        $when->isFuture() && throw new Refusal('This time has not come yet.');
        $when->lt($case->created_at->copy()->subDay()) && throw new Refusal('This is too long ago. Look at the day.');

        return $when;
    }

    private function doctor(string $id): StaffMember
    {
        $m = StaffMember::query()->where('status', 'active')->find($id);

        return $m !== null && $m->may(Ability::Operate) ? $m : throw new Refusal('Choose who operates.');
    }

    private function done(string $key): bool
    {
        return TheatreLine::query()->where('key', $key)->exists();
    }

    private function open(string $id): TheatreCase
    {
        $case = TheatreCase::query()->whereNull('off_at')->findOrFail($id);
        $case->closed_at === null || throw new Refusal('The note is signed. Only add to it.');

        return $case;
    }

    private function same(string $id, int $version): TheatreCase
    {
        $case = $this->open($id);
        $case->version === $version || throw new Refusal('Something has changed: the operation or the side. Read it again.');

        return $case;
    }

    /** @param  array<string, mixed>  $body */
    private function write(TheatreCase $case, string $kind, ?string $moment, array $body, string $key, StaffMember $me, ?Carbon $at = null): void
    {
        TheatreLine::create(['case_id' => $case->id, 'key' => $key, 'kind' => $kind, 'moment' => $moment, 'version' => $case->version, 'body' => [...$body, 'staff' => $me->name], 'staff_id' => $me->id, 'happened_at' => $at ?? now()]);
    }
}
