<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Moving\ImportBook;
use App\Security\CentreKeys;
use App\Start\CentreStart;
use App\Start\Practice;
use App\Start\StartGuide;
use App\Start\StartRules;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** The setup guide, bringing in a list, and practice for one centre. For HQ some new centres that are at different steps. */
final readonly class DemoStart
{
    private const array CENTRES = [['Umhlanga Family Practice', 3, 5, 1, null, ''], ['Khayelitsha Day Clinic', 9, 3, 6, null, 'Waits for the list of the old program'], ['Mbombela Women and Baby Clinic', 14, 6, 8, 0, 'Asked us to help with the prices'], ['Dr Farouk Adams', 4, 2, 1, null, ''], ['Polokwane Medical Centre', 24, 9, 12, null, ''], ['Knysna Physio and Rehab', 17, 9, 10, null, ''], ['Tembisa Health Point', 33, 9, 26, null, ''], ['Gqeberha Eye Centre', 41, 4, 21, null, '']];

    public function __construct(private Updates $updates, private StartRules $rules, private CentreKeys $keys) {}

    public function fill(Centre $centre): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([StartGuide::UPDATE, ImportBook::UPDATE, Practice::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
    }

    /** Only their names and steps. There is nobody inside. */
    public function board(): void
    {
        $keys = array_column($this->rules->steps, 'key');

        foreach (self::CENTRES as [$name, $days, $done, $quiet, $next, $note]) {
            if (Centre::query()->where('name', $name)->exists()) {
                continue;
            }

            $centre = Centre::create(['name' => $name, 'package' => 'centre', 'cell' => config()->string('platform.cell'), 'country' => config()->string('platform.country'), 'locked_key' => $this->keys->newLockedKey(), 'first_opened_at' => now()->subDays($days)]);
            $centre->forceFill(['created_at' => now()->subDays($days)])->save();
            $ready = $done === count($keys);
            CentreStart::create([
                'for_centre_id' => $centre->id, 'done' => array_slice($keys, 0, $done), 'patients' => $done > 6 ? 40 + $days * 9 : 0, 'moved_at' => now()->subDays($quiet),
                'seen_at' => $ready ? $centre->created_at->copy()->addHours(20 + $days) : null, 'ready_at' => $ready ? now()->subDays($quiet) : null, 'note' => $note === '' ? null : $note, 'next_on' => $next === null ? null : now()->addDays($next)->toDateString(), 'noted_by' => $note === '' ? null : 'Lindiwe Maseko',
            ]);
        }
    }
}
