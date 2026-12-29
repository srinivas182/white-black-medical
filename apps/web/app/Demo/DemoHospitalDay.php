<?php

declare(strict_types=1);

namespace App\Demo;

use App\Booking\CareLink;
use App\Booking\VisitForm;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\HospitalDay\DayDesk;
use App\HospitalDay\FoodChoice;
use App\HospitalDay\FoodDish;
use App\HospitalDay\FoodKind;
use App\HospitalDay\FoodMeal;
use App\HospitalDay\MealDesk;
use App\HospitalDay\PatientNeed;
use App\HospitalDay\RoundQuestion;
use App\Identity\Account;
use App\Identity\Phone;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Stay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A day in hospital, with a menu, wishes and questions. Everything is made up, also the food. After DemoWardNurse. */
final readonly class DemoHospitalDay
{
    public function __construct(private Updates $updates, private DayDesk $desk, private MealDesk $meals) {}

    /** @param  string  $phone  Of a patient who is in hospital now. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => DayDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $all = StaffMember::query()->where('status', 'active')->orderBy('id')->get();
        $grace = $all->firstWhere('name', 'Sister Grace Moloi') ?? $owner;
        $doctor = $all->firstWhere('name', 'Dr Lindiwe Khumalo') ?? $owner;
        $key = fn (): string => (string) str()->uuid();
        array_map(fn (string $n) => $this->meals->kind(null, $n, true, $owner), ['Without meat', 'Soft']);
        $kinds = FoodKind::query()->pluck('id', 'name')->map(strval(...));
        array_map(fn (array $m) => $this->meals->meal(null, ['name' => $m[0], 'at' => $m[1], 'until' => $m[2], 'day_before' => $m[3], 'active' => true], $owner), [['Breakfast', '07:00', '18:00', true], ['Lunch', '12:30', '09:00', false], ['Supper', '17:30', '14:00', false]]);
        $of = FoodMeal::query()->pluck('id', 'name')->map(strval(...));
        $dish = fn (string $name, string $words, array $meals, array $for) => $this->meals->dish(null, ['name' => $name, 'words' => $words, 'meals' => array_values(array_map(fn (string $m): string => (string) $of[$m], $meals)), 'kinds' => array_values(array_map(fn (string $k): string => (string) $kinds[$k], $for)), 'days' => [], 'active' => true], $owner);
        $dish('Porridge', 'Maize, milk, sugar', ['Breakfast'], ['Without meat', 'Soft']);
        $dish('Bread and egg', 'Wheat, egg, butter', ['Breakfast'], ['Without meat']);
        $dish('Chicken stew with rice', 'Chicken, rice, carrot, onion', ['Lunch', 'Supper'], []);
        $dish('Bean curry with pap', 'Beans, tomato, onion, maize', ['Lunch', 'Supper'], ['Without meat']);
        $dish('Pumpkin soup', 'Pumpkin, milk, onion', ['Lunch', 'Supper'], ['Without meat', 'Soft']);
        $stays = Stay::query()->with('patient')->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(7)->get()->all();

        if (count($stays) < 6) {
            return;
        }

        foreach ([1 => 'Egg', 3 => 'Milk makes her ill. Penicillin'] as $i => $words) {
            $stays[$i]->visit_id === null || VisitForm::query()->updateOrCreate(['visit_id' => $stays[$i]->visit_id], ['health' => ['medicines' => '', 'allergies' => $words, 'more' => '']]);
        }

        $this->meals->rule($stays[0]->id, ['eats' => true, 'kind' => (string) $kinds['Soft'], 'words' => 'Made-up example: cut everything small', 'key' => $key()], $grace);
        $this->meals->rule($stays[4]->id, ['eats' => false, 'kind' => null, 'words' => 'Made-up example: until somebody of the ward calls', 'key' => $key()], $grace);
        $dishes = FoodDish::query()->pluck('id', 'name')->map(strval(...));
        $today = $country->today();

        foreach ([$today->toDateString(), $today->copy()->addDay()->toDateString()] as $n => $day) {
            foreach (['Breakfast' => ['Porridge', 'Porridge', 'Bread and egg', 'Bread and egg', 'Porridge', null], 'Lunch' => ['Pumpkin soup', 'Chicken stew with rice', 'Bean curry with pap', 'Pumpkin soup', 'Bean curry with pap', null], 'Supper' => ['Chicken stew with rice', 'Bean curry with pap', 'Chicken stew with rice', 'Chicken stew with rice', 'Bean curry with pap', null]] as $meal => $picks) {
                foreach ($picks as $i => $name) {
                    // Whoever has the phone chooses for tomorrow alone.
                    ($i === 1 && $n === 1) || ($i === 2 && $meal === 'Supper') || FoodChoice::create(['stay_id' => $stays[$i]->id, 'patient_id' => $stays[$i]->patient_id, 'day' => $day, 'meal_id' => (string) $of[$meal], 'dish_id' => $name === null ? null : (string) $dishes[$name], 'made_by' => $i % 2 === 0 ? $grace->id : null, 'key' => $key()]);
                }
            }
        }

        $hour = fn (int $minutes): Carbon => now()->addMinutes($minutes)->setTimezone($country->timezone);
        $line = function (int $i, string $words, ?Carbon $at, int $days = 0) use ($stays, $country, $key, $grace, $today): void {
            $day = $at?->toDateString() ?? $today->copy()->addDays($days)->toDateString();
            $day > $today->copy()->addDay()->toDateString() || $day < $today->toDateString() || $this->desk->line($stays[$i]->id, ['words' => $words, 'day' => $day, 'at' => $at?->format('H:i'), 'task' => null, 'key' => $key()], $country, $grace);
        };
        $line(1, 'Somebody walks with you to the window', $hour(20));
        $line(1, 'You are brought to the X-ray', $hour(150));
        $line(1, 'The physiotherapist visits you', null, 1);
        $line(5, 'The doctor comes to see you', $hour(-50));
        $need = function (int $i, string $kind, ?string $words, int $ago, ?int $coming = null, ?int $done = null) use ($stays, $key, $grace): void {
            $n = new PatientNeed(['stay_id' => $stays[$i]->id, 'patient_id' => $stays[$i]->patient_id, 'kind' => $kind, 'words' => $words, 'by' => $stays[$i]->patient->first_name, 'key' => $key(), 'coming_at' => $coming === null ? null : now()->subMinutes($ago - $coming), 'coming_by' => $coming === null ? null : $grace->id, 'done_at' => $done === null ? null : now()->subMinutes($ago - $done), 'done_by' => $done === null ? null : $grace->id]);
            $n->created_at = now()->subMinutes($ago);
            $n->save();
        };
        $need(5, 'pain', 'It got stronger since lunch', 4);
        $need(3, 'warm', null, 11);
        $need(0, 'water', null, 7, 3);

        foreach (range(1, 14) as $n) {
            $need($n % 6, ['water', 'toilet', 'warm', 'talk', 'pain'][$n % 5], null, $n * 43 + 20, 2 + $n % 7, 6 + $n % 9);
        }

        $ask = function (int $i, string $words, int $ago, ?string $answer = null) use ($stays, $key, $doctor): void {
            $q = new RoundQuestion(['stay_id' => $stays[$i]->id, 'patient_id' => $stays[$i]->patient_id, 'words' => $words, 'by' => $stays[$i]->patient->first_name, 'key' => $key(), 'answer' => $answer, 'answered_at' => $answer === null ? null : now()->subMinutes($ago - 60), 'answered_by' => $answer === null ? null : $doctor->id]);
            $q->created_at = now()->subMinutes($ago);
            $q->save();
        };
        $ask(1, 'May I walk to the garden alone?', 300, 'Yes, when somebody of the ward knows it. (Made-up example)');
        $ask(1, 'When can I go home?', 45);
        $ask(2, 'May my sister bring food from home?', 90);
        $ask(2, 'Why do I get up only with help?', 70);

        if ($phone !== '') {
            $p = $stays[1]->patient;
            $person = Account::forPhone(Phone::from($phone))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => $p->first_name, 'last_name' => $p->last_name, 'birth_date' => $p->birth_date]);
            CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $p->id, 'checked_at' => now(), 'sees_all' => true]);
        }
    }
}
