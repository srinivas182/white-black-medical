<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\PaperDesk;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardGap;
use App\Wards\WardLate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A night without network, half typed in, an older one that is finished, and two practices. Everything is made up. After DemoWards. */
final readonly class DemoWardPaper
{
    public function __construct(private Updates $updates, private PaperDesk $desk) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => PaperDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $ward = Ward::query()->where('name', 'Ward A')->first();

        if ($ward === null) {
            return;
        }

        $team = StaffMember::query()->where('status', 'active')->orderBy('id')->get();
        $grace = $team->firstWhere('name', 'Sister Grace Moloi') ?? $owner;
        $zulu = $team->firstWhere('name', 'Dr Themba Zulu') ?? $owner;
        $key = fn (): string => (string) str()->uuid();
        $this->desk->number('Doctor at night (made up)', '1201', $key(), $owner);
        $this->desk->number('Emergency team of the house (made up)', '555', $key(), $owner);
        $this->desk->number('Technical service (made up)', '1300', $key(), $owner);
        $this->desk->rule(90, 'Made-up example: nursing lead', $key(), $owner);
        $today = $country->today();
        $drill = fn (string $w, int $ago, array $steps, int $minutes, string $words) => $this->desk->drill(['ward' => $w, 'day' => $today->copy()->subDays($ago)->toDateString(), 'people' => [$grace->id, $zulu->id], 'steps' => array_values(array_map(strval(...), $steps)), 'minutes' => $minutes, 'words' => $words, 'key' => $key()], $centre, $owner);
        $drill($ward->id, 40, ['open', 'print', 'phone', 'write', 'type', 'shred'], 4, 'Made-up example: all of it worked. The printer needs its own power line.');
        $other = Ward::query()->where('name', 'Ward B')->value('id');
        $other === null ?: $drill((string) $other, 120, ['open', 'phone', 'write'], 11, 'Made-up example: the printer had no paper, and nobody knew the code. We put paper beside it.');

        // Older, and finished. What is on paper from then is long gone, so its line is written straight away.
        $this->desk->finish($this->time($ward->id, now()->subDays(33)->subHours(2), now()->subDays(33), 'power', $centre, $grace)->id, 'Made-up example: the list was ready in time.', $centre, $owner);

        $gap = $this->time($ward->id, now()->subHours(3), now()->subMinutes(30), 'network', $centre, $grace);
        $stays = PaperDesk::people($gap);
        $line = fn (Stay $s, string $kind, string $words, int $minutes, StaffMember $by) => $this->desk->late($gap->id, ['stay' => $s->id, 'kind' => $kind, 'task' => null, 'words' => $words, 'at' => now()->subMinutes($minutes)->startOfMinute(), 'by' => $by->id, 'key' => $key()], $centre, $grace);

        if ($stays->isEmpty()) {
            return;
        }

        /** @var Stay $first */
        $first = $stays->first();
        $line($first, 'seen', 'Made-up example: slept quietly', 150, $grace);
        $line($first, 'call', 'Made-up example: told that he is thirsty. May drink', 95, $zulu);
        $line($first, 'care', 'Made-up example: washed, clean bed', 40, $grace);
        $wrong = WardLate::query()->where('gap_id', $gap->id)->orderByDesc('happened_at')->orderBy('id')->firstOrFail();
        $this->desk->wrong($gap->id, $wrong->id, 'Made-up example: this was the next bed', $key(), $centre, $grace);
        $this->desk->look($gap->id, $first->id, 'in', $key(), $centre, $grace);
        $this->desk->printed($ward->id, $stays->count(), 'kept', now()->subHours(3)->addMinutes(4), $key(), $centre, $grace);
    }

    private function time(string $ward, Carbon $from, Carbon $until, string $why, Centre $centre, StaffMember $me): WardGap
    {
        $made = WardGap::create(['ward_id' => $ward, 'from_at' => $from->copy()->startOfMinute(), 'until_at' => $until->copy()->startOfMinute(), 'why' => $why, 'words' => null, 'made_by' => $me->id, 'key' => (string) str()->uuid()]);

        // Whoever lay there has nothing on paper, in the older one.
        if ($why === 'power') {
            PaperDesk::people($made)->each(fn (Stay $s) => $this->desk->look($made->id, $s->id, 'none', (string) str()->uuid(), $centre, $me));
        }

        return $made;
    }
}
