<?php

declare(strict_types=1);

namespace App\Watch;

use App\CellSetup\SetupRules;
use App\Country\Country;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Where the next centre should go, and why. It advises. A person decides, and opens it in the program of that cell.
 *
 * @phpstan-type Place array{cell: ?string, title: string, own: bool, address: ?string, why: string, not: list<array{title: string, why: string}>}
 */
final readonly class NextPlace
{
    public function __construct(private WatchReport $report, private SetupRules $rules) {}

    /** @return Place */
    public function find(): array
    {
        $cells = $this->report->cells();
        $me = $cells[0];
        [$good, $not] = [[], []];

        foreach ($cells as $c) {
            $why = $this->whyNot($c, $me);
            $why === null ? $good[] = $c : $not[] = ['title' => $c['title'], 'why' => $why];
        }

        $share = fn (array $c): int => intdiv(100 * $c['used'], max(1, $c['room']));
        usort($good, fn (array $a, array $b): int => [$share($a), $a['name']] <=> [$share($b), $b['name']]);
        $own = array_values(array_filter($good, fn (array $c): bool => $c['own'] && $share($c) < $this->rules->nearly));
        $best = $own[0] ?? $good[0] ?? null;

        if ($best === null) {
            return ['cell' => null, 'title' => '', 'own' => false, 'address' => null, 'why' => 'No cell is ready for a new centre. Prepare the next one, page Cells.', 'not' => $not];
        }

        $free = $best['room'] - $best['used'];
        $n = fn (int $of): string => number_format($of, 0, '.', ' ');
        $why = "{$n($free)} of {$n($best['room'])} places are free. ".match (true) {
            $best['backupFresh'] === true => "Its last backup is of {$best['backup']}.", $best['backupFresh'] === null => 'We do not know its last backup.', default => 'But it has no fresh backup. Repair that first.'
        };
        ! $best['own'] && $me['used'] !== null && $why .= " This cell is {$share($me)} percent full.";

        return ['cell' => $best['name'], 'title' => $best['title'], 'own' => $best['own'], 'address' => $best['address'], 'why' => $why, 'not' => $not];
    }

    /** When another place is better, a person has to say that it still comes here. */
    public function letHere(Request $request): void
    {
        $place = $this->find();

        if (! $place['own'] && ! $request->boolean('here')) {
            throw ValidationException::withMessages(['here' => $place['cell'] === null ? 'No cell is ready. Say yes below if it still has to come here.' : "{$place['title']} is the better place. Say yes below if it still has to come here."]);
        }
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $me
     */
    private function whyNot(array $c, array $me): ?string
    {
        return match (true) {
            $c['state'] === 'waiting' => 'Never heard yet',
            $c['state'] === 'silent' => 'It is silent',
            $c['test'] !== $me['test'] => $c['test'] ? 'Only for made-up centres' : 'Only for real centres',
            // A cell with an older program does not say its country.
            ! $c['own'] && $c['country'] !== Country::here()->code => $c['country'] === null ? 'We do not know its country' : 'Another country',
            ! $c['samePhones'] => 'People cannot be found there',
            $c['used'] >= $c['room'] => 'It is full',
            $c['state'] === 'trouble' && ! $c['own'] => 'It has an alarm',
            $c['backupFresh'] === false && ! $c['own'] => 'No fresh backup',
            default => null,
        };
    }
}
