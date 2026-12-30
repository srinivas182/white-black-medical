<?php

declare(strict_types=1);

namespace App\CellSetup;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use App\Watch\WatchReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The way to a new cell on one page: what the program did, and what people have ticked. */
final readonly class SetupReport
{
    public function __construct(private SetupRules $rules, private WatchReport $watch, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function page(string $cell): array
    {
        $cells = $this->watch->cells();
        $me = $cells[0];
        $it = collect($cells)->firstWhere('name', $cell) ?? abort(404);
        // The run stands in the cell itself. Of another one we only hear if it came to the end.
        $run = $it['own'] ? DB::table('cell_setup_runs')->where(['cell' => $cell, 'try' => false])->orderByDesc('id')->first() : null;
        $try = DB::table('cell_setup_runs')->where('try', true)->orderByDesc('id')->first();

        return [
            'cell' => ['name' => $it['name'], 'title' => $it['title'], 'own' => $it['own'], 'address' => $it['address'], 'test' => $it['test'], 'state' => $it['state'], 'setup' => $it['setup']], 'steps' => $this->steps($it, $run),
            'others' => array_map(fn (array $c): array => ['name' => $c['name'], 'title' => $c['title']], $cells),
            'run' => $run === null ? null : ['at' => $this->time($run->created_at), 'ok' => (bool) $run->ok], 'try' => $try === null ? null : ['at' => $this->time($try->created_at), 'ok' => (bool) $try->ok, 'seconds' => (int) $try->seconds, 'version' => $try->version],
            // Said where the new cell is started. The secret and the passwords never stand in a command.
            'command' => $it['own'] ? null : (CellPlan::query()->whereNull('off_at')->whereNotNull('secret')->where('name', $cell)->exists() ? 'php artisan cell:setup --plan='.rtrim(config()->string('app.url'), '/') : "php artisan cell:setup {$cell} --address={$it['address']} --country=".($it['country'] ?? '…')." --place=\"…\" --other=\"{$me['name']}|{$me['title']}|".rtrim(config()->string('app.url'), '/').'" --phone=… --person="…"'),
        ];
    }

    public function mark(string $cell, string $step, bool $done, string $words, HqMember $by): void
    {
        ($this->rules->steps[$step]['who'] ?? '') === 'person' || abort(404);
        $it = collect($this->watch->cells())->firstWhere('name', $cell) ?? abort(404);
        $marks = $this->marks($cell);
        ($marks[$step]->done ?? false) === $done && throw new Refusal($done ? 'Somebody has ticked it already.' : 'It is not ticked.');

        if ($step === 'yes' && $done) {
            $open = array_filter($this->rules->steps, fn (array $s): bool => $s['who'] === 'person' && $s['key'] !== 'yes' && ! ($marks[$s['key']]->done ?? false));
            $open === [] || throw new Refusal('First: '.reset($open)['title'].'.');
            $it['country'] === null || $it['country'] === Country::here()->code || throw new Refusal('It is in another country. Say the last yes in that cell, on its page Launch.');
            $it['setup'] === true || throw new Refusal('The program has not finished its steps in that cell, or we have not heard it.');
        }

        DB::transaction(function () use ($cell, $step, $done, $words, $by): void {
            DB::table('cell_marks')->insert(['cell' => $cell, 'step' => $step, 'done' => $done, 'words' => $words, 'by' => $by->name, 'created_at' => now()]);
            $this->log->hq($by, $done ? 'cell.step' : 'cell.step_back', ['cell' => $cell, 'item' => $this->rules->steps[$step]['title']]);
        });
    }

    /**
     * @param  array<string, mixed>  $it
     * @return list<array{key: string, who: string, title: string, todo: string, state: string, words: string, by: string, at: ?string}>
     */
    private function steps(array $it, ?stdClass $run): array
    {
        $marks = $this->marks((string) $it['name']);
        /** @var array<string, array{state: string, words: string}> $did */
        $did = $run === null ? [] : array_column(json_decode((string) $run->steps, true, flags: JSON_THROW_ON_ERROR), null, 'key');

        return array_values(array_map(function (array $s) use ($it, $marks, $did, $run): array {
            $base = ['key' => $s['key'], 'who' => $s['who'], 'title' => $s['title'], 'todo' => $s['todo'], 'state' => 'open', 'words' => '', 'by' => '', 'at' => null];

            if ($s['who'] === 'person') {
                $m = $marks[$s['key']] ?? null;

                return $m === null ? $base : [...$base, 'state' => $m->done ? 'done' : 'open', 'words' => $m->words, 'by' => $m->by, 'at' => $this->time($m->created_at)];
            }

            if ($run === null) {
                return [...$base, 'state' => $it['setup'] === true ? 'done' : 'open', 'words' => $it['setup'] === true ? 'That cell says so' : ''];
            }

            $d = $did[$s['key']] ?? null;

            return [...$base, 'state' => match ($d['state'] ?? '') {
                'done', 'already' => 'done', 'stopped' => 'stopped', 'failed' => 'failed', default => 'open'
            }, 'words' => $d['words'] ?? '', 'at' => $this->time($run->created_at)];
        }, $this->rules->steps));
    }

    /** @return array<string, object{step: string, done: bool, words: string, by: string, created_at: string}> */
    private function marks(string $cell): array
    {
        /** @var array<string, object{step: string, done: bool, words: string, by: string, created_at: string}> */
        return DB::table('cell_marks')->whereIn('id', DB::table('cell_marks')->where('cell', $cell)->groupBy('step')->selectRaw('max(id)'))->get()->keyBy('step')->all();
    }

    private function time(string $at): string
    {
        return Carbon::parse($at)->setTimezone(Country::zone())->format('j M Y, H:i');
    }
}
