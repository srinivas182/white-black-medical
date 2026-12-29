<?php

declare(strict_types=1);

namespace App\SecondSite;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The two sites talk to each other. The secret comes from the key of the program, which both need anyway.
 *
 * @phpstan-type SiteLook array{key: string, ok: bool, hard: bool, words: string}
 * @phpstan-type Said array{site: string, role: string, term: int, version: string, position: int, at: int, behind: ?int, looks: list<SiteLook>}
 */
final readonly class SiteTalk
{
    private const int CLOCKS = 120;

    private const string HEARD = 'site:heard';

    public function __construct(private SiteBook $book) {}

    public static function paired(): bool
    {
        return config()->string('platform.other_site') !== '';
    }

    /** @return Said What this site says about itself. It asks nobody, so two sites never wait for each other. */
    public function own(): array
    {
        $term = $this->book->term();
        $follows = $this->book->follows();
        $role = match (true) {
            $follows => 'waits',
            $this->book->stopped(), $term !== null && $term->site !== config()->string('platform.site') => 'stands',
            default => 'writes',
        };
        /** @var array{behind: ?int, looks: list<SiteLook>} $ready */
        $ready = $follows ? Cache::get('site:ready', ['behind' => null, 'looks' => []]) : ['behind' => null, 'looks' => []];

        return ['site' => config()->string('platform.site'), 'role' => $role, 'term' => $term->term ?? 0, 'version' => config()->string('platform.version'), 'position' => $this->book->position(), 'at' => now()->getTimestamp(), ...$ready];
    }

    /** @return ?Said Null: no answer, or an answer that nobody has signed */
    public function ask(): ?array
    {
        /** @var ?Said $said */
        $said = $this->post('hear', $this->own());
        $said === null || $this->keep($said);

        return $said;
    }

    /** @return ?int The last position of the other site, after it has stopped. Null: it did not say so */
    public function askToStop(int $term): ?int
    {
        return $this->post('stop', ['term' => $term])['position'] ?? null;
    }

    /** @param  array<string, mixed>  $said */
    public function keep(array $said): void
    {
        Cache::put(self::HEARD, [...$said, 'heard' => now()->getTimestamp()], 86400 * 7);
    }

    /** @return ?array{site: string, role: string, term: int, version: string, position: int, at: int, behind: ?int, looks: list<SiteLook>, heard: int} */
    public function heard(): ?array
    {
        /** @var ?array{site: string, role: string, term: int, version: string, position: int, at: int, behind: ?int, looks: list<SiteLook>, heard: int} */
        return Cache::get(self::HEARD);
    }

    public static function sign(string $what, string $time, string $body): string
    {
        return hash_hmac('sha256', implode("\n", [$what, $time, $body]), hash_hmac('sha256', 'two sites of one cell', config()->string('app.key')));
    }

    public static function known(Request $request): bool
    {
        [$time, $sign] = [(string) $request->headers->get('X-Time', ''), (string) $request->headers->get('X-Sign', '')];

        return self::paired() && self::fresh($time) && hash_equals(self::sign('/'.$request->path(), $time, $request->getContent()), $sign);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return ?array<string, mixed>
     */
    private function post(string $what, array $body): ?array
    {
        $path = "/api/site/{$what}";
        $words = json_encode($body, JSON_THROW_ON_ERROR);
        $time = (string) now()->getTimestamp();

        try {
            $answer = Http::connectTimeout(2)->timeout(4)->withHeaders(['X-Time' => $time, 'X-Sign' => self::sign($path, $time, $words), 'Accept' => 'application/json'])->withBody($words)->post(config()->string('platform.other_site').$path);
        } catch (Throwable) {
            return null;
        }

        $at = $answer->header('X-Time');
        $ours = $answer->successful() && self::fresh($at) && hash_equals(self::sign("{$path} says", $at, $answer->body()), $answer->header('X-Sign'));

        /** @var ?array<string, mixed> */
        return $ours ? $answer->json() : null;
    }

    private static function fresh(string $time): bool
    {
        return ctype_digit($time) && strlen($time) < 12 && abs((int) $time - now()->getTimestamp()) <= self::CLOCKS;
    }
}
