<?php

declare(strict_types=1);

namespace App\LocalLab;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Country\CountryKit;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** HQ writes how tests are called in a country. Somebody from a laboratory there reads it, typed by a second person of HQ. */
final readonly class TestNames
{
    public function __construct(private CountryKit $kit, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function page(string $code, HqMember $me): array
    {
        return [
            'code' => $code, 'title' => $this->kit->names()[$code] ?? abort(404), 'today' => Country::here()->today()->toDateString(),
            'tests' => array_values(CountryTest::query()->where('country', $code)->orderByRaw('off_at is not null')->orderByRaw('checked_at is not null')->orderBy('title')->orderBy('id')->limit(500)->get()->map(fn (CountryTest $t): array => [
                'id' => $t->id, 'title' => $t->title, 'names' => $t->names, 'source' => $t->source, 'by' => $t->by, 'mine' => $t->made_by === $me->id, 'state' => $t->off_at !== null ? 'off' : ($t->checked_at === null ? 'waits' : 'used'),
                'checked' => $t->checked_at === null ? null : ['by' => $t->checked_by, 'expert' => $t->expert, 'is' => $t->expert_is, 'on' => $t->read_on],
            ])->all()),
        ];
    }

    /** @param  list<string>  $names */
    public function add(string $code, string $title, array $names, string $source, HqMember $me): void
    {
        isset($this->kit->names()[$code]) || abort(404);
        $names = array_values(array_unique(array_filter($names, fn (string $n): bool => $n !== '' && self::plain($n) !== self::plain($title))));
        DB::transaction(function () use ($code, $title, $names, $source, $me): void {
            $this->oneAtATime($code);
            $mine = array_map(self::plain(...), [$title, ...$names]);

            $this->alone($code, $mine);
            CountryTest::create(['country' => $code, 'title' => $title, 'names' => $names, 'source' => $source, 'made_by' => $me->id, 'by' => $me->name]);
            $this->log->hq($me, 'country.test', ['country' => $code, 'title' => $title]);
        });
    }

    public function check(string $code, string $id, string $expert, string $is, string $on, HqMember $me): void
    {
        DB::transaction(function () use ($code, $id, $expert, $is, $on, $me): void {
            $t = $this->open($code, $id);
            $t->checked_at === null || throw new Refusal('These names are checked already.');
            $t->made_by !== $me->id || throw new Refusal('You have written them. Another person of HQ has to look at them.');
            // Another cell may have brought the same name while this one waited.
            $this->alone($code, array_map(self::plain(...), [$t->title, ...$t->names]), $t->id);
            $t->update(['checked_id' => $me->id, 'checked_by' => $me->name, 'expert' => $expert, 'expert_is' => $is, 'read_on' => $on, 'checked_at' => now()]);
            $this->log->hq($me, 'country.test-checked', ['country' => $code, 'title' => $t->title]);
        });
    }

    public function off(string $code, string $id, HqMember $me): void
    {
        DB::transaction(function () use ($code, $id, $me): void {
            $t = $this->open($code, $id);
            $t->update(['off_at' => now(), 'off_by' => $me->name]);
            $this->log->hq($me, 'country.test-off', ['country' => $code, 'title' => $t->title]);
        });
    }

    /** @return list<string> Every name that means a test here, also those that still wait */
    public static function used(string $code): array
    {
        return array_values(CountryTest::query()->where('country', $code)->whereNull('off_at')->get()->flatMap(fn (CountryTest $t): array => array_map(self::plain(...), [$t->title, ...$t->names]))->all());
    }

    /** "F.B.C." and "fbc" are the same name. */
    public static function plain(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name));
    }

    /**
     * One name for two tests is how the wrong one gets ordered.
     *
     * @param  list<string>  $names
     */
    private function alone(string $code, array $names, ?string $but = null): void
    {
        foreach (CountryTest::query()->where('country', $code)->whereNull('off_at')->when($but !== null, fn ($q) => $q->whereKeyNot($but))->get() as $t) {
            $twice = array_intersect($names, array_map(self::plain(...), [$t->title, ...$t->names]));
            $twice === [] || throw ValidationException::withMessages([$but === null ? 'names' : 'expert' => '"'.reset($twice)."\" stands with {$t->title} already. One name may mean only one test."]);
        }
    }

    private function open(string $code, string $id): CountryTest
    {
        return CountryTest::query()->where('country', $code)->whereNull('off_at')->lockForUpdate()->findOrFail($id);
    }

    private function oneAtATime(string $code): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["country-tests-{$code}"]);
    }
}
