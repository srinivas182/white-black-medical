<?php

declare(strict_types=1);

namespace App\Country;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Free days that are not each year: an election, a day of mourning, or a feast that follows the moon.
 * One person types it with its source, another one checks it. Only then it counts. The days of each year stay in countries.json.
 */
final class FreeDays
{
    /** @var array<string, array<string, string>> */
    private array $known = [];

    public function __construct(private readonly ActivityLog $log) {}

    public function on(string $country, string $day): ?string
    {
        return ($this->known[$country] ??= DB::table('extra_free_days')->where('country', $country)->whereNotNull('checked_at')->whereNull('off_at')->pluck('title', 'day')->all())[$day] ?? null;
    }

    /** @return list<array{id: string, day: string, title: string, source: string, by: string, checked: ?string, mine: bool}> */
    public function list(string $country, HqMember $me): array
    {
        return array_values(DB::table('extra_free_days')->where('country', $country)->whereNull('off_at')->where('day', '>=', Country::of($country)->today()->subDays(30)->toDateString())->orderBy('day')->orderBy('id')->limit(60)->get()
            ->map(fn (stdClass $d): array => ['id' => $d->id, 'day' => $d->day, 'title' => $d->title, 'source' => $d->source, 'by' => $d->by, 'checked' => $d->checked_by, 'mine' => $d->made_by === $me->id])->all());
    }

    public function add(string $country, string $day, string $title, string $source, HqMember $me): void
    {
        $of = Country::all()[$country] ?? abort(404);
        $of->holiday($day) === null || throw new Refusal('This day is free already.');
        DB::transaction(function () use ($country, $day, $title, $source, $me): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["free-days-{$country}"]);
            DB::table('extra_free_days')->where(['country' => $country, 'day' => $day])->whereNull('off_at')->exists() && throw new Refusal('This day stands on the list already. It waits for a second person.');
            DB::table('extra_free_days')->insert(['id' => (string) str()->uuid(), 'country' => $country, 'day' => $day, 'title' => $title, 'source' => $source, 'made_by' => $me->id, 'by' => $me->name, 'created_at' => now()]);
            $this->log->hq($me, 'country.freeday', ['country' => $country, 'day' => $day]);
        });
    }

    public function check(string $country, string $id, HqMember $me): void
    {
        $d = $this->open($country, $id);
        $d->checked_at === null || throw new Refusal('It is checked already.');
        $d->made_by !== $me->id || throw new Refusal('You have typed it. Another person has to look at the source.');
        DB::table('extra_free_days')->where('id', $id)->whereNull('checked_at')->update(['checked_id' => $me->id, 'checked_by' => $me->name, 'checked_at' => now()]);
        $this->known = [];
        $this->log->hq($me, 'country.freeday-checked', ['country' => $country, 'day' => $d->day]);
    }

    public function off(string $country, string $id, HqMember $me): void
    {
        $d = $this->open($country, $id);
        DB::table('extra_free_days')->where('id', $id)->update(['off_at' => now(), 'off_by' => $me->name]);
        $this->known = [];
        $this->log->hq($me, 'country.freeday-off', ['country' => $country, 'day' => $d->day]);
    }

    private function open(string $country, string $id): stdClass
    {
        return DB::table('extra_free_days')->where(['country' => $country, 'id' => $id])->whereNull('off_at')->first() ?? abort(404);
    }
}
