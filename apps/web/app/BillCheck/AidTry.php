<?php

declare(strict_types=1);

namespace App\BillCheck;

use App\Claims\SwitchGate;
use App\ClaimTrial\TrialRules;
use App\Connections\Catalogue;
use App\Refusal;
use App\StayFinal\StayFinal;
use Illuminate\Support\Str;

/**
 * The amounts of one bill against the three made-up medical aids of our own test switch. No name, no number and no words of the bill go there.
 * It shows if the money adds up line by line. It says nothing about what a real medical aid pays.
 */
final readonly class AidTry
{
    public function __construct(private TrialRules $rules, private Catalogue $catalogue) {}

    /** Never on a live system: there is no test switch. */
    public function here(): bool
    {
        try {
            $this->catalogue->claims(SwitchGate::TEST);

            return true;
        } catch (Refusal) {
            return false;
        }
    }

    /** @return list<array{scheme: string, does: string, asked: int, paid: int, own: int, lines: int, good: bool}> */
    public function of(StayFinal $final): array
    {
        $switch = $this->catalogue->claims(SwitchGate::TEST);
        $asked = array_values(array_map(fn (array $l): int => $l['count'] * $l['cents'], array_filter($final->lines, fn (array $l): bool => $l['count'] > 0)));
        $lines = array_map(fn (int $cents, int $i): array => ['name' => 'Line '.($i + 1), 'code' => 'X'.($i + 1), 'quantity' => 1, 'cents' => $cents, 'vat' => 0], $asked, array_keys($asked));
        $total = array_sum($asked);

        return array_map(function (array $aid) use ($switch, $lines, $asked, $total): array {
            [$keys, $key] = [['word' => 'yes'], (string) Str::uuid7()];
            $sent = $switch->send($keys, $key, [
                'bill' => 1, 'day' => now()->toDateString(), 'centre' => ['name' => 'Trial Centre', 'address' => '', 'practice' => '0000000', 'vat' => null, 'bank' => null], 'person' => ['name' => 'Trial Doctor', 'practice' => '0000000', 'registration' => 'TRIAL'],
                'aid' => ['scheme' => $aid['scheme'], 'plan' => '', 'member' => '900000', 'dependant' => '00'], 'member' => 'Trial Member', 'patient' => ['name' => 'Trial Patient', 'file' => 1], 'codes' => ['QX1.0'], 'lines' => $lines, 'total' => $total, 'vat' => 0, 'auth' => '', 'referral' => '',
            ]);
            // The slow one has not decided when it is asked for the first time.
            $came = $switch->outcome($keys, $key) ?? $switch->outcome($keys, $key);
            $paid = $came === null ? [] : array_column($came['lines'], 'cents');
            $sum = array_sum($paid);

            return ['scheme' => $aid['scheme'], 'does' => $aid['does'], 'asked' => $total, 'paid' => $sum, 'own' => $total - $sum, 'lines' => count($asked),
                'good' => $sent['accepted'] && count($paid) === count($asked) && array_filter($paid, fn (int $c, int $i): bool => $c < 0 || $c > $asked[$i], ARRAY_FILTER_USE_BOTH) === []];
        }, $this->rules->aids);
    }
}
