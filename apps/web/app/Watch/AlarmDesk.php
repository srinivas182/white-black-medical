<?php

declare(strict_types=1);

namespace App\Watch;

use App\Access\HqAbility;
use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Messages\Messenger;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** From "something is wrong" to "somebody has it" to "this is what it was". */
final readonly class AlarmDesk
{
    /** Not more messages than this for one alarm at one time. */
    private const int MOST = 20;

    public function __construct(private WatchRules $rules, private Eyes $eyes, private Messenger $messenger, private ActivityLog $log) {}

    /**
     * Each minute: look, open, end, call.
     *
     * @return list<string> What it did
     */
    public function run(): array
    {
        $looks = $this->eyes->look();
        $over = DB::transaction(fn (): array => $this->compare($looks));

        foreach ($over as $alarm) {
            $this->tellOver($alarm);
        }

        $did = array_map(fn (Alarm $a): string => "{$a->kind} works again", $over);

        foreach (Alarm::query()->whereNull('ended_at')->whereNull('taken_by')->orderBy('created_at')->pluck('id') as $id) {
            $called = $this->call($id);
            $called === [] || $did[] = 'called '.implode(', ', $called);
        }

        return $did;
    }

    public function take(string $id, HqMember $by): Alarm
    {
        return DB::transaction(function () use ($id, $by): Alarm {
            $alarm = Alarm::query()->with('taker')->lockForUpdate()->findOrFail($id);

            if ($alarm->ended_at !== null) {
                throw new Refusal('It is over already.');
            }

            if ($alarm->taken_by === $by->id) {
                return $alarm;
            }

            $this->write($alarm, $by->name, $alarm->taken_by === null ? 'took it' : "took it over from {$alarm->taker?->name}");
            // How fast somebody was there counts from the first one.
            $alarm->update(['taken_by' => $by->id, 'taken_at' => $alarm->taken_at ?? now(), ...($alarm->kind === 'test' ? ['ended_at' => now()] : [])]);

            return $alarm;
        });
    }

    public function note(string $id, string $words, HqMember $by): void
    {
        $this->write(Alarm::query()->findOrFail($id), $by->name, $words);
    }

    public function explain(string $id, string $words, HqMember $by): void
    {
        DB::transaction(function () use ($id, $words, $by): void {
            $alarm = Alarm::query()->lockForUpdate()->findOrFail($id);

            if ($alarm->ended_at === null) {
                throw new Refusal('It is not over yet. Write a note for now.');
            }

            if ($alarm->lesson !== null) {
                throw new Refusal('Somebody was faster. Look again at the page.');
            }

            $alarm->update(['lesson' => $words]);
            $this->write($alarm, $by->name, 'said what it was');
            $this->log->hq($by, 'alarm.explained', ['alarm' => $this->rules->kinds[$alarm->kind]['title'] ?? $alarm->kind]);
        });
    }

    /** Shows that the person on call can be reached. Follows the same way as a real one. */
    public function test(HqMember $by): void
    {
        $id = DB::transaction(function () use ($by): string {
            DB::statement("select pg_advisory_xact_lock(hashtext('watch'))");

            if (Alarm::query()->where('kind', 'test')->whereNull('ended_at')->exists()) {
                throw new Refusal('A test alarm is on its way already.');
            }

            $this->log->hq($by, 'alarm.tested');

            return Alarm::create(['kind' => 'test', 'level' => 'now', 'words' => "{$by->name} wants to know if you can be reached", 'created_at' => now()])->id;
        });
        $this->call($id);
    }

    /** A hospital calls. The first person is called at once, the rest follows each minute as always. */
    public function callNow(string $id): void
    {
        $this->call($id);
    }

    /** Only for the call of a hospital: the program cannot see by itself that it is over. */
    public function over(string $id, string $words, string $by): void
    {
        $alarm = DB::transaction(function () use ($id, $words, $by): Alarm {
            $alarm = Alarm::query()->lockForUpdate()->whereIn('kind', Alarm::CALLS)->findOrFail($id);
            $alarm->ended_at === null || throw new Refusal('It is over already.');
            $alarm->update(['ended_at' => now(), 'lesson' => $words]);
            $this->write($alarm, mb_substr($by, 0, 120), 'said that it is over');

            return $alarm;
        });
        $this->tellOver($alarm);
    }

    public function plan(string $monday, string $first, ?string $second, HqMember $by): void
    {
        $people = HqMember::query()->whereKey(array_filter([$first, $second]))->get()->filter(fn (HqMember $m): bool => $m->may(HqAbility::KeepRunning));
        $start = Carbon::parse($monday, Country::zone());

        if ($first === $second) {
            throw new Refusal('Choose two different people. The second one is there when the first one sleeps.');
        }

        if ($people->count() !== ($second === null ? 1 : 2)) {
            throw new Refusal('Choose people who may look after the program.');
        }

        if (! $start->isMonday() || $start->lt(DutyWeek::current()) || $start->gt(DutyWeek::current()->addWeeks(12))) {
            throw new Refusal('Choose a week from now on, not more than 12 weeks ahead.');
        }

        DB::transaction(function () use ($start, $first, $second, $by, $people): void {
            DutyWeek::query()->updateOrCreate(['start' => $start->toDateString()], ['first_id' => $first, 'second_id' => $second, 'by' => $by->name]);
            $this->log->hq($by, 'duty.planned', ['week' => $start->format('j M Y'), 'first' => (string) $people->firstWhere('id', $first)?->name, 'second' => (string) $people->firstWhere('id', $second)?->name]);
        });
    }

    /**
     * @param  list<array{kind: string, about: string, ok: bool, words: string}>  $looks
     * @return list<Alarm> What is over now
     */
    private function compare(array $looks): array
    {
        DB::statement("select pg_advisory_xact_lock(hashtext('watch'))");
        $known = DB::table('watch_checks')->get()->keyBy(fn (object $c): string => "{$c->kind}/{$c->about}");
        $open = Alarm::query()->whereNull('ended_at')->get()->keyBy(fn (Alarm $a): string => "{$a->kind}/{$a->about}");
        $over = [];
        $rows = [];

        foreach ($looks as $look) {
            $name = "{$look['kind']}/{$look['about']}";
            $was = $known->pull($name);
            $times = $was !== null && (bool) $was->ok === $look['ok'] ? min(1_000_000, $was->in_row + 1) : 1;
            $rows[] = [...$look, 'words' => mb_substr($look['words'], 0, 300), 'in_row' => $times, 'looked_at' => now()];
            $alarm = $open->get($name);

            if (! $look['ok'] && $alarm === null && $times >= $this->rules->badTimes) {
                Alarm::create(['kind' => $look['kind'], 'about' => $look['about'], 'level' => $this->rules->kinds[$look['kind']]['level'], 'words' => mb_substr($look['words'], 0, 300), 'created_at' => now()]);
            } elseif ($look['ok'] && $alarm !== null && $times >= $this->rules->goodTimes) {
                $over[] = $this->end($alarm);
            }
        }

        DB::table('watch_checks')->upsert($rows, ['kind', 'about'], ['ok', 'words', 'in_row', 'looked_at']);

        // A cell that was taken off the list.
        foreach ($known as $name => $gone) {
            DB::table('watch_checks')->where(['kind' => $gone->kind, 'about' => $gone->about])->delete();
            $alarm = $open->get($name);
            $alarm === null || $over[] = $this->end($alarm);
        }

        return $over;
    }

    private function end(Alarm $alarm): Alarm
    {
        $alarm->update(['ended_at' => now()]);
        $this->write($alarm, 'The program', 'sees that it works again');

        return $alarm;
    }

    /**
     * The next person, when it is time.
     *
     * @return list<string> Names
     */
    private function call(string $id): array
    {
        $people = DB::transaction(function () use ($id): array {
            $alarm = Alarm::query()->lockForUpdate()->findOrFail($id);

            if ($alarm->ended_at !== null || $alarm->taken_by !== null || ! $this->isTime($alarm)) {
                return [];
            }

            $alarm->update(['step' => $alarm->step + 1, 'called_at' => now()]);
            [$first, $second] = DutyWeek::people();
            $one = match ($alarm->step) {
                1 => $first, 2 => $second, default => null
            };

            return $one !== null ? [$one] : array_values(HqMember::query()->where('role', 'hq-super-admin')->oldest()->orderBy('id')->limit(self::MOST)->get()->all());
        });

        if ($people === []) {
            return [];
        }

        $alarm = Alarm::query()->findOrFail($id);
        $title = $this->rules->kinds[$alarm->kind]['title'] ?? $alarm->kind;
        $test = in_array($alarm->kind, ['test', 'practice'], true) ? 'Nothing is broken.' : '';
        $news = trim("{$title}. {$test}").($alarm->step > 1 ? ' Nobody has taken it yet.' : '');

        foreach ($people as $member) {
            DB::table('alarm_calls')->insert(['alarm_id' => $alarm->id, 'hq_member_id' => $member->id, 'went_out' => $this->send($member, $news, $alarm), 'created_at' => now()]);
        }

        return array_map(fn (HqMember $m): string => $m->name, $people);
    }

    private function isTime(Alarm $alarm): bool
    {
        $here = now(Country::zone());

        if ($alarm->level === 'day' && ! $here->betweenIncluded($here->copy()->setTimeFromTimeString($this->rules->dayFrom), $here->copy()->setTimeFromTimeString($this->rules->dayUntil))) {
            return false;
        }

        $steps = $this->rules->calls[$alarm->level === 'now' ? 'now' : 'day'];

        // The message to the last one did not go out: do not wait for an answer that cannot come.
        if ($alarm->step > 0 && $alarm->step < count($steps) && ! DB::table('alarm_calls')->where(['alarm_id' => $alarm->id, 'went_out' => true])->where('created_at', '>=', $alarm->called_at)->exists()) {
            return true;
        }

        if ($alarm->step === 0 || $alarm->called_at === null) {
            return true;
        }

        // From the last call on, so that nobody is woken twice in the first minute of a morning.
        $wait = isset($steps[$alarm->step]) ? $steps[$alarm->step] - $steps[$alarm->step - 1] : $this->rules->againMinutes * ($alarm->level === 'now' ? 1 : 24);

        return $alarm->called_at->copy()->addMinutes($wait)->lte(now());
    }

    /** Who was woken wants to sleep again. */
    private function tellOver(Alarm $alarm): void
    {
        $ids = DB::table('alarm_calls')->where(['alarm_id' => $alarm->id, 'went_out' => true])->distinct()->pluck('hq_member_id')->push($alarm->taken_by)->filter()->unique();
        $title = $this->rules->kinds[$alarm->kind]['title'] ?? $alarm->kind;

        foreach (HqMember::query()->whereKey($ids->all())->limit(self::MOST)->get() as $member) {
            $this->send($member, in_array($alarm->kind, Alarm::CALLS, true) ? "it is over ({$title})." : "it works again ({$title}).", $alarm);
        }
    }

    private function send(HqMember $member, string $news, Alarm $alarm): bool
    {
        try {
            $phone = Account::query()->find($member->account_id)?->phone;

            return $phone !== null && $this->messenger->fromHqNow('alarm_news', ['news' => $news, 'link' => route('hq.on-call')], (string) $phone, "alarm:{$alarm->id}")->state !== 'failed';
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function write(Alarm $alarm, string $by, string $words): void
    {
        DB::table('alarm_notes')->insert(['alarm_id' => $alarm->id, 'by' => $by, 'words' => $words, 'created_at' => now()]);
    }
}
