<?php

declare(strict_types=1);

namespace App\ClaimTrial;

use App\Claims\SwitchGate;
use App\Connections\Catalogue;
use App\Connections\ClaimService;
use App\Connections\HqConnection;
use App\Connections\SendFailed;
use App\Refusal;
use Closure;
use Illuminate\Support\Str;

/**
 * Runs every case against a switch, and writes down word for word what went out and what came. The test switch runs here now.
 * The adapter of a real switch has to pass the same cases, in the test place of that switch, before anybody writes down a certificate.
 *
 * @phpstan-import-type Step from SwitchTrialRun
 * @phpstan-import-type Done from SwitchTrialRun
 */
final readonly class SwitchTrial
{
    public function __construct(private TrialRules $rules, private Catalogue $catalogue) {}

    public function run(string $service, string $by): SwitchTrialRun
    {
        $switch = $this->catalogue->claims($service);
        $keys = $service === SwitchGate::TEST ? ['word' => 'yes'] : (HqConnection::query()->where(['kind' => 'claims', 'service' => $service])->first()->keys ?? throw new Refusal('First type the test keys of this switch under Settings.'));
        $done = array_map(fn (array $c): array => $this->one($c['key'], $switch, $keys, $service === SwitchGate::TEST), $this->rules->cases);

        return SwitchTrialRun::create(['service' => $service, 'version' => config()->string('platform.version'), 'cases' => count($done), 'good' => count(array_filter($done, fn (array $d): bool => $d['good'])), 'body' => $done, 'by' => $by]);
    }

    /**
     * @param  array<string, string>  $keys
     * @return Done
     */
    private function one(string $case, ClaimService $switch, array $keys, bool $test): array
    {
        /** @var list<Step> $steps */
        $steps = [];
        // One question to the switch. Silence and wrong keys are answers too.
        $ask = function (string $what, array $sent, Closure $call) use (&$steps): mixed {
            $from = hrtime(true);

            try {
                $came = $call();
            } catch (SendFailed $f) {
                $came = $f->later ? 'silent' : 'keys';
            }

            $steps[] = ['ask' => $what, 'sent' => $sent, 'came' => $came, 'ms' => intdiv(hrtime(true) - $from, 1_000_000)];

            return $came;
        };
        $key = (string) Str::uuid7();
        // The made-up members of the test switch: the last number decides. A real switch gives us its own test members.
        $of = ['no_member' => '1', 'part_left' => '3', 'refused' => '5', 'less' => '7', 'none' => '2', 'needs' => '8', 'late' => '0', 'second_try' => '4', 'broken' => '6', 'never' => '9', 'back_paid' => '7'];
        $claim = $this->claim('90000'.($of[$case] ?? '0'), $case === 'late' ? 'Test Aid Slow' : 'Test Aid Fast');
        $member = fn (array $k): mixed => $ask('member', $about = ['scheme' => $claim['aid']['scheme'], 'plan' => '', 'member' => $claim['aid']['member'], 'dependant' => '00', 'born' => '1980-01-01', 'practice' => '0000000'], fn (): array => $switch->member($k, $key, $about));
        $send = fn (): mixed => $ask('send', $claim, fn (): array => $switch->send($keys, $key, $claim));
        $status = fn (): mixed => $ask('status', [], fn (): ?array => $switch->status($keys, $key));
        $outcome = fn (): mixed => $ask('outcome', [], fn (): ?array => $switch->outcome($keys, $key));
        $back = fn (): mixed => $ask('takeBack', [], fn (): array => $switch->takeBack($keys, $key));
        $asked = array_column($claim['lines'], 'cents');
        $cents = fn (mixed $o): array => is_array($o) ? array_column($o['lines'], 'cents') : [];
        $reasons = fn (mixed $o): bool => is_array($o) && array_filter($o['lines'], fn (array $l, int $i): bool => $l['cents'] < $asked[$i] && trim($l['words'].$l['code']) === '', ARRAY_FILTER_USE_BOTH) === [];
        $taken = fn (mixed $a): bool => is_array($a) && $a['accepted'] === true && $a['reference'] !== '';

        // Each one says true, or what was wrong.
        $good = match ($case) {
            'member' => is_array($a = $member($keys)) && $a['active'] === 'yes' && $a['reference'] !== '',
            'no_member' => is_array($a = $member($keys)) && $a['active'] === 'no' && $a['cents'] === null,
            'part_left' => is_array($a = $member($keys)) && $a['left'] === 'part' && is_int($a['cents']) && $a['cents'] > 0,
            'accepted' => $taken($send()),
            'refused' => is_array($a = $send()) && $a['accepted'] === false && trim($a['reason']) !== '',
            'twice' => $taken($a = $send()) && $send() === $a,
            'paid' => $taken($send()) && $cents($outcome()) === $asked,
            'less' => $taken($send()) && array_sum($c = $cents($o = $outcome())) > 0 && array_sum($c) < array_sum($asked) && $this->within($c, $asked) && $reasons($o),
            'none' => $taken($send()) && $cents($o = $outcome()) === array_fill(0, count($asked), 0) && $reasons($o),
            'needs' => $taken($send()) && is_array($o = $outcome()) && $o['needs'] === true && trim($o['words']) !== '' && array_sum($cents($o)) === 0,
            'late' => $taken($send()) && $outcome() === null && is_array($o = $outcome()) && $this->within($cents($o), $asked),
            'cents' => $taken($send()) && is_array($o = $outcome()) && count($o['lines']) === count($asked) && array_filter($cents($o), fn (mixed $x): bool => ! is_int($x)) === [] && $cents($o)[1] === $asked[1],
            'second_try' => $send() === 'silent' && $status() === null && $taken($send()),
            'broken' => $send() === 'silent' && $taken($a = $status()) && $send() === $a,
            'never' => $send() === 'silent' && $status() === null,
            'keys' => $member(['word' => 'wrong']) === 'keys',
            'back' => $taken($send()) && $taken($back()) && $back() !== 'silent' && $outcome() === null,
            'back_paid' => $taken($send()) && is_array($outcome()) && is_array($a = $back()) && $a['accepted'] === false && trim($a['reason']) !== '',
            default => false,
        };

        return ['key' => $case, 'good' => $good, 'why' => $good ? '' : ($test ? 'It did something else. Look at the messages.' : 'It did something else, or this switch has other test members for this case.'), 'steps' => $steps];
    }

    /**
     * @param  list<int>  $paid
     * @param  list<int>  $asked
     */
    private function within(array $paid, array $asked): bool
    {
        return count($paid) === count($asked) && array_filter($paid, fn (int $c, int $i): bool => $c < 0 || $c > $asked[$i], ARRAY_FILTER_USE_BOTH) === [];
    }

    /** @return array{bill: int, day: string, centre: array<string, mixed>, person: array<string, string>, aid: array<string, string>, member: string, patient: array<string, mixed>, codes: list<string>, lines: list<array{name: string, code: string, quantity: int, cents: int, vat: int}>, total: int, vat: int, auth: string, referral: string} The same parts as a real claim, see ClaimPacket. Nobody in it exists */
    private function claim(string $member, string $scheme): array
    {
        return [
            'bill' => 1, 'day' => now()->toDateString(), 'centre' => ['name' => 'Trial Centre', 'address' => '', 'practice' => '0000000', 'vat' => null, 'bank' => null], 'person' => ['name' => 'Trial Doctor', 'practice' => '0000000', 'registration' => 'TRIAL'],
            'aid' => ['scheme' => $scheme, 'plan' => '', 'member' => $member, 'dependant' => '00'], 'member' => 'Trial Member', 'patient' => ['name' => 'Trial Patient', 'file' => 1], 'codes' => ['QX1.0'],
            'lines' => [['name' => 'Trial service one', 'code' => 'X1', 'quantity' => 1, 'cents' => 51_035, 'vat' => 0], ['name' => 'Trial service two', 'code' => 'X2', 'quantity' => 3, 'cents' => 9_999, 'vat' => 0], ['name' => 'Trial service three', 'code' => 'X3', 'quantity' => 1, 'cents' => 1, 'vat' => 0]],
            'total' => 61_035, 'vat' => 0, 'auth' => '', 'referral' => '',
        ];
    }
}
