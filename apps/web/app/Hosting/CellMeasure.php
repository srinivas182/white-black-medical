<?php

declare(strict_types=1);

namespace App\Hosting;

use App\Centres\Centre;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FileAttributes;
use Throwable;

/** Once a night: how big is this cell? Only sums leave a centre: how many patients, and how many messages HQ pays for. */
final readonly class CellMeasure
{
    /** Ways that cost money for each message */
    private const array PAID = ['sms', 'whatsapp'];

    public function __construct(private HostingRules $rules, private CentreContext $context) {}

    public function run(): void
    {
        $packages = [];
        $messages = 0;
        $since = now()->subDays($this->rules->monthDays);

        foreach (Centre::query()->where('cell', config()->string('platform.cell'))->whereNull('practice_of')->where('status', '<>', 'retired')->lazyById(200) as $centre) {
            try {
                [$people, $sent] = $this->context->run($centre->id, function () use ($since): array {
                    // A centre with its own service pays it itself.
                    $own = CentreConnection::query()->where('active', true)->whereIn('kind', self::PAID)->pluck('kind')->all();

                    return [Patient::query()->count(), CentreMessage::query()->where('state', 'sent')->where('created_at', '>=', $since)->whereIn('way', array_values(array_diff(self::PAID, $own)))->count()];
                });
            } catch (Throwable $e) {
                // One centre with a problem must not stop the others.
                report($e);

                continue;
            }

            $row = $packages[$centre->package] ?? ['centres' => 0, 'patients' => 0, 'messages' => 0];
            $packages[$centre->package] = ['centres' => $row['centres'] + 1, 'patients' => $row['patients'] + $people, 'messages' => $row['messages'] + $sent];
            $messages += $sent;
        }

        $messages += DB::table('hq_messages')->where('state', 'sent')->where('created_at', '>=', $since)->whereIn('way', self::PAID)->count();
        /** @var list<object{name: string, bytes: int}> $tables */
        $tables = DB::select("select relname as name, pg_total_relation_size(oid) as bytes from pg_class where relkind = 'r' and relnamespace = 'public'::regnamespace order by 2 desc limit 10");
        CellSize::query()->updateOrCreate(['day' => Country::here()->today()->toDateString()], [
            'centres' => array_sum(array_column($packages, 'centres')), 'database_bytes' => (int) DB::scalar('select pg_database_size(current_database())'), 'file_bytes' => $this->files(), 'messages' => $messages,
            'packages' => $packages, 'tables' => array_map(fn (object $t): array => ['name' => $t->name, 'bytes' => (int) $t->bytes], $tables),
        ]);
        CellSize::query()->where('day', '<', Country::here()->today()->subDays($this->rules->keepDays)->toDateString())->delete();
    }

    /** The list of a store has the sizes in it, so no file is opened. */
    private function files(): ?int
    {
        try {
            $bytes = 0;

            foreach (Storage::disk(config()->string('platform.papers_disk'))->getDriver()->listContents('', true) as $file) {
                $bytes += $file instanceof FileAttributes ? (int) $file->fileSize() : 0;
            }

            return $bytes;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
