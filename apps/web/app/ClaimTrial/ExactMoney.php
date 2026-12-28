<?php

declare(strict_types=1);

namespace App\ClaimTrial;

use App\Bills\BillLine;
use App\Bills\OpenBills;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use Illuminate\Support\Collection;

/**
 * Follows the money of claims over the whole way: bill, claim, answer, payment, own part and credit. Whole cents only.
 * It reads and never changes an amount. What is open is asked from the database, so the sum here is checked against another way of counting.
 *
 * @phpstan-type Item array{claimId: string, title: string, text: string, cents: int, next: string, hard: bool}
 * @phpstan-type Sum array{asked: int, said: int, came: int, own: int, credited: int, open: int}
 */
final readonly class ExactMoney
{
    /**
     * @param  Collection<int, Claim>  $claims  With bill.lines, bill.payments and bill.creditNote
     * @return array{items: list<Item>, sums: array<string, Sum>} Sums by claim
     */
    public function of(Collection $claims): array
    {
        $open = OpenBills::query()->whereIn('b.id', $claims->pluck('bill_id')->all())->selectRaw('b.id, '.OpenBills::OPEN.' as open')->pluck('open', 'id');
        $answers = ClaimAnswer::query()->whereIn('claim_id', $claims->pluck('id')->all())->orderBy('created_at')->orderBy('id')->get()->groupBy('claim_id');
        $payments = Payment::query()->whereKey($answers->flatten()->pluck('payment_id')->filter()->all())->get()->keyBy('id');
        $undone = Payment::query()->whereIn('undoes_id', $payments->keys()->all())->pluck('undoes_id')->flip();
        [$items, $sums] = [[], []];

        foreach ($claims as $c) {
            $b = $c->bill;
            $mine = $answers->get($c->id) ?? collect();
            $now = $mine->firstWhere('id', $c->answer_id);
            $aid = (int) $b->payments->filter(fn (Payment $p): bool => $p->way === PayWay::MedicalAid)->sum('amount_cents');
            $s = ['asked' => $b->total_cents, 'said' => $now->cents ?? 0, 'came' => $aid, 'own' => (int) $b->payments->sum('amount_cents') - $aid, 'credited' => -($b->creditNote->total_cents ?? 0), 'open' => (int) ($open[$b->id] ?? 0)];
            $sums[$c->id] = $s;
            $say = function (string $title, string $text, int $cents, string $next, bool $hard) use (&$items, $c): void {
                $items[] = ['claimId' => $c->id, 'title' => $title, 'text' => $text, 'cents' => $cents, 'next' => $next, 'hard' => $hard];
            };
            $program = 'Stop and call our help. A program made this mistake, not you.';
            $lines = (int) $b->lines->sum('amount_cents');
            $lines === $b->total_cents || $say('The bill is not the sum of its lines', 'Lines and total differ.', $lines - $b->total_cents, $program, true);

            // The claim says what the bill said when it was finished.
            if ($c->packet !== null) {
                $claimed = (int) array_sum(array_column((array) $c->packet['lines'], 'cents'));
                $claimed === (int) $c->packet['total'] && $claimed === $b->total_cents || $say('The claim asks for another amount than the bill', 'What went out and what stands on the bill differ.', $claimed - $b->total_cents, $program, true);
            }

            foreach ($mine as $a) {
                $said = (int) array_sum(array_column($a->body['lines'], 'cents'));
                $said === $a->cents && array_column($a->body['lines'], 'asked') === array_values($b->lines->map(fn (BillLine $l): int => $l->amount_cents)->all()) || $say('An answer is not the sum of its lines', 'Its lines and its amount differ.', $said - $a->cents, $program, true);

                // Matched with the wrong bill, and taken back: this answer counts no more.
                if ($undone->has((string) $a->payment_id) && $a->id !== $c->answer_id) {
                    continue;
                }

                if ($a->confirmed_at !== null && $a->kind !== 'needs') {
                    $came = $undone->has((string) $a->payment_id) ? 0 : ($payments->get((string) $a->payment_id)->amount_cents ?? 0);
                    $came === $a->cents || $say($came < $a->cents ? 'Less came than they said' : 'More came than they said', 'The answer and the money in the account differ.', $came - $a->cents, 'Look at the statement of the medical aid, and ask them about the difference.', false);
                }
            }

            $aid > $b->total_cents && $say('The medical aid paid more than you asked', 'It can want the rest back.', $aid - $b->total_cents, 'Ask the medical aid. Do not spend it.', false);
            $s['open'] < 0 && $aid <= $b->total_cents && $say('More was paid than is owed', 'Somebody gets money back.', -$s['open'], 'Open the bill, and give it back the way it came.', false);
            $s['asked'] === $s['came'] + $s['own'] + $s['credited'] + $s['open'] || $say('The way of the money does not add up', 'Asked, paid, credited and open differ.', $s['asked'] - $s['came'] - $s['own'] - $s['credited'] - $s['open'], $program, true);
        }

        usort($items, fn (array $a, array $b): int => [$a['hard'] ? 0 : 1, -abs($a['cents']), $a['claimId']] <=> [$b['hard'] ? 0 : 1, -abs($b['cents']), $b['claimId']]);

        return ['items' => $items, 'sums' => $sums];
    }
}
