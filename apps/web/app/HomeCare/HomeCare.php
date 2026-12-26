<?php

declare(strict_types=1);

namespace App\HomeCare;

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Person;
use App\Identity\Phone;
use App\Messages\Messenger;
use App\Passport\OwnRecord;
use App\Privacy\AccountEvents;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lists for somebody who helps at home. The patient writes the words. Who helps sees this list and nothing else:
 * no passport, no visits, no centre.
 *
 * @phpstan-type TaskSaid array{what: string, medicine: bool, times: list<string>, days: list<int>}
 */
final readonly class HomeCare
{
    public const string UPDATE = 'home-care';

    /** @var array<string, mixed> */
    private array $rules;

    public function __construct(string $file, private Messenger $messenger, private AccountEvents $events, private Updates $updates)
    {
        $this->rules = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    /** New lists only for patients of a centre that has this. A list that somebody works with goes on. */
    public function mayGive(Account $account): bool
    {
        $centres = CareLink::query()->whereIn('person_id', $account->people()->select('id'))->distinct()->pluck('for_centre_id');

        return Centre::query()->whereKey($centres)->where('status', 'active')->get()->contains(fn (Centre $c): bool => $this->updates->has(self::UPDATE, $c));
    }

    /** @return array<string, mixed> */
    public function page(Account $account): array
    {
        $country = $this->country();
        $today = $country->today()->toDateString();
        $people = $account->people()->oldest()->orderBy('id')->get();
        $medicines = OwnRecord::query()->whereIn('person_id', $people->modelKeys())->where('kind', 'medicine')->whereNull('ended_on')->get()->groupBy('person_id');

        return [
            'may' => $this->mayGive($account), 'today' => $today, 'emergency' => $country->emergency, 'mostDays' => $this->rules['mostDays'], 'lateDays' => $this->rules['lateDays'],
            'people' => array_values($people->map(fn (Person $p): array => ['id' => $p->id, 'name' => $p->first_name, 'otherAdult' => $p->relation !== 'self' && $p->isAdult(), 'medicines' => array_values(($medicines->get($p->id) ?? collect())->map(fn (OwnRecord $r): string => implode(', ', array_filter([$r->details['name'], $r->details['how'] ?? ''])))->all())])->all()),
            'given' => array_values(HomeHelp::query()->with(['person', 'tasks'])->where('account_id', $account->id)->where(fn ($q) => $q->whereIn('state', ['asked', 'on'])->orWhere('updated_at', '>', now()->subDays(30)))->latest()->get()->map(fn (HomeHelp $h): array => $this->show($h, $today, true))->all()),
            'helping' => array_values(HomeHelp::query()->with(['person', 'tasks'])->where('phone_index', $account->phone_index)->whereIn('state', ['asked', 'on'])->where('ends_on', '>=', $today)->where(fn ($q) => $q->whereNull('helper_id')->orWhere('helper_id', $account->id))->oldest()->get()->map(fn (HomeHelp $h): array => $this->open($h, $account, $today))->all()),
        ];
    }

    /**
     * @param  list<TaskSaid>  $tasks
     * @param  array{name: string, phone: string}  $helper
     * @param  array{name: string, phone: string}  $call
     */
    public function give(Account $account, string $personId, array $helper, array $call, string $until, array $tasks, bool $asked): HomeHelp
    {
        $this->mayGive($account) || throw new Refusal('Your centre does not have this yet.');
        $person = $account->people()->findOrFail($personId);
        $person->relation !== 'self' && $person->isAdult() && ! $asked && throw new Refusal("{$person->first_name} is an adult. Ask {$person->first_name} first, then tick the box.");
        $phone = Phone::from($helper['phone'], config()->string('platform.country'));
        $phone->index() !== $account->phone_index || throw new Refusal('This is your own number. Type the number of who helps.');
        $today = $this->country()->today();
        $this->checkEnd($until, $today);

        return DB::transaction(function () use ($account, $person, $helper, $phone, $call, $until, $tasks, $today): HomeHelp {
            Account::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            $open = HomeHelp::query()->where(['account_id' => $account->id])->whereIn('state', ['asked', 'on'])->where('ends_on', '>=', $today->toDateString());
            (clone $open)->count() < $this->rules['mostHelpers'] || throw new Refusal('Five lists are the most. Stop one first.');
            (clone $open)->where(['person_id' => $person->id, 'phone_index' => $phone->index()])->exists() && throw new Refusal('This person helps already. Change that list.');
            $help = HomeHelp::create(['account_id' => $account->id, 'person_id' => $person->id, 'phone_index' => $phone->index(), 'helper' => ['name' => $helper['name'], 'phone' => (string) $phone], 'call' => $call, 'starts_on' => $today->toDateString(), 'ends_on' => $until]);
            $this->write($help, $tasks, $today->toDateString());
            $this->events->add($account, 'home_given', ['helper' => $helper['name'], 'person' => $person->first_name]);
            // Only a first name and a link: who gets a wrong message learns nothing.
            $this->messenger->fromHq('home_help', ['name' => $person->first_name, 'link' => route('me.home')], (string) $phone, "home:{$help->id}");

            return $help;
        });
    }

    /** @return list<array<string, mixed>> Everything that is kept, for the download of the patient */
    public function export(Account $account): array
    {
        return array_values(HomeHelp::query()->with(['person', 'tasks'])->where('account_id', $account->id)->oldest()->get()->map(fn (HomeHelp $h): array => [
            'person' => $h->person->first_name, 'helper' => $h->helper, 'from' => $h->starts_on, 'until' => $h->ends_on, 'state' => $h->state,
            'tasks' => $h->tasks->map(fn (HomeTask $t): array => ['what' => $t->what, 'times' => $t->times, 'from' => $t->from_on, 'until' => $t->until_on])->all(),
            'done' => HomeTick::query()->where('help_id', $h->id)->orderBy('id')->get()->map(fn (HomeTick $t): array => ['what' => $h->tasks->firstWhere('id', $t->task_id)?->what, 'day' => $t->day, 'time' => $t->time, 'state' => $t->state, 'note' => $t->note])->all(),
        ])->all());
    }

    /** @param  list<TaskSaid>  $tasks */
    public function change(Account $account, string $id, string $until, array $tasks): void
    {
        DB::transaction(function () use ($account, $id, $until, $tasks): void {
            $help = HomeHelp::query()->where('account_id', $account->id)->lockForUpdate()->findOrFail($id);
            $today = $this->country()->today();
            in_array($help->now($today->toDateString()), ['asked', 'on'], true) || throw new Refusal('This list has ended. Make a new one.');
            $this->checkEnd($until, $today);
            $help->update(['ends_on' => $until]);
            $this->write($help, $tasks, $today->toDateString());
            $this->events->add($account, 'home_changed', ['helper' => $help->helper['name']]);
        });
    }

    public function answer(Account $account, string $id, bool $yes): void
    {
        $help = HomeHelp::query()->where(['phone_index' => $account->phone_index, 'state' => 'asked'])->findOrFail($id);
        $help->update(['state' => $yes ? 'on' : 'refused', 'helper_id' => $account->id]);
        $this->events->add($help->account, $yes ? 'home_yes' : 'home_no', ['helper' => $help->helper['name']]);
    }

    /** By the patient or by who helps, at once and without a reason. */
    public function stop(Account $account, string $id): void
    {
        $help = HomeHelp::query()->whereIn('state', ['asked', 'on'])->where(fn ($q) => $q->where('account_id', $account->id)->orWhere('helper_id', $account->id))->findOrFail($id);
        $patient = $help->account_id === $account->id;
        $help->update(['state' => 'stopped', 'stopped_at' => now(), 'stopped_by' => $patient ? 'patient' : 'helper']);
        $this->events->add($help->account, $patient ? 'home_stopped' : 'home_left', ['helper' => $help->helper['name']]);
    }

    /** The phone number has a new owner: what the old one gave or got ends. */
    public function stopAll(Account $account): void
    {
        HomeHelp::query()->whereIn('state', ['asked', 'on'])->where(fn ($q) => $q->where('account_id', $account->id)->orWhere('helper_id', $account->id)->orWhere('phone_index', $account->phone_index))->update(['state' => 'stopped', 'stopped_at' => now()]);
    }

    /** Can come hours later, from a phone without internet. The key makes sure that it counts once. */
    public function tick(Account $account, string $id, string $taskId, string $day, string $time, string $state, string $note, string $key, Carbon $at): void
    {
        $help = HomeHelp::query()->where('helper_id', $account->id)->whereIn('state', ['on', 'stopped'])->findOrFail($id);

        if (HomeTick::query()->where('key', $key)->exists()) {
            return;
        }

        // The clock of a phone can be wrong.
        $at = $at->isFuture() ? now() : $at;
        $today = $this->country()->today()->toDateString();
        $help->stopped_at !== null && $at->gte($help->stopped_at) && throw new Refusal('This list was stopped. Thank you for your help.');
        ($day <= $today && $day >= $this->country()->today()->subDays((int) $this->rules['lateDays'])->toDateString()) || throw new Refusal('This day is over. Tell the family what happened.');
        $task = $help->tasks()->findOrFail($taskId);
        ($day >= $help->starts_on && $day <= $help->ends_on && $task->isOn($day) && in_array($time, $task->times, true)) || throw new Refusal('This does not stand on the list of that day any more. Look at the list again.');
        HomeTick::create(['help_id' => $help->id, 'task_id' => $task->id, 'key' => $key, 'day' => $day, 'time' => $time, 'state' => $state, 'note' => $note === '' ? null : $note, 'at' => $at]);
    }

    /** @return array<string, mixed> */
    private function open(HomeHelp $help, Account $account, string $today): array
    {
        if ($help->state === 'on' && $help->looked_on !== $today) {
            $help->update(['looked_on' => $today]);
            $this->events->add($help->account, 'home_looked', ['helper' => $help->helper['name']]);
        }

        // Before the yes: who asks, and for how long. Not yet what.
        return $help->state === 'on' ? $this->show($help, $today, false) : ['id' => $help->id, 'person' => $help->person->first_name, 'state' => 'asked', 'until' => $help->ends_on, 'call' => null, 'tasks' => [], 'days' => []];
    }

    /** @return array<string, mixed> */
    private function show(HomeHelp $help, string $today, bool $forPatient): array
    {
        $first = Carbon::parse($today)->subDays($forPatient ? 6 : 1)->toDateString();
        // The newest line counts.
        $ticks = HomeTick::query()->where('help_id', $help->id)->where('day', '>=', $first)->orderBy('id')->get()->keyBy(fn (HomeTick $t): string => "{$t->task_id} {$t->day} {$t->time}");
        $zone = $this->country()->timezone;
        $days = [];

        for ($day = Carbon::parse($today); $day->toDateString() >= max($first, $help->starts_on); $day->subDay()) {
            $iso = $day->toDateString();
            $rows = [];

            foreach (array_keys($this->rules['times']) as $time) {
                foreach ($help->tasks as $task) {
                    if (! $task->isOn($iso) || ! in_array($time, $task->times, true) || $iso > $help->ends_on) {
                        continue;
                    }

                    $tick = $ticks->get("{$task->id} {$iso} {$time}");
                    $rows[] = ['task' => $task->id, 'what' => $task->what, 'medicine' => $task->medicine, 'time' => $time, 'state' => $tick?->state, 'note' => $tick?->note, 'at' => $tick?->at->copy()->setTimezone($zone)->format('H:i')];
                }
            }

            $days[] = ['day' => $iso, 'rows' => $rows];
        }

        return [
            'id' => $help->id, 'personId' => $forPatient ? $help->person_id : null, 'person' => $help->person->first_name, 'state' => $help->now($today), 'until' => $help->ends_on, 'call' => $help->call, 'helper' => $forPatient ? $help->helper : null, 'looked' => $forPatient ? $help->looked_on : null,
            'tasks' => array_values($help->tasks->filter(fn (HomeTask $t): bool => $t->until_on === null)->map(fn (HomeTask $t): array => ['id' => $t->id, 'what' => $t->what, 'medicine' => $t->medicine, 'times' => $t->times, 'days' => $t->days])->all()),
            'days' => $days,
        ];
    }

    /**
     * A task that stays the same keeps its ticks. A changed one ends today, and the new one begins.
     *
     * @param  list<TaskSaid>  $tasks
     */
    private function write(HomeHelp $help, array $tasks, string $today): void
    {
        $tasks === [] && throw new Refusal('Write down at least one thing to do.');
        count($tasks) <= $this->rules['mostTasks'] || throw new Refusal('Twenty things are the most.');
        $mark = fn (array $t): string => json_encode([$t['what'], $t['medicine'], $t['times'], $t['days']], JSON_THROW_ON_ERROR);
        $new = [];

        foreach ($tasks as $task) {
            $new[$mark($task)] = $task;
        }

        foreach ($help->tasks()->whereNull('until_on')->get() as $old) {
            $key = $mark(['what' => $old->what, 'medicine' => $old->medicine, 'times' => $old->times, 'days' => $old->days]);

            if (isset($new[$key])) {
                unset($new[$key]);

                continue;
            }

            // Taken off today: from now on it does not stand there, also not for the rest of the day.
            $old->update(['until_on' => Carbon::parse($today)->subDay()->toDateString()]);
        }

        foreach ($new as $task) {
            HomeTask::create([...$task, 'help_id' => $help->id, 'from_on' => $today]);
        }
    }

    private function checkEnd(string $until, Carbon $today): void
    {
        $until >= $today->toDateString() || throw new Refusal('The last day must be still to come.');
        $until <= $today->copy()->addDays((int) $this->rules['mostDays'])->toDateString() || throw new Refusal("A list runs for {$this->rules['mostDays']} days at most. You can make it longer at any time.");
    }

    private function country(): Country
    {
        return Country::of(config()->string('platform.country'));
    }
}
