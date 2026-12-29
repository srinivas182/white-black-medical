<?php

declare(strict_types=1);

namespace App\Demo;

use App\Access\Ability;
use App\Booking\BookingSettings;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Safety\WorkPaper;
use App\Scripts\Prescriber;
use App\Scripts\Prescription;
use App\Scripts\ScriptDesk;
use App\Shelf\Dispensary;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfMove;
use App\Shelf\ShelfName;
use App\Shelf\ShelfStock;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** A shelf with invented goods. Batch B200 of the bandage was used for four patients, so it can be pulled back in a demo. */
final readonly class DemoShelf
{
    /** Name, strength, unit, schedule, least, then batches: number, days until the end, how many, place */
    private const array ITEMS = [
        ['Exampril', '10 mg', 'tablets', '3', 60, [['EX101', 25, 56, 'Medicine cupboard'], ['EX140', 400, 140, 'Medicine cupboard']]],
        ['Testacillin', '500 mg', 'capsules', '4', 100, [['TC77', 210, 60, 'Medicine cupboard']]],
        ['Invental', '5 mg', 'tablets', '5', 30, [['IV9', 330, 90, 'Locked cupboard']]],
        ['Mordemol', '10 mg', 'injections', '6', 5, [['MD3', 500, 20, 'Locked cupboard']]],
        ['Demozol syrup', '5 mg', 'ml', '2', 200, [['DZ5', 48, 500, 'Medicine cupboard']]],
        ['Wound bandage', '10 cm', 'pieces', null, 20, [['B200', 300, 24, 'Treatment room'], ['B198', 12, 6, 'Treatment room']]],
        ['Gloves', 'Medium', 'pieces', null, 200, [['', null, 120, 'Treatment room']]],
        ['Syringe', '5 ml', 'pieces', null, 50, [['S50', 700, 180, 'Store room']]],
    ];

    public function __construct(private Updates $updates, private ShelfBook $book, private CareBook $care, private ScriptDesk $desk, private Dispensary $dispensary) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => ShelfBook::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $today = $country->today();
        $people = StaffMember::query()->get();
        $nurse = $people->firstOrFail(fn (StaffMember $m): bool => in_array('nurse', $m->roles, true));
        StaffMember::query()->whereKey($nurse->id)->update(['status' => 'active']);
        // Somebody else, when the owner has no role that gives out medicine.
        $keeper = $owner->may(Ability::Dispense) ? $owner : $nurse;
        $settings = BookingSettings::current();
        $settings->phone === '' && $settings->fill(['phone' => '011 555 0100'])->save();
        WorkPaper::create(['staff_member_id' => $owner->id, 'kind' => 'dispensing', 'number' => 'DL 0000001', 'ends_on' => $today->copy()->addYear()->toDateString()]);

        foreach (self::ITEMS as [$name, $strength, $unit, $schedule, $least, $batches]) {
            $item = $this->book->saveItem(null, ['name' => $name, 'strength' => $strength, 'unit' => $unit, 'schedule' => $schedule, 'book' => $schedule === '5', 'least' => $least, 'code' => $name === 'Exampril' ? '06001234567899' : null], $keeper);

            foreach ($batches as [$batch, $days, $amount, $place]) {
                $this->book->put($item, $place, $batch, $days === null ? null : $today->copy()->addDays($days)->toDateString(), $amount, 'Demo Wholesaler, 1 Main Road, Demo Town', null, (string) str()->uuid(), $country, $keeper);
            }
        }

        // One line of the book has its second name, the others wait for the nurse.
        ShelfName::create(['move_id' => ShelfMove::query()->whereHas('item', fn ($q) => $q->where('book', true))->orderBy('id')->firstOrFail()->id, 'staff_member_id' => $keeper->id === $nurse->id ? $owner->id : $nurse->id]);
        $bandage = ShelfStock::query()->where('batch', 'B200')->firstOrFail();
        $patients = Patient::query()->orderBy('file_number')->limit(5)->get();

        foreach ($patients->take(4) as $i => $patient) {
            $this->care->treat($patient, null, 'Wound cleaned, new bandage', [], (string) str()->uuid(), $country, $nurse, [['stock' => $bandage->id, 'count' => 1 + $i % 2]]);
        }

        if ((Prescriber::of($owner->id)?->details['credential'] ?? '') === '' || ! $country->hasRulesFor('scripts')) {
            return;
        }

        $script = $this->desk->sign($patients[0], ['items' => [['name' => 'Exampril', 'strength' => '10 mg', 'form' => 'tablet', 'quantity' => 28, 'how' => '1 in the morning', 'schedule' => '3', 'repeats' => 5], ['name' => 'Invental', 'strength' => '5 mg', 'form' => 'tablet', 'quantity' => 30, 'how' => '1 at night', 'schedule' => '5', 'repeats' => 0]], 'allergies' => 'Penicillin: rash', 'takes' => '', 'address' => '7 Mandela Road, Soweto', 'way' => 'service', 'pin' => '1234', 'reasons' => [], 'key' => (string) str()->uuid()], $centre, $owner);
        $script instanceof Prescription && $this->dispensary->prepare($script->id, 1, ShelfItem::query()->where('name', 'Invental')->firstOrFail(), 30, false, false, (string) str()->uuid(), $centre, $nurse);
    }
}
