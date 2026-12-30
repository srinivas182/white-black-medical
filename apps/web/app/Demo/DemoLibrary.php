<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Library\Library;
use App\Library\LibraryItem;
use App\Quality\TaskDesk;
use App\Reports\ReportDesk;
use App\Security\CentreKeys;
use App\Updates\Update;
use App\Updates\Updates;
use App\Ways\WayRules;
use Illuminate\Support\Facades\DB;

/** A shelf with made-up things of made-up centres. Nothing about care stands in it. */
final readonly class DemoLibrary
{
    /** Kind, title, what for, body, days ago, answers yes, partly, no */
    private const array SHELF = [
        ['way', 'Quick visit for a paper (demo)', 'For somebody who only needs a sick note or a form. Fewer people wait in the room at noon.', [['identity', 'before'], ['Ask which form it is', 'before', 'desk'], ['allergies', 'before'], ['explain', 'with'], ['note', 'with'], ['bill', 'after']], 30, 6, 1, 1],
        ['list', 'Front desk in the morning (demo)', 'For who opens the desk. We forgot the printer less often.', ['The printer has paper', 'The queue screen is on', 'The first drawer is counted', 'Yesterday\'s calls are answered'], 21, 5, 2, 0],
        ['list', 'Waiting room (demo)', 'A short walk at noon. People complain less about it.', ['There are free chairs', 'Drinking water is there', 'The toilets are clean', 'The sign to the exit can be seen'], 12, 2, 1, 0],
        ['report', 'Who came without a time (demo)', 'Shows on which weekdays you need one more person at the desk.', ['measure' => 'visits', 'split' => 'weekday', 'period' => 'month', 'filters' => []], 6, 0, 0, 0],
    ];

    public function __construct(private Updates $updates, private CentreKeys $keys) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([Library::UPDATE, TaskDesk::UPDATE, ReportDesk::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        LibraryItem::query()->where('title', 'like', '%(demo)')->exists() || $this->shelf($country);
        $first = LibraryItem::query()->where('title', self::SHELF[1][1])->value('id');
        DB::table('library_uses')->insertOrIgnore(['item_id' => $first, 'for_centre_id' => $centre->id, 'taken_at' => now()->subDays(3)]);
    }

    private function shelf(Country $country): void
    {
        $reader = HqMember::query()->firstOrCreate(['account_id' => Account::forPhone(Phone::from($country->test ? Phone::demo('9997') : '0800009997'))->id], ['name' => 'Made-up Reader', 'role' => 'hq-country-manager']);
        // Retired, so no list and no job ever sees them.
        $centres = array_map(fn (int $i): string => Centre::create(['name' => "Made-up centre {$i}", 'package' => 'centre', 'cell' => config()->string('platform.cell'), 'country' => $country->code, 'status' => 'retired', 'locked_key' => $this->keys->newLockedKey()])->id, range(1, 9));

        foreach (self::SHELF as $n => [$kind, $title, $about, $body, $ago, $yes, $partly, $no]) {
            $at = now()->subDays($ago);
            $item = (new LibraryItem)->forceFill(['country' => $country->code, 'kind' => $kind, 'title' => $title, 'about' => $about, 'body' => match ($kind) {
                'way' => ['steps' => array_map($this->step(...), $body)], 'list' => ['lines' => $body, 'every' => 1], default => $body
            }, 'from_centre_id' => $centres[8], 'created_at' => $at->copy()->subDays(2), 'medical' => false, 'read_id' => $reader->id, 'read_by' => $reader->name, 'read_at' => $at, 'out_at' => $at]);
            $item->save();

            foreach ([...array_fill(0, $yes, 'yes'), ...array_fill(0, $partly, 'partly'), ...array_fill(0, $no, 'no')] as $i => $says) {
                DB::table('library_uses')->insert(['item_id' => $item->id, 'for_centre_id' => $centres[$i], 'taken_at' => $at->copy()->addDays(1 + $i % 5), 'says' => $says, 'said_at' => $at->copy()->addDays(5)]);
            }
        }

        (new LibraryItem)->forceFill(['country' => $country->code, 'kind' => 'list', 'title' => 'End of the day (demo)', 'about' => 'For who locks the door. Nobody has to drive back at night.', 'body' => ['lines' => ['All windows are closed', 'The drawers are counted', 'The back door is locked'], 'every' => 1], 'from_centre_id' => $centres[7], 'created_at' => now()->subDays(2)])->save();
    }

    /**
     * @param  array{0: string, 1: string, 2?: string}  $s
     * @return array<string, mixed>
     */
    private function step(array $s): array
    {
        $own = isset($s[2]);

        return ['key' => $own ? null : $s[0], 'title' => $own ? $s[0] : (string) (app(WayRules::class)->ready[$s[0]]['title'] ?? $s[0]), 'note' => '', 'part' => $s[1], 'who' => $s[2] ?? (string) (app(WayRules::class)->ready[$s[0]]['who'] ?? 'any'), 'must' => true, 'sign' => false, 'minutes' => null, 'place' => false, 'photo' => 'none'];
    }
}
