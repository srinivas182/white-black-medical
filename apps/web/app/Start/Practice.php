<?php

declare(strict_types=1);

namespace App\Start;

use App\Activity\Activity;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Security\CentreKeys;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

/** A second centre with made-up patients for the team of one centre. Real files are never part of it. */
final readonly class Practice
{
    public const string UPDATE = 'practice';

    public function __construct(private CentreContext $context, private CentreKeys $keys, private PracticeFill $filler, private StartRules $rules, private ActivityLog $log) {}

    /** Called outside any centre. The person comes in with the own name and the own roles. */
    public function open(Centre $real, PracticePerson $me): Centre
    {
        return DB::transaction(function () use ($real, $me): Centre {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["practice:{$real->id}"]);
            $practice = Centre::query()->where(['practice_of' => $real->id, 'status' => 'practice'])->first() ?? $this->make($real);
            $practice->package === $real->package && $practice->news_pace === $real->news_pace || $practice->update(['package' => $real->package, 'news_pace' => $real->news_pace]);
            $this->context->run($practice->id, function () use ($me): void {
                $here = StaffMember::query()->where('account_id', $me->accountId)->first() ?? new StaffMember(['account_id' => $me->accountId, 'first_opened_at' => now()]);
                $here->fill(['name' => $me->name, 'phone' => $me->phone, 'roles' => $me->roles, 'status' => 'active'])->save();
                $this->filler->hours($here);
                $this->log->centre($here, 'centre.entered');
            });

            return $practice;
        });
    }

    /** Everything new. The key of the old one is thrown away, so nobody can read any more what somebody typed there. */
    public function fresh(Centre $real, PracticePerson $me): Centre
    {
        DB::transaction(function () use ($real): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["practice:{$real->id}"]);
            Centre::query()->where(['practice_of' => $real->id, 'status' => 'practice'])->update(['status' => 'retired', 'locked_key' => '']);
        });

        return $this->open($real, $me);
    }

    public function freshToday(Centre $real): int
    {
        return Centre::query()->where(['practice_of' => $real->id, 'status' => 'retired'])->where('updated_at', '>=', now()->subDay())->count();
    }

    /**
     * Called inside the practice centre. What somebody did there is in its log.
     *
     * @return array{tasks: list<array<string, mixed>>, people: list<array{name: string, done: int}>, since: string, of: int}
     */
    public function page(Centre $practice, StaffMember $me): array
    {
        $team = StaffMember::query()->where('status', 'active')->whereNotNull('first_opened_at')->pluck('name', 'id');
        $did = Activity::query()->whereIn('staff_member_id', $team->keys())->whereIn('action', array_merge(...array_column($this->rules->tasks, 'actions')))->get(['staff_member_id', 'centre_id', 'action'])->groupBy('staff_member_id');
        $has = fn (string $person, array $task): bool => ($did->get($person) ?? collect())->whereIn('action', $task['actions'])->isNotEmpty();

        return [
            'tasks' => array_map(fn (array $t): array => ['key' => $t['key'], 'title' => $t['title'], 'who' => $t['who'], 'path' => $t['path'], 'mine' => $has($me->id, $t), 'done' => $team->keys()->contains(fn (string $id): bool => $has($id, $t))], $this->rules->tasks),
            'people' => array_values($team->map(fn (string $name, string $id): array => ['name' => $name, 'done' => count(array_filter($this->rules->tasks, fn (array $t): bool => $has($id, $t)))])->sortByDesc('done')->all()),
            'since' => $practice->created_at->copy()->setTimezone(Country::of($practice->country)->timezone)->toDateString(), 'of' => count($this->rules->tasks),
        ];
    }

    private function make(Centre $real): Centre
    {
        $practice = Centre::create([
            'name' => 'Practice: '.mb_substr($real->name, 0, 100), 'package' => $real->package, 'cell' => $real->cell, 'country' => $real->country, 'news_pace' => $real->news_pace,
            'status' => 'practice', 'practice_of' => $real->id, 'locked_key' => $this->keys->newLockedKey(), 'first_opened_at' => now(),
        ]);
        $this->context->run($practice->id, fn () => $this->filler->fill($practice));

        return $practice;
    }
}
