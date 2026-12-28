<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\ClaimService;
use App\Connections\SendFailed;
use App\Country\Country;
use Illuminate\Contracts\Cache\Repository;

/**
 * A switch that lives in our own program. Nothing leaves this house, and every answer is invented.
 * The last number of the membership decides: 1 is no member, 2 has nothing left, 3 has R200 left, 4 answers at the second try,
 * 5 refuses the claim, 6 takes the claim and then the line breaks, 9 never answers. Everything else goes well.
 * What it pays later: 2 nothing, 3 at most R200, 7 four fifths of each line, 8 asks for more. Everything else is paid in full.
 * 7 cannot be taken back any more. With 0 at the end, the three made-up medical aids of claim-trial.json do what their name says.
 * The codes T2 to T8 exist only here.
 */
final readonly class TestClaims implements ClaimService
{
    private const array AIDS = ['Test Aid Careful' => '7', 'Test Aid Slow' => 'S'];

    public function __construct(private Repository $cache) {}

    public function member(array $keys, string $key, array $about): array
    {
        $this->test($keys);
        $last = substr($about['member'], -1);
        $this->line($last, $key);
        $reference = 'TEST '.strtoupper(substr(hash('sha256', $key), 0, 6));

        return match ($last) {
            '1' => ['active' => 'no', 'left' => 'unknown', 'cents' => null, 'reference' => $reference],
            '2' => ['active' => 'yes', 'left' => 'none', 'cents' => 0, 'reference' => $reference],
            '3' => ['active' => 'yes', 'left' => 'part', 'cents' => 20_000, 'reference' => $reference],
            default => ['active' => 'yes', 'left' => 'enough', 'cents' => 350_000, 'reference' => $reference],
        };
    }

    public function send(array $keys, string $key, array $claim): array
    {
        $this->test($keys);
        $known = $this->status($keys, $key);

        if ($known !== null) {
            return $known;
        }

        $last = substr((string) $claim['aid']['member'], -1);
        $this->line($last, $key);
        $answer = $last === '5' ? ['accepted' => false, 'reference' => '', 'reason' => 'The dependant code does not belong to this member.', 'cents' => null]
            : ['accepted' => true, 'reference' => 'TEST '.strtoupper(substr(hash('sha256', $key), 0, 6)), 'reason' => '', 'cents' => $last === '3' ? 20_000 : (int) $claim['total']];
        $this->cache->put("test-claim:{$key}", $answer, 86_400 * 7);
        $does = $last === '0' ? (self::AIDS[$claim['aid']['scheme'] ?? ''] ?? $last) : $last;
        $this->cache->put("test-claim-lines:{$key}", ['last' => $does, 'lines' => array_map(fn (array $l): int => (int) $l['cents'], (array) $claim['lines'])], 86_400 * 7);
        $last === '6' && throw SendFailed::silent();

        return $answer;
    }

    public function status(array $keys, string $key): ?array
    {
        $this->test($keys);
        /** @var ?array{accepted: bool, reference: string, reason: string, cents: ?int} $known */
        $known = $this->cache->get("test-claim:{$key}");

        return $known;
    }

    public function outcome(array $keys, string $key): ?array
    {
        $this->test($keys);
        /** @var ?array{last: string, lines: list<int>} $claim */
        $claim = $this->cache->get("test-claim-lines:{$key}");

        if ($claim === null || ($this->status($keys, $key)['accepted'] ?? false) !== true || $this->cache->has("test-claim-gone:{$key}")) {
            return null;
        }

        // The slow one has not decided when it is asked for the first time.
        if ($claim['last'] === 'S' && $this->cache->add("test-claim-slow:{$key}", true, 86_400 * 7)) {
            return null;
        }

        $left = 20_000;
        $first = true;
        $words = ['2' => 'TEST: This service is not in the plan of the member.', '3' => 'TEST: The money of this year is used up.', '7' => 'TEST: We pay less for this service than you ask.', 'S' => 'TEST: We pay half of the first service.'][$claim['last']] ?? '';

        return [
            'number' => 'S1', 'day' => now(Country::zone())->toDateString(), 'reference' => 'TEST S'.strtoupper(substr(hash('sha256', $key), 0, 6)), 'needs' => $claim['last'] === '8',
            'words' => $claim['last'] === '8' ? 'TEST: Please send a short report of the visit.' : '',
            'lines' => array_map(function (int $asked) use ($claim, $words, &$left, &$first): array {
                $pays = match ($claim['last']) {
                    '2', '8' => 0, '3' => min($asked, $left), '7' => intdiv($asked * 4, 5), 'S' => $first ? intdiv($asked, 2) : $asked, default => $asked,
                };
                $first = false;
                $left -= $claim['last'] === '3' ? $pays : 0;

                return ['cents' => $pays, 'code' => $pays < $asked && $words !== '' ? "T{$claim['last']}" : '', 'words' => $pays < $asked ? $words : ''];
            }, $claim['lines']),
        ];
    }

    public function takeBack(array $keys, string $key): array
    {
        $this->test($keys);
        /** @var ?array{last: string, lines: list<int>} $claim */
        $claim = $this->cache->get("test-claim-lines:{$key}");
        $no = fn (string $why): array => ['accepted' => false, 'reference' => '', 'reason' => $why];

        if ($claim === null || ($this->status($keys, $key)['accepted'] ?? false) !== true) {
            return $no('TEST: We do not know this claim.');
        }

        if ($claim['last'] === '7') {
            return $no('TEST: It is paid already. Call us, and pay it back.');
        }

        $this->cache->put("test-claim-gone:{$key}", true, 86_400 * 7);

        return ['accepted' => true, 'reference' => 'TEST B'.strtoupper(substr(hash('sha256', $key), 0, 6)), 'reason' => ''];
    }

    public function test(array $keys): void
    {
        ($keys['word'] ?? '') === 'wrong' && throw new SendFailed('The service does not accept the keys. Check them.');
        ($keys['word'] ?? '') === 'down' && throw SendFailed::silent();
    }

    private function line(string $last, string $key): void
    {
        $last === '9' && throw SendFailed::silent();
        $last === '4' && $this->cache->add("test-line:{$key}", true, 86_400) && throw SendFailed::silent();
    }
}
