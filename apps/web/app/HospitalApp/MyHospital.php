<?php

declare(strict_types=1);

namespace App\HospitalApp;

use App\BeforeOperation\MyOperation;
use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Country\Country;
use App\FamilySays\MySays;
use App\GoingHome\MyGoingHome;
use App\HospitalDay\MyHospitalDay;
use App\Identity\Account;
use App\OwnPart\MyMoney;
use App\StayMedicines\MyMedicines;
use App\Updates\Updates;
use App\Wards\MyFamilyNews;
use App\Wards\MyStays;

/**
 * Everything about a stay on one page: before, in and after the hospital.
 * It keeps nothing of its own. Every part asks the service that owns it, so both can never say different things.
 */
final readonly class MyHospital
{
    public function __construct(private LinkedFiles $files, private Updates $updates, private AppRules $rules) {}

    /** @return array{on: bool, now: ?string, next: ?array<string, mixed>, here: ?array<string, mixed>, parts: list<array{key: string, when: string, open: int}>, asks: list<array<string, mixed>>, emergency: list<array{title: string, number: string}>} */
    public function page(Account $account): array
    {
        $country = $this->country($account);

        if ($country === null) {
            return ['on' => false, 'now' => null, 'next' => null, 'here' => null, 'parts' => [], 'asks' => [], 'emergency' => []];
        }

        ['rows' => $stays, 'now' => $costs] = app(MyStays::class)->page($account);
        $planned = array_values(array_filter($stays, fn (array $r): bool => $r['state'] === 'planned'));
        $operations = app(MyOperation::class)->page($account)['rows'];
        $days = app(MyHospitalDay::class)->page($account)['rows'];
        $home = app(MyGoingHome::class);
        $homes = $home->page($account)['rows'];
        $says = app(MySays::class)->page($account);
        $inside = $days !== [] || $costs !== [];
        $family = app(MyFamilyNews::class)->now($account);
        $medicines = app(MyMedicines::class)->many($account);
        $money = app(MyMoney::class)->waits($account);
        $now = match (true) {
            $inside => 'inside', $planned !== [] || $operations !== [] => 'before', $homes !== [] || $medicines > 0 => 'after', default => null,
        };
        $me = $account->people()->where('relation', 'self')->first()?->first_name;
        $parts = [];
        $add = function (bool $there, string $key, string $when, int $open) use (&$parts): void {
            $there && $parts[] = ['key' => $key, 'when' => $when, 'open' => $open];
        };
        $add($planned !== [], 'stay', 'before', count(array_filter($planned, fn (array $r): bool => ! $r['ready'])));
        $add($operations !== [], 'operation', 'before', count(array_filter($operations, fn (array $r): bool => ! $r['ready'] && ! $r['no'])));
        $add($days !== [], 'day', 'inside', count(array_filter(array_merge(...array_column($days, 'needs')), fn (array $n): bool => ! $n['done'])));
        $add($family !== null, 'family', $inside ? 'inside' : 'before', $family === 0 ? 1 : 0);
        $add($costs !== [], 'costs', 'inside', 0);
        $add($medicines > 0, 'medicines', $inside ? 'inside' : 'after', 0);
        $add($homes !== [], 'home', 'after', $homes === [] ? 0 : (int) $home->fresh($account));
        $answers = count(array_filter($says['rows'], fn (array $r): bool => $r['answer'] !== null && $this->isFresh($r['answer']['at'], $country)));
        $add($says['places'] !== [] || $says['rows'] !== [], 'says', 'after', $answers);
        $add($money !== null, 'money', 'after', (int) $money);
        $next = $planned[0] ?? $operations[0] ?? null;
        $here = $days[0] ?? $costs[0] ?? null;

        return [
            'on' => true, 'now' => $now,
            'next' => $next === null ? null : ['who' => self::who($next, $me), 'centre' => $next['centre'], 'day' => $next['day'], 'time' => $next['time'] ?? null],
            'here' => $here === null ? null : ['who' => self::who($here, $me), 'centre' => $here['centre']],
            'parts' => $parts, 'asks' => $this->asks($me, $operations, $days, $homes, $says['rows']), 'emergency' => $country->emergency,
        ];
    }

    /** @return ?array{now: ?string, open: int, answers: int} One button for the first page. Null: the single buttons stay */
    public function button(Account $account): ?array
    {
        $country = $this->country($account);

        if ($country === null) {
            return null;
        }

        $page = $this->page($account);

        // Somebody who has nothing to do with a hospital does not see the word.
        return $page['now'] === null && $page['asks'] === [] ? null : [
            'now' => $page['now'], 'open' => count(array_filter($page['parts'], fn (array $p): bool => $p['open'] > 0 && ! in_array($p['key'], ['day', 'family', 'money'], true))),
            'answers' => count(array_filter($page['asks'], fn (array $a): bool => $a['answer'] !== null && $this->isFresh($a['answer']['at'], $country))),
        ];
    }

    /**
     * Every question of this person in one list, with the answers.
     *
     * @param  list<array<string, mixed>>  $operations
     * @param  list<array<string, mixed>>  $days
     * @param  list<array<string, mixed>>  $homes
     * @param  list<array<string, mixed>>  $says
     * @return list<array<string, mixed>>
     */
    private function asks(?string $me, array $operations, array $days, array $homes, array $says): array
    {
        $all = [];
        $line = fn (string $when, array $r, array $a, ?array $answer): array => ['id' => "{$when}/{$a['id']}", 'when' => $when, 'who' => self::who($r, $me), 'centre' => $r['centre'], 'words' => $a['words'], 'at' => $a['at'], 'answer' => $answer === null ? null : ['words' => $answer['words'], 'by' => $answer['by'] ?? null, 'at' => $answer['at']]];

        foreach ($operations as $r) {
            array_push($all, ...array_map(fn (array $a): array => $line('before', $r, $a, $a['reply']), $r['asks']));
        }

        foreach ($days as $r) {
            array_push($all, ...array_map(fn (array $a): array => $line('inside', $r, $a, $a['answer']), $r['questions']));
        }

        foreach ($homes as $r) {
            array_push($all, ...array_map(fn (array $a): array => $line('after', $r, $a, $a['reply']), $r['asks']));
        }

        // The same question hangs on every page for home of a stay.
        $all = array_values(array_column($all, null, 'id'));
        array_push($all, ...array_map(fn (array $r): array => $line('said', $r, $r, $r['answer']), $says));
        usort($all, fn (array $a, array $b): int => [$b['answer']['at'] ?? $b['at'], $b['id']] <=> [$a['answer']['at'] ?? $a['at'], $a['id']]);

        return array_slice($all, 0, $this->rules->number('mostAsks'));
    }

    /**
     * Null: it is about the person who holds the phone.
     *
     * @param  array<string, mixed>  $row
     */
    private static function who(array $row, ?string $me): ?string
    {
        return ! isset($row['who']) || ($row['self'] ?? false) || $row['who'] === $me ? null : (string) $row['who'];
    }

    private function isFresh(string $at, Country $country): bool
    {
        return $at >= now()->setTimezone($country->timezone)->subHours($this->rules->number('freshHours'))->format('Y-m-d H:i');
    }

    /** The country of the first centre that has it. Null: none has */
    private function country(Account $account): ?Country
    {
        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(MyStays::sees(...)) as $link) {
            $found = $this->files->inside($link, fn (Centre $centre): ?Country => $this->updates->has(AppRules::UPDATE, $centre) ? Country::of($centre->country) : null);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
