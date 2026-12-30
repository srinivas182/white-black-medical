<?php

declare(strict_types=1);

namespace App\CountryCell;

use App\Activity\ActivityLog;
use App\Connections\HqConnection;
use App\Country\Country;
use App\Country\CountryKit;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Where each kind of data stands, and what the law of the country says about it. One person writes it with the contract, another one checks.
 * Each cell says it about itself. The rule can be written anywhere, and goes to the cell of the country with the rest.
 *
 * @phpstan-type Line array{id: string, answer: string, words: string, source: string, by: string, checked: ?string, mine: bool}
 */
final readonly class DataPlaces
{
    public function __construct(private CellRules $rules, private CountryKit $kit, private ActivityLog $log) {}

    /** @return array{rule: array{now: ?Line, waits: ?Line}, flows: list<array<string, mixed>>} */
    public function page(string $code, ?HqMember $me): array
    {
        $rows = DB::table('data_places')->where('country', $code)->whereNull('off_at')->get()->groupBy('flow');
        $line = function (string $flow, bool $checked) use ($rows, $me): ?array {
            $r = ($rows->get($flow) ?? collect())->first(fn (stdClass $r): bool => ($r->checked_at !== null) === $checked);

            return $r === null ? null : ['id' => $r->id, 'answer' => $r->answer, 'words' => $r->words, 'source' => $r->source, 'by' => $r->by, 'checked' => $r->checked_by, 'mine' => $me !== null && $r->made_by === $me->id];
        };
        $rule = $line('rule', true);
        $used = HqConnection::query()->where('active', true)->where('service', '<>', 'test')->pluck('kind')->all();

        return [
            'rule' => ['now' => $rule, 'waits' => $line('rule', false)],
            'flows' => array_values(array_map(function (array $f) use ($line, $rule, $used, $code): array {
                $now = $line($f['key'], true);
                $on = $f['kind'] !== null && in_array($f['kind'], $used, true);

                return ['key' => $f['key'], 'now' => $now, 'waits' => $line($f['key'], false), 'state' => match (true) {
                    $now === null => 'open',
                    // Somebody wrote "we do not use it", and it is switched on.
                    $now['answer'] === 'none' => $on ? 'against' : 'none',
                    $now['answer'] === $code => 'stays',
                    default => $rule !== null && $rule['answer'] === 'stay' ? 'against' : 'leaves',
                }];
            }, $this->rules->flows)),
        ];
    }

    /** Everything is written down, checked, and nothing is against the rule. */
    public function known(string $code): bool
    {
        $page = $this->page($code, null);

        return $page['rule']['now'] !== null && array_intersect(['open', 'against'], array_column($page['flows'], 'state')) === [];
    }

    public function write(string $code, string $flow, string $answer, string $words, string $source, HqMember $me): void
    {
        isset($this->kit->names()[$code]) || abort(404);
        $flow === 'rule' || isset($this->rules->flows[$flow]) || abort(404);
        $flow === 'rule' || $code === Country::here()->code || throw new Refusal('Only the cell of that country knows where its data stands. Write it there.');
        $good = $flow === 'rule' ? isset($this->rules->rules[$answer]) : preg_match('/^([A-Z]{2}|many|none)$/', $answer) === 1;
        $good || abort(422);
        DB::transaction(function () use ($code, $flow, $answer, $words, $source, $me): void {
            $this->oneAtATime($code);
            DB::table('data_places')->where(['country' => $code, 'flow' => $flow])->whereNull('off_at')->whereNull('checked_at')->exists() && throw new Refusal('An answer waits for a second person already. Take that one out first.');
            DB::table('data_places')->insert(['id' => (string) str()->uuid(), 'country' => $code, 'flow' => $flow, 'answer' => $answer, 'words' => $words, 'source' => $source, 'made_by' => $me->id, 'by' => $me->name, 'created_at' => now()]);
            $this->log->hq($me, 'country.place', ['country' => $code, 'item' => $flow]);
        });
    }

    public function check(string $code, string $id, HqMember $me): void
    {
        DB::transaction(function () use ($code, $id, $me): void {
            $this->oneAtATime($code);
            $r = $this->open($code, $id);
            $r->checked_at === null || throw new Refusal('It is checked already.');
            $r->made_by !== $me->id || throw new Refusal('You have written it. Another person has to read the contract or the letter.');
            // The answer before it ends in the same moment.
            DB::table('data_places')->where(['country' => $code, 'flow' => $r->flow])->whereNull('off_at')->whereNotNull('checked_at')->update(['off_at' => now(), 'off_by' => $me->name]);
            DB::table('data_places')->where('id', $id)->update(['checked_id' => $me->id, 'checked_by' => $me->name, 'checked_at' => now()]);
            $this->log->hq($me, 'country.place-checked', ['country' => $code, 'item' => $r->flow]);
        });
    }

    public function off(string $code, string $id, HqMember $me): void
    {
        DB::transaction(function () use ($code, $id, $me): void {
            $this->oneAtATime($code);
            $r = $this->open($code, $id);
            DB::table('data_places')->where('id', $id)->update(['off_at' => now(), 'off_by' => $me->name]);
            $this->log->hq($me, 'country.place-off', ['country' => $code, 'item' => $r->flow]);
        });
    }

    private function open(string $code, string $id): stdClass
    {
        return DB::table('data_places')->where(['country' => $code, 'id' => $id])->whereNull('off_at')->first() ?? abort(404);
    }

    private function oneAtATime(string $code): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["data-places-{$code}"]);
    }
}
