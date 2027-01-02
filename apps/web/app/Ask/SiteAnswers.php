<?php

declare(strict_types=1);

namespace App\Ask;

use App\Connections\Catalogue;
use App\Connections\Connection;
use App\Connections\Connections;
use App\Connections\SendFailed;
use App\Country\Country;
use App\Prices\Money;
use App\Website\Website;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The last step for a question on the website, when no written answer fits. Only with a key that HQ has typed and tested, and only out of our own public words.
 * It never sees data of a patient, a centre or the visitor. Inside the program nothing of this exists.
 */
final readonly class SiteAnswers
{
    /** Without a number of its own, HQ pays for so many questions a month at most. */
    private const int MOST = 1000;

    private const int KEEP_DAYS = 90;

    public function __construct(private Connections $connections, private Catalogue $catalogue, private AskDesk $desk, private Website $website) {}

    public function isThere(): bool
    {
        return $this->connection() !== null;
    }

    /** @return ?string Null: it does not know, it is off, or the month is used up. Then a person helps. */
    public function answer(string $typed): ?string
    {
        $words = $this->desk->clean($typed);
        $connection = $this->connection();

        if ($words === null || $connection === null) {
            return null;
        }

        $knows = $this->knows();
        $key = ['words' => $words, 'book' => hash('sha256', $knows)];
        $old = DB::table('ask_helps')->where($key)->first();

        if ($old !== null) {
            DB::table('ask_helps')->where($key)->increment('times');

            return $old->answer;
        }

        if ($this->used() >= $this->most($connection)) {
            return null;
        }

        try {
            // One question once: who asks the same in this moment waits for the answer of the first one.
            return Cache::lock('ask-help:'.hash('sha256', implode('|', $key)), 20)->block(13, function () use ($connection, $knows, $words, $key): ?string {
                $there = DB::table('ask_helps')->where($key)->first();

                if ($there !== null) {
                    return $there->answer;
                }

                $said = $this->catalogue->helpers($connection->service)->answer($connection->keys, $knows, $words);
                $said = $said === null || mb_strlen($said) > 800 || ! self::isInBook($said, $knows) ? null : $said;
                DB::table('ask_helps')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
                DB::table('ask_helps')->insertOrIgnore([...$key, 'answer' => $said, 'times' => 1, 'created_at' => now()]);

                return $said;
            });
        } catch (SendFailed|LockTimeoutException) {
            return null;
        }
    }

    /** Every number in an answer has to stand in our own words. So no price, time or percentage is invented. */
    public static function isInBook(string $said, string $knows): bool
    {
        $numbers = function (string $of): array {
            preg_match_all('/\d+(?:[ \x{00A0}\x{202F}]\d{3})*(?:[.,:]\d+)*/u', $of, $m);

            return array_map(fn (string $n): string => (string) preg_replace('/[\s\x{00A0}\x{202F}]/u', '', $n), $m[0]);
        };

        return array_diff($numbers($said), $numbers($knows)) === [] && preg_match('~https?:|www\.|<[a-z/]~i', $said) !== 1;
    }

    /** @return array{on: bool, used: int, most: int, last: list<array{words: string, answer: ?string, times: int}>} For HQ */
    public function page(): array
    {
        $c = $this->connection();

        return ['on' => $c !== null, 'used' => $this->used(), 'most' => $c === null ? self::MOST : $this->most($c),
            'last' => array_values(DB::table('ask_helps')->orderByDesc('times')->orderByDesc('id')->limit(40)->get()->map(fn (object $h): array => ['words' => (string) $h->words, 'answer' => $h->answer, 'times' => (int) $h->times])->all())];
    }

    private function connection(): ?Connection
    {
        $c = $this->connections->ready('site', true);

        return $c?->test_ok === true ? $c : null;
    }

    private function most(Connection $c): int
    {
        $typed = (int) preg_replace('/\D/', '', $c->keys['most'] ?? '');

        return $typed > 0 ? min($typed, 100_000) : self::MOST;
    }

    /** Questions of this month that went out. */
    private function used(): int
    {
        return DB::table('ask_helps')->where('created_at', '>=', Country::of(config()->string('platform.country'))->today()->startOfMonth()->utc())->count();
    }

    /** All public words: answers, the live website and the prices of today. */
    private function knows(): string
    {
        return Cache::remember('ask-help-book', 300, function (): string {
            $live = $this->website->live();
            $shop = $this->website->shop();
            $sign = Country::of(config()->string('platform.country'))->sign;
            /** @var array{site: list<array{question: string, answer: string}>} $help */
            $help = json_decode((string) file_get_contents(base_path('../../packages/domain/help.json')), true, flags: JSON_THROW_ON_ERROR)['answers'];
            $lines = array_map(fn (array $a): string => "Q: {$a['question']} A: {$a['answer']}", [...$this->desk->written('site'), ...$help['site']]);

            foreach (Website::book()['sections'] as $s) {
                in_array($s['key'], $live['off'], true) || $lines[] = implode(' | ', array_map(fn (array $w): string => $live['words']["{$s['key']}.{$w['key']}"] ?? $w['text'], $s['words']));
            }

            foreach ($shop['packages'] as $p) {
                $lines[] = "Package {$p['title']}: ".Money::text($p['cents'], $sign)." per {$p['per']}, each month. It holds: ".implode(', ', $p['gets']).'.';
            }

            foreach ($shop['extras'] as $e) {
                $lines[] = "Extra {$e['title']}: ".($e['cents'] === null ? 'not there yet' : Money::text($e['cents'], $sign).' each month').'.';
            }

            return implode("\n", $lines);
        });
    }
}
