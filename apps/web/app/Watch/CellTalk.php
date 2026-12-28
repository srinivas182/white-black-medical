<?php

declare(strict_types=1);

namespace App\Watch;

use App\Activity\ActivityLog;
use App\Centres\Workplaces;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** What cells say to each other: numbers each minute, and "does this phone work with you?". Never a name, never a patient. */
final readonly class CellTalk
{
    /** Seconds between two clocks. */
    public const int CLOCKS = 120;

    public function __construct(private Workplaces $workplaces, private ActivityLog $log) {}

    /** @return array{version: string, test: bool, country?: string, place?: string, ok: bool, alarms: int, used: int, room: int, print: string} */
    public function own(): array
    {
        $open = Alarm::query()->whereNull('ended_at')->where('kind', '<>', 'test')->pluck('level');

        return [
            'version' => config()->string('platform.version'), 'test' => config()->boolean('platform.cell_test'), 'country' => Country::here()->code, 'place' => mb_substr(config()->string('platform.data_place'), 0, 120), 'ok' => ! $open->contains('now'), 'alarms' => $open->count(),
            'used' => Eyes::used(), 'room' => config()->integer('platform.cell_room'),
            // Two cells find the same person only with the same key for phone numbers. This shows it without showing the key.
            'print' => substr(hash_hmac('sha256', 'the same key?', config()->string('platform.phone_index_key')), 0, 12),
        ];
    }

    /** Each minute, to all the others. Whoever does not hear us raises the alarm there. */
    public function speak(): int
    {
        $cells = Cell::query()->orderBy('name')->get();
        $answers = $this->ask($cells, '/api/cells/beat', [...$this->own(), 'at' => now()->getTimestamp()], 5);

        return count(array_filter($answers));
    }

    /** @param  array{version: string, test: bool, country?: string, place?: string, ok: bool, alarms: int, used: int, room: int, print: string, at: int}  $said */
    public function hear(Cell $cell, array $said): void
    {
        $at = Carbon::createFromTimestamp($said['at']);
        unset($said['at']);
        // An old letter that comes again changes nothing.
        Cell::query()->whereKey($cell->name)->where(fn ($q) => $q->whereNull('said_at')->orWhere('said_at', '<', $at))->update(['report' => json_encode($said, JSON_THROW_ON_ERROR), 'said_at' => $at, 'seen_at' => now(), 'updated_at' => now()]);
    }

    public function works(string $phoneIndex): bool
    {
        $account = Account::query()->where('phone_index', $phoneIndex)->first();

        return $account !== null && $this->workplaces->of($account) !== [];
    }

    /**
     * Other cells where this person works. Asked only after the person has proven the phone number here.
     *
     * @return list<array{title: string, address: string}>
     */
    public function elsewhere(Account $account): array
    {
        $cells = Cell::query()->where('seen_at', '>', now()->subMinutes(10))->orderBy('name')->get();

        if ($cells->isEmpty()) {
            return [];
        }

        /** @var list<string> $names */
        $names = Cache::remember("elsewhere:{$account->id}", 600, fn (): array => array_keys(array_filter($this->ask($cells, '/api/cells/works', ['phone' => $account->phone_index], 2), fn (?Response $r): bool => $r?->json('works') === true)));

        return array_values($cells->whereIn('name', $names)->map(fn (Cell $c): array => ['title' => $c->title, 'address' => $c->address])->all());
    }

    public function add(string $name, string $title, string $address, ?string $secret, HqMember $by): string
    {
        if ($name === config()->string('platform.cell') || Cell::query()->whereKey($name)->exists()) {
            throw new Refusal('A cell with this name is on the list already.');
        }

        $secret ??= bin2hex(random_bytes(32));
        DB::transaction(function () use ($name, $title, $address, $secret, $by): void {
            Cell::create(['name' => $name, 'title' => $title, 'address' => $address, 'secret' => $secret]);
            $this->log->hq($by, 'cell.added', ['cell' => $name]);
        });

        return $secret;
    }

    public function remove(string $name, string $why, HqMember $by): void
    {
        DB::transaction(function () use ($name, $why, $by): void {
            Cell::query()->findOrFail($name)->delete();
            $this->log->hq($by, 'cell.removed', ['cell' => $name, 'why' => $why]);
        });
    }

    public static function sign(string $secret, string $from, string $path, string $time, string $body): string
    {
        return hash_hmac('sha256', implode("\n", [$from, $path, $time, $body]), $secret);
    }

    /**
     * @param  Collection<int, Cell>  $cells
     * @param  array<string, mixed>  $what
     * @return array<string, ?Response>
     */
    private function ask(Collection $cells, string $path, array $what, int $seconds): array
    {
        // ".example" belongs to nobody, by agreement of the internet. Made-up cells have it, and are not called.
        $cells = $cells->reject(fn (Cell $c): bool => str_ends_with($c->address, '.example'));

        if ($cells->isEmpty()) {
            return [];
        }

        $body = json_encode($what, JSON_THROW_ON_ERROR);
        $time = (string) now()->getTimestamp();
        $me = config()->string('platform.cell');
        $answers = Http::pool(fn (Pool $pool): array => array_values($cells->map(fn (Cell $c) => $pool->as($c->name)->timeout($seconds)->connectTimeout($seconds)->withoutRedirecting()->acceptJson()
            ->withHeaders(['X-Cell' => $me, 'X-Time' => $time, 'X-Sign' => self::sign($c->secret, $me, $path, $time, $body)])->withBody($body, 'application/json')->post($c->address.$path))->all()));

        return array_map(fn (Response|ConnectionException|\Throwable $r): ?Response => $r instanceof Response && $r->successful() ? $r : null, $answers);
    }
}
