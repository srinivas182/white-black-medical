<?php

declare(strict_types=1);

namespace App\Launch;

use App\Activity\ActivityLog;
use App\Connections\HqConnection;
use App\Identity\HqMember;
use App\Safety\NoticeReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What must be true before real patients are in the system. The platform checks what it can, a person confirms the rest. */
final readonly class LaunchList
{
    private const array BY_HAND = [
        'accountant' => ['Accountant checked bills and VAT', 'Tax invoice, credit note, VAT per service.'],
        'lawyer' => ['Health lawyer checked the consent words', 'Also from what age a child decides, and how long we keep things.'],
        'pilot' => ['Pilot centre is agreed', 'Centre, dates, and staff who test.'],
        'apps' => ['App accounts are in the name of the joint venture', 'Expo, Apple and Google. They are needed to build the apps, so they cannot be typed in here.'],
        'doctor' => ['Practising doctor advises us', 'For danger levels and medicine rules.'],
        'stores' => ['Both stores have our answers', 'Data safety, health declaration, age, privacy page read by a lawyer. The texts are ready in docs/stores.'],
    ];

    public function __construct(private ActivityLog $log) {}

    /** @return list<array{key: string, title: string, note: string, auto: bool, done: bool, by: ?string}> */
    public function all(): array
    {
        $ticks = DB::table('launch_checks')->get()->keyBy('key');
        $works = fn (string $kind): bool => HqConnection::query()->where(['kind' => $kind, 'active' => true, 'test_ok' => true])->where('service', '<>', 'test')->exists();
        // The key service is connected together with the hosting. Until then the platform refuses to run in production.
        $list = [
            ['key' => 'sms', 'title' => 'SMS works', 'note' => 'Without it nobody can sign in.', 'auto' => true, 'done' => $works('sms'), 'by' => null],
            ['key' => 'whatsapp', 'title' => 'WhatsApp works', 'note' => 'Meta approves each text first.', 'auto' => true, 'done' => $works('whatsapp'), 'by' => null],
            ['key' => 'vault', 'title' => 'Keys of centres are locked outside our server', 'note' => 'Comes with the hosting account.', 'auto' => true, 'done' => false, 'by' => null],
        ];

        $list[] = ['key' => 'backup', 'title' => 'A backup was put back and compared', 'note' => 'Within the last 31 days, and a backup each night. See Safety.', 'auto' => true, 'done' => NoticeReport::backupIsFresh() && NoticeReport::restoreIsProven(), 'by' => null];

        foreach (self::BY_HAND as $key => [$title, $note]) {
            $tick = $ticks->get($key);
            $list[] = ['key' => $key, 'title' => $title, 'note' => $tick === null ? $note : (string) $tick->note, 'auto' => false, 'done' => $tick !== null, 'by' => $tick === null ? null : $tick->done_by.', '.Carbon::parse($tick->done_at)->setTimezone('Africa/Johannesburg')->format('j M Y')];
        }

        return $list;
    }

    public function mark(string $key, bool $done, string $note, HqMember $by): void
    {
        abort_unless(array_key_exists($key, self::BY_HAND), 404);
        DB::table('launch_checks')->where('key', $key)->delete();
        $done && DB::table('launch_checks')->insert(['key' => $key, 'note' => $note, 'done_by' => $by->name, 'done_at' => now()]);
        $this->log->hq($by, $done ? 'launch.ticked' : 'launch.taken_back', ['check' => $key]);
    }
}
