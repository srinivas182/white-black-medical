<?php

declare(strict_types=1);

namespace App\CountryCell;

use App\Country\Country;
use App\Country\CountryKit;
use App\Identity\HqMember;
use App\Watch\WatchReport;

/** How far a country is on its way to an own cell with real people. It opens nothing: that stays with two people on the page Launch. */
final readonly class CellPath
{
    public function __construct(private CellRules $rules, private CountryKit $kit, private DataPlaces $places, private CountryPack $pack, private WatchReport $watch) {}

    /** @return array<string, mixed> */
    public function page(string $code, HqMember $me): array
    {
        $title = $this->kit->names()[$code] ?? abort(404);
        $kit = $this->kit->page($code);
        $places = $this->places->page($code, $me);
        $own = Country::here()->code === $code;
        $test = isset(Country::all()[$code]) && Country::of($code)->test;
        $all = $this->watch->cells();
        // The test cell has made-up people. It is not where a country lives.
        $cells = array_values(array_filter($all, fn (array $c): bool => $c['country'] === $code && (! $c['test'] || $test)));
        $words = $this->words($code, $kit, $places, $cells, $all[0]);

        return [
            'code' => $code, 'title' => $title, 'test' => $test, 'own' => $own, 'here' => $all[0]['name'],
            'steps' => array_map(fn (array $s): array => [...$s, 'done' => $words[$s['key']][0], 'words' => $words[$s['key']][1]], $this->rules->steps),
            'checked' => $kit['checked'], 'points' => count($kit['points']), 'rule' => $places['rule'],
            // Each cell answers for itself.
            'flows' => $own ? $places['flows'] : null,
            'cells' => array_map(fn (array $c): array => ['name' => $c['name'], 'title' => $c['title'], 'own' => $c['own'], 'place' => $c['place'], 'version' => $c['version'], 'state' => $c['state'], 'same' => $c['kit'] === null ? null : $c['kit'] === $all[0]['kit'], 'places' => $c['places'], 'open' => $c['open']], $cells),
            'pack' => $own ? $this->pack->waits($code, $me) : null, 'last' => $own ? $this->pack->last($code) : null,
            // Also a cell of another country: there it was prepared, before this one existed.
            'others' => $own ? array_values(array_map(fn (array $c): array => ['name' => $c['name'], 'title' => $c['title'], 'same' => $c['country'] === $code && $c['kit'] === $all[0]['kit']], array_filter($all, fn (array $c): bool => ! $c['own'] && ! $c['test'] && in_array($c['state'], ['works', 'trouble'], true)))) : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $kit
     * @param  array{rule: array{now: ?array<string, mixed>, waits: ?array<string, mixed>}, flows: list<array<string, mixed>>}  $places
     * @param  list<array<string, mixed>>  $cells
     * @param  array<string, mixed>  $me
     * @return array<string, array{bool, string}>
     */
    private function words(string $code, array $kit, array $places, array $cells, array $me): array
    {
        $live = array_values(array_filter($cells, fn (array $c): bool => $c['own'] || in_array($c['state'], ['works', 'trouble'], true)));
        // Of a cell that is silent nobody knows if it is ready.
        $quiet = implode(', ', array_column(array_udiff($cells, $live, fn (array $a, array $b): int => strcmp($a['name'], $b['name'])), 'title'));
        $quiet = $quiet === '' ? '' : "Not heard: {$quiet}";
        $not = fn (callable $ok): array => array_values(array_map(fn (array $c): string => $c['title'], array_filter($live, fn (array $c): bool => ! $ok($c))));
        $each = function (callable $ok, string $yes) use ($live, $not, $quiet): array {
            $left = $not($ok);

            return match (true) {
                $live === [] => [false, 'There is no cell yet'], $left !== [] => [false, 'Not yet: '.implode(', ', $left)], $quiet !== '' => [false, $quiet], default => [true, $yes],
            };
        };
        $rule = $places['rule']['now'];
        // Compared with each other, not with this cell: this one may work in another country.
        $marks = array_values(array_unique(array_map(fn (array $c): string => (string) $c['kit'], $live)));

        return [
            'program' => [isset(Country::all()[$code]), isset(Country::all()[$code]) ? 'In version '.$me['version'] : 'Not yet'],
            'kit' => [$kit['checked'] === count($kit['points']), "{$kit['checked']} of ".count($kit['points'])],
            'rule' => [$rule !== null, $rule === null ? ($places['rule']['waits'] === null ? 'Nobody has written it' : 'Waits for a second person') : $this->rules->rules[$rule['answer']]],
            'cell' => $live === [] ? [false, $cells === [] ? 'There is none' : 'Not heard'] : [true, implode(', ', array_map(fn (array $c): string => $c['title'].($c['place'] === null || $c['place'] === '' ? '' : " ({$c['place']})"), $live))],
            'carried' => match (true) {
                $live === [] => [false, 'There is no cell yet'], $quiet !== '' => [false, $quiet], count($live) === 1 => [true, 'It is the only one'], in_array('', $marks, true) => [false, 'A cell with an older program does not say it'], count($marks) === 1 => [true, count($live).' cells know the same'], default => [false, 'They do not know the same'],
            },
            'places' => $each(fn (array $c): bool => $c['places'] === true, 'All lines are checked'),
            'version' => $each(fn (array $c): bool => $c['version'] === $me['version'], (string) $me['version']),
            'yes' => $each(fn (array $c): bool => $c['open'] === true, 'The first door is open'),
        ];
    }
}
