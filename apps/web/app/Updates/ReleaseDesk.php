<?php

declare(strict_types=1);

namespace App\Updates;

use App\Safety\NoticeReport;
use App\Security\KeyVault;
use App\Tenancy\CentreSeparation;
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * One new version of the program for one cell. The tool that puts the program there asks these questions, before and after,
 * and puts the old one back when an answer is no. See docs/updates.md.
 *
 * @phpstan-type Answer array{title: string, ok: bool, note: string}
 */
final readonly class ReleaseDesk
{
    /** Minutes without a sign of life. */
    private const int SILENT = 5;

    public function __construct(private CentreSeparation $separation, private KeyVault $vault, private Migrator $migrator) {}

    /** @return list<Answer> May the new version come? Asked with the new program, before the tables change. */
    public function before(): array
    {
        return [
            $this->ask('Backup of the last night', fn (): string => NoticeReport::backupIsFresh() ? 'There' : throw new RuntimeException('There is no fresh backup.')),
            $this->ask('A backup was put back and compared', fn (): string => NoticeReport::restoreIsProven() ? 'In the last 31 days' : throw new RuntimeException('Not in the last 31 days.')),
            $this->ask('The old program works with the new tables', function (): string {
                $problems = [];

                foreach ($this->waiting() as $name => $file) {
                    foreach (TableChanges::problems((string) file_get_contents($file)) as $problem) {
                        $problems[] = "{$name}: {$problem}";
                    }
                }

                return $problems === [] ? count($this->waiting()).' changes wait, all only add' : throw new RuntimeException(implode(' ', $problems));
            }),
        ];
    }

    /**
     * Does it work? Asked again and again after the new version is there.
     *
     * @param  bool  $page  Also open a page. Only from the command line: a page cannot open a page inside itself.
     * @return list<Answer>
     */
    public function health(bool $page = false): array
    {
        return [
            $this->ask('Database can be read and written', fn (): string => DB::transaction(function (): string {
                DB::statement('create temporary table if not exists health_check (n int) on commit drop');
                DB::table('health_check')->insert(['n' => 1]);

                return DB::table('health_check')->sum('n') > 0 ? 'Yes' : throw new RuntimeException('Written, but not read.');
            })),
            $this->ask('Tables fit to the program', fn (): string => ($n = count($this->waiting())) === 0 ? 'Yes' : throw new RuntimeException("{$n} changes of the tables are missing.")),
            $this->ask('No centre can read another one', fn (): string => ($bad = $this->separation->problems()) === [] ? 'Yes' : throw new RuntimeException(implode(' ', $bad))),
            $this->ask('Memory', function (): string {
                Cache::put('health', $word = Str::random(8), 60);

                return Cache::get('health') === $word ? 'Works' : throw new RuntimeException('What was put in did not come out.');
            }),
            $this->ask('Papers can be stored and read', function (): string {
                $disk = Storage::disk(config()->string('platform.papers_disk'));
                $disk->put($path = 'health/'.Str::uuid(), 'ok') || throw new RuntimeException('Nothing can be stored.');
                $read = $disk->get($path);
                $disk->delete($path);

                return $read === 'ok' ? 'Yes' : throw new RuntimeException('Stored, but not read.');
            }),
            $this->ask('Keys of the centres open', function (): string {
                $key = random_bytes(32);

                return $this->vault->open($this->vault->lock($key)) === $key ? 'Yes' : throw new RuntimeException('A key does not come back as it was.');
            }),
            $this->ask('Timer', fn (): string => $this->alive('beat:timer')),
            $this->ask('Workers', fn (): string => $this->alive('beat:workers')),
            ...! $page ? [] : [$this->ask('The page to sign in opens', function (): string {
                $answer = app(Kernel::class)->handle(Request::create(route('sign-in')));

                return $answer->getStatusCode() === 200 ? 'Yes' : throw new RuntimeException("Answer {$answer->getStatusCode()}.");
            })],
        ];
    }

    /** @param list<Answer> $checks */
    public function write(string $version, string $step, array $checks): bool
    {
        $ok = array_all($checks, fn (array $c): bool => $c['ok']);
        DB::table('releases')->insert(['cell' => config()->string('platform.cell'), 'version' => mb_substr($version, 0, 60), 'step' => $step, 'ok' => $ok, 'checks' => json_encode($checks, JSON_THROW_ON_ERROR), 'created_at' => now()]);

        return $ok;
    }

    /** @return array<string, string> Changes of the tables that have not run yet: name and file */
    private function waiting(): array
    {
        return array_diff_key($this->migrator->getMigrationFiles([database_path('migrations')]), array_flip(DB::table('migrations')->pluck('migration')->all()));
    }

    private function alive(string $beat): string
    {
        $last = (int) Cache::get($beat, 0);
        $minutes = intdiv(now()->getTimestamp() - $last, 60);

        return match (true) {
            $last === 0 => throw new RuntimeException('No sign of life yet.'),
            $minutes >= self::SILENT => throw new RuntimeException("Silent for {$minutes} minutes."),
            default => 'Alive',
        };
    }

    /**
     * @param  Closure(): string  $question
     * @return Answer
     */
    private function ask(string $title, Closure $question): array
    {
        try {
            return ['title' => $title, 'ok' => true, 'note' => $question()];
        } catch (Throwable $e) {
            return ['title' => $title, 'ok' => false, 'note' => mb_substr($e->getMessage(), 0, 300)];
        }
    }
}
