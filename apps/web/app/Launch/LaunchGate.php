<?php

declare(strict_types=1);

namespace App\Launch;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Nobody goes live alone, and nobody by mistake: a door opens when its list is true and two people have said yes. One person can stop. */
final readonly class LaunchGate
{
    public function __construct(private LaunchRules $rules, private LaunchList $list, private ActivityLog $log) {}

    /**
     * @return array{checks: list<array<string, mixed>>, doors: list<array<string, mixed>>}
     */
    public function page(Request $request, HqMember $me): array
    {
        $signs = $this->signs();
        $checks = $this->list->all($request, ['pilot' => $this->since('pilot', $signs), 'web' => $this->since('web', $signs)]);
        $doors = [];
        $before = true;

        foreach ($this->rules->doors as $d) {
            $own = array_values(array_filter($checks, fn (array $c): bool => $c['door'] === $d['key']));
            $done = count(array_filter($own, fn (array $c): bool => $c['done']));
            [$yes, $stop] = $signs[$d['key']] ?? [[], null];
            $since = $this->since($d['key'], $signs);
            $doors[] = [
                'key' => $d['key'], 'title' => $d['title'], 'note' => $d['note'], 'open' => $since !== null, 'since' => $since === null ? null : $this->time($since), 'says' => $since === null ? $d['shut'] : $d['open'], 'done' => $done, 'of' => count($own),
                'yes' => array_map(fn (stdClass $s): array => ['name' => (string) $s->by, 'at' => $this->time(new Carbon((string) $s->created_at))], $yes), 'needs' => $this->rules->yes,
                'stopped' => $stop === null ? null : ['by' => (string) $stop->by, 'at' => $this->time(new Carbon((string) $stop->created_at)), 'words' => (string) $stop->words],
                'waits' => $since !== null ? null : (! $before ? 'The door before this one is not open yet.' : ($done < count($own) ? 'The list is not finished.' : null)),
                'mine' => in_array($me->id, array_map(fn (stdClass $s): string => (string) $s->hq_member_id, $yes), true),
                'fell' => $since === null ? [] : array_column(array_filter($own, fn (array $c): bool => ! $c['done']), 'title'),
            ];
            $before = $since !== null;
        }

        return ['checks' => $checks, 'doors' => $doors];
    }

    public function yes(string $door, Request $request, HqMember $me): bool
    {
        return DB::transaction(function () use ($door, $request, $me): bool {
            // Two people in the same second come after each other.
            DB::select("select pg_advisory_xact_lock(hashtext('launch'))");
            $now = array_column($this->page($request, $me)['doors'], null, 'key')[$door] ?? abort(404);
            $now['open'] && throw new Refusal('This door is open already.');
            $now['waits'] !== null && throw new Refusal($now['waits'].' Nobody can say yes before.');
            $now['mine'] && throw new Refusal('You have said yes already. Now somebody else has to.');
            $this->write($door, 'yes', null, $me);

            return $this->isOpen($door);
        });
    }

    /** One person is enough. What runs goes on: centres that are open keep working. */
    public function stop(string $door, string $why, HqMember $me): void
    {
        DB::transaction(function () use ($door, $why, $me): void {
            DB::select("select pg_advisory_xact_lock(hashtext('launch'))");
            in_array($door, array_column($this->rules->doors, 'key'), true) || abort(404);
            ($this->signs()[$door][0] ?? []) === [] && throw new Refusal('Nobody has said yes here, so there is nothing to stop.');
            $this->write($door, 'stop', $why, $me);
        });
    }

    /** This door and all doors before it. */
    public function isOpen(string $door): bool
    {
        return $this->since($door, $this->signs()) !== null;
    }

    /** Before a centre is opened on the live system. On test systems the doors stop nobody. */
    public function letCentreIn(): void
    {
        if (! config()->boolean('platform.launch_gate')) {
            return;
        }

        DB::select("select pg_advisory_xact_lock(hashtext('launch'))");
        $this->isOpen('pilot') || throw new Refusal('We are not live yet. Two people have to say yes first: open Launch.');
        ! $this->isOpen('web') && Centre::query()->whereNull('practice_of')->whereNotIn('status', ['trying', 'retired'])->count() >= $this->rules->pilotCentres && throw new Refusal('Only the first centre is open now. For more, two people have to say yes to the website: open Launch.');
    }

    /** @return array<string, array{list<stdClass>, ?stdClass}> Each door: who said yes since the last stop, and that stop */
    private function signs(): array
    {
        $found = [];

        foreach (DB::table('launch_signs')->orderBy('id')->get() as $s) {
            $found[$s->door] ??= [[], null];
            $s->kind === 'stop' ? $found[$s->door] = [[], $s] : $found[$s->door][0][] = $s;
        }

        return $found;
    }

    /** @param  array<string, array{list<stdClass>, ?stdClass}>  $signs */
    private function since(string $door, array $signs): ?Carbon
    {
        foreach ($this->rules->doors as $d) {
            $last = ($signs[$d['key']][0] ?? [])[$this->rules->yes - 1] ?? null;

            if ($last === null) {
                return null;
            }

            if ($d['key'] === $door) {
                return new Carbon((string) $last->created_at);
            }
        }

        return null;
    }

    private function write(string $door, string $kind, ?string $words, HqMember $me): void
    {
        DB::table('launch_signs')->insert(['door' => $door, 'kind' => $kind, 'words' => $words, 'hq_member_id' => $me->id, 'by' => $me->name, 'created_at' => now()]);
        $this->log->hq($me, "launch.{$kind}", ['door' => $door]);
    }

    private function time(Carbon $at): string
    {
        return $at->copy()->setTimezone(Country::zone())->format('j M Y, H:i');
    }
}
