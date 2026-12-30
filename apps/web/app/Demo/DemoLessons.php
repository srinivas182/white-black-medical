<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Library\Lessons;
use App\Library\LibraryItem;
use App\Library\StarterSet;
use App\Library\StarterSets;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Made-up lessons, a made-up starter set and made-up sums. Nothing about care stands in it. */
final readonly class DemoLessons
{
    /** Topic, name, what was wrong, what they changed, what was different, how they know, weeks, days ago, answers yes, partly, no */
    private const array TOLD = [
        ['waiting', 'One quiet hour at noon (demo)', 'At one the waiting room was full, and the afternoon began late.', 'We keep the last two times before lunch free. Who came late in the morning is seen then.', 'The afternoon begins on time on most days.', 'counted', 8, 40, 5, 1, 1],
        ['desk', 'Papers on one day (demo)', 'People came all day to ask if their form is ready.', 'Forms are signed on one day of the week. The desk says that day at once.', 'Fewer people ask at the desk. Some still come on the wrong day.', 'felt', 12, 25, 3, 2, 0],
        ['supplies', 'A red card in the drawer (demo)', 'We saw that something was empty when we needed it.', 'A red card lies on the last box. Who opens this box puts the card on the desk.', 'It did not work at night, because nobody took the card out.', 'felt', 4, 10, 1, 1, 0],
    ];

    public function __construct(private DemoLibrary $library, private Updates $updates) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        $this->library->fill($centre, $owner, $country);
        $row = Update::query()->firstOrNew(['key' => Lessons::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        StarterSet::query()->where('title', 'like', '%(demo)')->exists() || $this->shelf($country);
        DB::table('choice_sums')->where(['country' => $country->code, 'package' => 'centre'])->exists() || $this->sums($country);
    }

    private function shelf(Country $country): void
    {
        $person = fn (string $end, string $name): HqMember => HqMember::query()->firstOrCreate(['account_id' => Account::forPhone(Phone::from($country->test ? Phone::demo($end) : "080000{$end}"))->id], ['name' => $name, 'role' => 'hq-country-manager']);
        [$one, $two] = [$person('9997', 'Made-up Reader'), $person('9996', 'Made-up Second Reader')];
        $from = LibraryItem::query()->where('title', 'like', '%(demo)')->firstOrFail()->from_centre_id;
        $others = DB::table('library_uses')->join('centres', 'centres.id', '=', 'for_centre_id')->where('centres.name', 'like', 'Made-up centre %')->distinct()->pluck('for_centre_id')->all();

        foreach (self::TOLD as [$topic, $title, $about, $did, $after, $known, $weeks, $ago, $yes, $partly, $no]) {
            $at = now()->subDays($ago);
            $item = (new LibraryItem)->forceFill(['country' => $country->code, 'kind' => 'lesson', 'title' => $title, 'about' => $about, 'body' => ['topic' => $topic, 'did' => $did, 'after' => $after, 'known' => $known, 'weeks' => $weeks], 'from_centre_id' => $from, 'created_at' => $at->copy()->subDays(2), 'medical' => false, 'read_id' => $one->id, 'read_by' => $one->name, 'read_at' => $at, 'out_at' => $at]);
            $item->save();

            foreach ([...array_fill(0, $yes, 'yes'), ...array_fill(0, $partly, 'partly'), ...array_fill(0, $no, 'no')] as $i => $says) {
                DB::table('library_uses')->insert(['item_id' => $item->id, 'for_centre_id' => $others[$i], 'taken_at' => $at->copy()->addDays(1 + $i % 5), 'says' => $says, 'said_at' => $at->copy()->addDays(6)]);
            }
        }

        $items = LibraryItem::query()->where('title', 'like', '%(demo)')->where('country', $country->code)->whereIn('kind', StarterSets::KINDS)->whereNotNull('out_at')->orderBy('title')->pluck('id')->all();
        (new StarterSet)->forceFill(['country' => $country->code, 'title' => 'First month (demo)', 'about' => 'For a small clinic that begins: steps, two lists and one report.', 'packages' => ['solo-gp', 'centre'], 'items' => $items, 'made_id' => $one->id, 'made_by' => $one->name, 'created_at' => now()->subDays(9), 'yes_id' => $two->id, 'yes_by' => $two->name, 'yes_at' => now()->subDays(8)])->save();
    }

    private function sums(Country $country): void
    {
        foreach (['visit' => [15 => 41, 20 => 23, 30 => 9], 'online' => [0 => 22, 1 => 61], 'lead' => [2 => 38, 4 => 14, 12 => 6], 'ahead' => [30 => 33, 60 => 21], 'change' => [12 => 11, 24 => 45]] as $choice => $values) {
            foreach ($values as $value => $n) {
                DB::table('choice_sums')->insert(['country' => $country->code, 'package' => 'centre', 'choice' => $choice, 'value' => (string) $value, 'centres' => $n, 'counted_at' => now()]);
            }
        }

        DB::table('choice_sums')->insert(['country' => $country->code, 'package' => 'centre', 'choice' => 'visit', 'value' => 'rest', 'centres' => null, 'counted_at' => now()]);
    }
}
