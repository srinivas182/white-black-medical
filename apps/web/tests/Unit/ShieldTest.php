<?php

declare(strict_types=1);

use App\Reports\Part;
use App\Reports\Shield;

/** @param  array<string, list<string>>  $groups */
function groups(array $groups): array
{
    return array_map(function (array $people): Part {
        $part = new Part;

        foreach ($people as $p) {
            $part->add($p, 1, 0);
        }

        return $part;
    }, $groups);
}

$people = fn (int $n, string $of = 'p'): array => array_map(fn (int $i): string => $of.$i, $n === 0 ? [] : range(1, $n));

beforeEach(function (): void {
    $this->shield = new Shield(10, 5, 10_000);
});

it('hides a small group, and one more so that the sum does not tell it', function () use ($people): void {
    expect($this->shield->hidden(groups(['a' => $people(9, 'a'), 'b' => $people(30, 'b'), 'c' => $people(12, 'c')])))->toBe(['a', 'c'])
        ->and($this->shield->hidden(groups(['a' => $people(10, 'a'), 'b' => $people(30, 'b')])))->toBe([])
        ->and($this->shield->hidden(groups(['a' => [], 'b' => $people(30, 'b')])))->toBe([]);
});

it('goes on until the hidden ones together are enough people', function () use ($people): void {
    // The same three people in both small groups: together they are still three.
    expect($this->shield->hidden(groups(['a' => $people(3), 'b' => $people(3), 'c' => $people(20, 'c'), 'd' => $people(40, 'd')])))->toBe(['a', 'b', 'c'])
        ->and($this->shield->hidden(groups(['a' => $people(6, 'a'), 'b' => $people(6, 'b'), 'c' => $people(20, 'c')])))->toBe(['a', 'b']);
});

it('says nobody, but never one to nine', function () use ($people): void {
    foreach (range(1, 9) as $n) {
        expect($this->shield->mayShow(groups(['a' => $people($n)])['a']))->toBeFalse();
    }

    expect($this->shield->mayShow(new Part))->toBeTrue()->and($this->shield->mayShow(groups(['a' => $people(10)])['a']))->toBeTrue();
});

it('rounds people and money, and leaves things and minutes alone', function (): void {
    expect($this->shield->round(12, 'count'))->toBe(10)->and($this->shield->round(13, 'count'))->toBe(15)->and($this->shield->round(1_234_567, 'money'))->toBe(1_230_000)
        ->and($this->shield->round(13, 'things'))->toBe(13)->and($this->shield->round(13, 'minutes'))->toBe(13)->and($this->shield->round(null, 'count'))->toBeNull();
});

it('never lets a hidden group be worked out from what is shown', function (): void {
    // A thousand made-up tables. With the sum known, the hidden rest is never one to nine people.
    mt_srand(7);

    for ($t = 0; $t < 1000; $t++) {
        $groups = [];

        for ($g = 0; $g < mt_rand(2, 8); $g++) {
            $groups["g{$g}"] = array_map(fn (int $i): string => "p{$g}-{$i}", ($n = mt_rand(0, 25)) === 0 ? [] : range(1, $n));
        }

        $parts = groups($groups);
        $hidden = $this->shield->hidden($parts);
        $rest = new Part;

        foreach ($hidden as $key) {
            $rest->join($parts[$key]);
        }

        $all = new Part;

        foreach ($parts as $part) {
            $all->join($part);
        }

        foreach ($parts as $key => $part) {
            in_array($key, $hidden, true) || expect($this->shield->mayShow($part))->toBeTrue();
        }

        expect($rest->people === [] || count($rest->people) >= 10 || ! $this->shield->mayShow($all))->toBeTrue();
    }
});
