<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\BillSettings;
use App\Booking\CareLink;
use App\Care\CareBook;
use App\Care\Treatment;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Diary\Visit;
use App\Eyes\EyeRules;
use App\Eyes\GlassesScript;
use App\Http\Middleware\KnowThePerson;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Prices\Service;
use App\Specialists\SpecialistLine;
use App\Teeth\DentalPlan;
use App\Teeth\ToothMark;
use App\Tenancy\CentreContext;
use App\Therapy\TherapyPlan;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const SPEC_OWNER = '0821261001';
const SPEC_ALL = '0821261002';
const SPEC_NURSE = '0821261003';
const SPEC_DESK = '0821261004';
const SPEC_OTHER = '0821261005';
const SPEC_ME = '0721261006';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-06-07 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', SPEC_OWNER);
    $this->turn = function (string $state = 'done'): void {
        foreach (['teeth', 'eyes', 'therapy'] as $key) {
            Update::query()->updateOrCreate(['key' => $key], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        }

        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    $this->za = Country::of('ZA');
    ($this->in)(function (): void {
        $owner = StaffMember::query()->oldest()->firstOrFail();

        foreach ([[SPEC_ALL, ['dentist-and-oral-hygienist', 'optometrist', 'allied-health-therapist']], [SPEC_NURSE, ['nurse']], [SPEC_DESK, ['receptionist']]] as [$phone, $roles]) {
            app(Team::class)->invite(Phone::from($phone), 'Person '.$roles[0], $roles, $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        BillSettings::current()->fill(['address' => '1 Main Road'])->save();

        foreach (['Filling' => 78_000, 'Out' => 69_000] as $name => $cents) {
            $s = Service::create(['name' => $name, 'kind' => 'treatment', 'minutes' => 30, 'vat_kind' => 'exempt']);
            app(PriceBook::class)->set($s, Payer::Cash, $cents, '2027-06-07', null, $this->za, $owner);
        }

        Service::create(['name' => 'Free', 'kind' => 'treatment', 'minutes' => 30, 'vat_kind' => 'exempt']);
    });
    $this->me = fn () => at($this, SPEC_ALL, $this->centre);
    $this->props = fn ($r): array => json_decode(json_encode($r->assertOk()->viewData('page')['props']), true);
    $this->patient = fn (string $born = '1985-01-01'): string => ($this->in)(function () use ($born): string {
        $n = (int) Patient::query()->max('file_number') + 1;

        return Patient::create(['file_number' => $n, 'first_name' => "Name{$n}", 'last_name' => 'Dube', 'birth_date' => $born, 'id_kind' => 'none', 'sex' => 'female', 'payer' => 'cash', 'phone' => '+2772555'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'messages' => 'yes', 'birth_mark' => "b{$n}", 'name_marks' => '{}', 'seconds' => 30, 'registered_by' => StaffMember::query()->oldest()->firstOrFail()->id])->id;
    });
    $this->service = fn (string $name): string => ($this->in)(fn (): string => Service::query()->where('name', $name)->sole()->id);
    $this->key = fn (): string => (string) Str::uuid();
    // An account that sees this file.
    $this->link = function (string $patient, string $relation = 'self', string $born = '1985-01-01'): Account {
        $account = Account::forPhone(Phone::from(SPEC_ME));
        $account->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Zoe', 'last_name' => 'Dube', 'birth_date' => '1985-01-01']);
        $person = $relation === 'self' ? $account->people()->sole() : $account->people()->create(['first_name' => 'Kid', 'last_name' => 'Dube', 'birth_date' => $born, 'relation' => $relation]);
        CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $patient, 'checked_at' => now(), 'sees_all' => true]);

        return $account;
    };
    $this->mine = function (Account $a): array {
        app()->forgetScopedInstances();

        return ($this->props)($this->withoutMiddleware(KnowThePerson::class)->actingAs($a)->get('/me/treatment'))['mine'];
    };

    // Teeth
    $this->mouth = fn (string $p): array => ($this->props)(($this->me)()->get("/centre/teeth/patients/{$p}"))['file'];
    $this->mark = fn (string $p, int $tooth, string $what, array $sides = [], string $words = '') => ($this->me)()->post("/centre/teeth/patients/{$p}/marks", ['tooth' => $tooth, 'what' => $what, 'surfaces' => $sides, 'words' => $words, 'key' => ($this->key)()]);
    $this->plan = function (string $p, array $items, array $more = []): array {
        ($this->me)()->post("/centre/teeth/patients/{$p}/plans", ['key' => ($this->key)(), 'title' => 'Plan', 'other' => 'Wait', 'risks' => 'Pain', 'items' => $items, ...$more])->assertSessionHas('message.kind', 'done');

        return ($this->mouth)($p)['plans'][0];
    };
    $this->item = fn (int $tooth, string $job, string $service, array $sides = []): array => ['step' => 1, 'tooth' => $tooth, 'job' => $job, 'surfaces' => $sides, 'words' => '', 'service' => ($this->service)($service)];
    $this->agree = function (array $plan): void {
        ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/offer", ['total' => $plan['total']])->assertSessionHas('message.kind', 'done');
        ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/answer", ['yes' => true, 'total' => $plan['total'], 'by' => 'patient', 'who' => 'Zoe'])->assertSessionHas('message.kind', 'done');
    };

    // Eyes
    $this->eye = fn (array $more = []): array => [...['plain' => '6/12', 'sphere' => '-1.00', 'cylinder' => '', 'axis' => '', 'add' => '', 'best' => '6/6', 'half' => '31', 'height' => ''], ...$more];
    $this->test = fn (string $p, array $r = [], array $l = [], array $more = []) => ($this->me)()->post("/centre/eyes/patients/{$p}/tests", ['key' => ($this->key)(), 'day' => '2027-06-07', 'reason' => 'Far', 'right' => ($this->eye)($r), 'left' => ($this->eye)($l), ...$more]);
    $this->eyes = fn (string $p): array => ($this->props)(($this->me)()->get("/centre/eyes/patients/{$p}"))['file'];
    $this->sign = fn (string $p, array $more = []) => ($this->me)()->post("/centre/eyes/patients/{$p}/scripts", ['key' => ($this->key)(), 'test' => ($this->eyes)($p)['tests'][0]['id'], 'kind' => 'far', 'lens' => 'Clear 1.5', 'months' => 12, 'way' => 'paper', 'looked' => true, 'in_app' => true, ...$more]);

    // Therapy
    $this->begin = function (string $p, array $more = []): string {
        ($this->me)()->post("/centre/therapy/new/{$p}", ['key' => ($this->key)(), 'kind' => 'physio', 'problem' => 'Stiff knee', 'goal' => 'Stairs', 'measure' => 'Bend', 'unit' => 'degrees', 'start' => 60, 'target' => 120, 'sessions' => 6, 'stop_at' => 6, 'by' => 'patient', 'agreed' => true, 'in_app' => true, ...$more])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => TherapyPlan::query()->where('patient_id', $p)->sole()->id);
    };
    $this->therapy = fn (string $plan): array => ($this->props)(($this->me)()->get("/centre/therapy/{$plan}"))['file'];
    $this->move = fn (string $plan, string $title = 'Bend', array $more = []) => ($this->me)()->post("/centre/therapy/{$plan}/exercises", ['title' => $title, 'how' => 'Slowly', 'amount' => '10 times', 'days' => [], ...$more]);
});

it('keeps the chart from all lines, and never changes one', function (): void {
    $p = ($this->patient)();
    ($this->mark)($p, 36, 'decay', ['O', 'M'])->assertSessionHas('message.kind', 'done');
    ($this->mark)($p, 36, 'decay', ['O', 'M'])->assertSessionHas('message.kind', 'stopped');
    ($this->mark)($p, 36, 'filling', ['B'])->assertSessionHas('message.kind', 'done');
    ($this->mark)($p, 55, 'loose')->assertSessionHas('message.kind', 'done');
    ($this->mark)($p, 56, 'loose')->assertSessionHas('message.kind', 'stopped');
    ($this->mark)($p, 14, 'moved')->assertSessionHas('message.kind', 'stopped');
    ($this->mark)($p, 14, 'moved', [], 'Where 13 was')->assertSessionHas('message.kind', 'done');
    $file = ($this->mouth)($p);
    expect(array_column($file['teeth'][36], 'what'))->toBe(['decay', 'filling'])->and(array_keys($file['teeth']))->toEqualCanonicalizing([36, 55, 14]);

    // Missing takes everything else of this tooth away, and then nothing can hurt there.
    ($this->mark)($p, 36, 'missing')->assertSessionHas('message.kind', 'done');
    expect(array_column(($this->mouth)($p)['teeth'][36], 'what'))->toBe(['missing']);
    ($this->mark)($p, 36, 'decay')->assertSessionHas('message.kind', 'stopped');
    ($this->mark)($p, 36, 'implant')->assertSessionHas('message.kind', 'done');
    $line = array_find(($this->mouth)($p)['marks'], fn (array $m): bool => $m['title'] === 'Missing');
    ($this->me)()->post("/centre/teeth/patients/{$p}/marks/{$line['id']}/back", ['why' => 'Wrong file'])->assertSessionHas('message.kind', 'done');
    ($this->me)()->post("/centre/teeth/patients/{$p}/marks/{$line['id']}/back", ['why' => 'Wrong file'])->assertSessionHas('message.kind', 'stopped');
    $file = ($this->mouth)($p);
    expect(array_column($file['teeth'][36], 'what'))->toBe(['decay', 'filling', 'implant'])->and(array_find($file['marks'], fn (array $m): bool => $m['id'] === $line['id'])['gone']['why'])->toBe('Wrong file');

    foreach (['tooth_marks', 'eye_tests', 'therapy_sessions', 'therapy_ticks', 'specialist_lines'] as $table) {
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table($table)->update(['patient_id' => (string) Str::uuid()]))))->toThrow(QueryException::class);
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table($table)->delete())))->toThrow(QueryException::class);
    }

    // What stands there is locked.
    expect(($this->in)(fn (): string => (string) DB::table('tooth_marks')->value('about')))->not->toContain('decay')->and(($this->in)(fn (): string => (string) DB::table('specialist_lines')->value('words')))->not->toContain('Tooth');
});

it('shows a plan only with all prices, and holds the price', function (): void {
    $p = ($this->patient)();
    $plan = ($this->plan)($p, [($this->item)(36, 'filling', 'Filling', ['O']), ($this->item)(48, 'out', 'Free')]);
    expect($plan)->toMatchArray(['state' => 'draft', 'total' => 78_000, 'missingPrices' => 1]);
    ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/offer", ['total' => 78_000])->assertSessionHas('message.kind', 'stopped');
    ($this->me)()->get("/centre/teeth/plans/{$plan['id']}/paper")->assertRedirect();
    $plan = ($this->plan)($p, [($this->item)(36, 'filling', 'Filling', ['O']), ($this->item)(48, 'out', 'Out')], ['plan' => $plan['id']]);
    expect($plan['total'])->toBe(147_000)->and(($this->mouth)($p)['plans'])->toHaveCount(1);
    ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/offer", ['total' => 1])->assertSessionHas('message.kind', 'stopped');
    // Nobody of the family has the app.
    ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/offer", ['total' => 147_000, 'in_app' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/offer", ['total' => 147_000])->assertSessionHas('message.kind', 'done');

    // Dearer tomorrow. The patient still gets the old price.
    ($this->in)(fn () => app(PriceBook::class)->set(Service::query()->where('name', 'Filling')->sole(), Payer::Cash, 90_000, '2027-06-08', null, $this->za, StaffMember::query()->oldest()->firstOrFail()));
    $this->travel(1)->days();
    $now = ($this->mouth)($p)['plans'][0];
    expect($now)->toMatchArray(['total' => 147_000, 'state' => 'offered', 'until' => '2027-07-07'])->and($now['items'][0])->toMatchArray(['price' => 78_000, 'priceNow' => 90_000]);
    ($this->props)(($this->me)()->get("/centre/teeth/plans/{$plan['id']}/paper"));

    // Nothing is done without a yes, and a yes only to what was seen.
    $done = fn (array $more) => ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/items/{$now['items'][0]['id']}/done", ['tooth' => 36, 'looked' => true, 'key' => ($this->key)(), ...$more]);
    $done([])->assertSessionHas('message.kind', 'stopped');
    ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/answer", ['yes' => true, 'total' => 5, 'by' => 'patient', 'who' => 'Zoe'])->assertSessionHas('message.kind', 'stopped');
    $this->travel(40)->days();
    expect(($this->mouth)($p)['plans'][0]['state'])->toBe('over');
    ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/answer", ['yes' => true, 'total' => 147_000, 'by' => 'patient', 'who' => 'Zoe'])->assertSessionHas('message.kind', 'stopped');
    ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/withdraw")->assertSessionHas('message.kind', 'done');
    expect(($this->mouth)($p)['plans'][0])->toMatchArray(['state' => 'draft', 'total' => 159_000]);
});

it('does the right tooth, puts it on the bill, and takes it back', function (): void {
    $p = ($this->patient)();
    ($this->mark)($p, 36, 'decay', ['O']);
    ($this->mark)($p, 36, 'broken', ['B']);
    $visit = ($this->in)(fn (): string => Visit::create(['patient_id' => $p, 'staff_member_id' => StaffMember::query()->oldest()->firstOrFail()->id, 'service_id' => Service::query()->where('name', 'Free')->sole()->id, 'starts_at' => now(), 'ends_at' => now()->addMinutes(30), 'state' => 'inside', 'key' => ($this->key)(), 'booked_by' => StaffMember::query()->oldest()->firstOrFail()->id])->id);
    $plan = ($this->plan)($p, [($this->item)(36, 'filling', 'Filling', ['O']), ($this->item)(48, 'out', 'Out')]);
    ($this->agree)($plan);
    [$fill, $out] = $plan['items'];
    $do = fn (array $item, array $more) => ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/items/{$item['id']}/done", ['looked' => true, 'key' => ($this->key)(), ...$more]);
    $do($out, ['tooth' => 38])->assertSessionHas('message.kind', 'stopped');
    $do($out, [])->assertSessionHas('message.kind', 'stopped');
    $do($out, ['tooth' => 48, 'looked' => false])->assertSessionHasErrors('looked');
    $do($fill, ['tooth' => 36])->assertSessionHas('message.text', 'The desk finds it on the bill of this visit.');
    $do($fill, ['tooth' => 36])->assertSessionHas('message.kind', 'stopped');
    // The hole on this side is gone. The broken cheek side is not.
    expect(array_column(($this->mouth)($p)['teeth'][36], 'what'))->toBe(['broken', 'filling'])
        ->and(($this->in)(fn (): array => CareBook::servicesOf($visit)))->toBe([($this->service)('Filling') => 1]);
    $mark = array_find(($this->mouth)($p)['marks'], fn (array $m): bool => $m['fromPlan']);
    ($this->me)()->post("/centre/teeth/patients/{$p}/marks/{$mark['id']}/back", ['why' => 'No'])->assertSessionHasErrors('why');
    ($this->me)()->post("/centre/teeth/patients/{$p}/marks/{$mark['id']}/back", ['why' => 'Wrong'])->assertSessionHas('message.kind', 'stopped');
    ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/items/{$fill['id']}/back", ['why' => 'Wrong patient'])->assertSessionHas('message.kind', 'done');
    expect(array_column(($this->mouth)($p)['teeth'][36], 'what'))->toBe(['decay', 'broken'])
        ->and(($this->in)(fn (): array => CareBook::servicesOf($visit)))->toBe([])->and(($this->mouth)($p)['plans'][0]['items'][0]['state'])->toBe('open');
    // Done again, and out for good.
    $do($fill, ['tooth' => 36])->assertSessionHas('message.kind', 'done');
    $do($out, ['tooth' => 48])->assertSessionHas('message.kind', 'done');
    expect(array_column(($this->mouth)($p)['teeth'][48], 'what'))->toBe(['missing']);
    ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/withdraw")->assertSessionHas('message.kind', 'stopped');
    ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/end", ['why' => 'All done'])->assertSessionHas('message.kind', 'done');
});

it('lets the patient say yes or no in the app, and a parent only for a young child', function (): void {
    $p = ($this->patient)();
    $account = ($this->link)($p);
    $plan = ($this->plan)($p, [($this->item)(36, 'filling', 'Filling')]);
    expect(($this->mine)($account)['plans'])->toBe([]);
    ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/offer", ['total' => 78_000, 'in_app' => true])->assertSessionHas('message.text', 'The patient gets a message and can answer in the app.');
    $words = ($this->in)(fn (): string => json_encode(CentreMessage::query()->where('template', 'plan_offer')->sole()->values));
    expect($words)->not->toContain('Plan')->not->toContain('780');
    $seen = ($this->mine)($account)['plans'][0];
    expect($seen)->toMatchArray(['total' => 78_000, 'mayAnswer' => true, 'other' => 'Wait', 'risks' => 'Pain']);
    $answer = fn (array $said, ?string $link = null) => $this->withoutMiddleware(KnowThePerson::class)->actingAs($account)->post('/me/treatment/'.($link ?? $seen['link'])."/plans/{$plan['id']}", $said);
    $answer(['yes' => true, 'total' => 1])->assertSessionHas('message.kind', 'stopped');
    $answer(['yes' => true, 'total' => 78_000], ($this->key)())->assertNotFound();
    $answer(['yes' => true, 'total' => 78_000])->assertSessionHas('message.kind', 'done');
    $answer(['yes' => false, 'total' => 78_000])->assertSessionHas('message.kind', 'stopped');
    expect(($this->mouth)($p)['plans'][0]['answer'])->toMatchArray(['by' => 'patient', 'way' => 'app', 'day' => '2027-06-07']);
    expect(($this->mouth)($p)['lines'][0]['by'])->toBe('The patient, in the app');

    // A child of 8 stands in the account of the parent. One of 12 does not.
    foreach ([['2019-01-01', 1], ['2015-06-07', 0]] as [$born, $many]) {
        $child = ($this->patient)($born);
        ($this->link)($child, 'child', $born);
        $kid = ($this->plan)($child, [($this->item)(75, 'filling', 'Filling')]);
        ($this->me)()->post("/centre/teeth/plans/{$kid['id']}/offer", ['total' => 78_000, 'in_app' => true])->assertSessionHas('message.kind', $many === 1 ? 'done' : 'stopped');
        expect(array_filter(($this->mine)($account)['plans'], fn (array $x): bool => $x['id'] === $kid['id']))->toHaveCount($many);
    }

    // At the desk a child under 12 cannot say yes alone.
    $child = ($this->patient)('2019-01-01');
    $kid = ($this->plan)($child, [($this->item)(75, 'filling', 'Filling')]);
    ($this->me)()->post("/centre/teeth/plans/{$kid['id']}/offer", ['total' => 78_000]);
    ($this->me)()->post("/centre/teeth/plans/{$kid['id']}/answer", ['yes' => true, 'total' => 78_000, 'by' => 'patient', 'who' => 'Kid'])->assertSessionHas('message.kind', 'stopped');
    ($this->me)()->post("/centre/teeth/plans/{$kid['id']}/answer", ['yes' => true, 'total' => 78_000, 'by' => 'parent', 'who' => 'Mother'])->assertSessionHas('message.kind', 'done');
});

it('finds mistakes in the numbers of an eye test', function (array $right, string $field): void {
    $wrong = app(EyeRules::class)->mistakes(['right' => ($this->eye)($right), 'left' => ($this->eye)()]);
    expect(array_keys($wrong))->toBe($field === '' ? [] : ["right.{$field}"]);
})->with([
    'good' => [['sphere' => '+2.25', 'cylinder' => '-0.75', 'axis' => '180', 'add' => '+2.00', 'height' => '18.5'], ''],
    'zero' => [['sphere' => '0.00'], ''],
    'no sign' => [['sphere' => '1.00'], 'sphere'],
    'plus zero' => [['sphere' => '+0.00'], 'sphere'],
    'not a quarter' => [['sphere' => '-1.10'], 'sphere'],
    'lost point' => [['sphere' => '-125.00'], 'sphere'],
    'too much' => [['sphere' => '-31.00'], 'sphere'],
    'no axis' => [['cylinder' => '-0.50'], 'axis'],
    'axis zero' => [['cylinder' => '-0.50', 'axis' => '0'], 'axis'],
    'axis alone' => [['axis' => '90'], 'axis'],
    'axis with cylinder zero' => [['cylinder' => '0.00', 'axis' => '90'], 'axis'],
    'cylinder alone' => [['sphere' => '', 'cylinder' => '-0.50', 'axis' => '90'], 'sphere'],
    'near with minus' => [['add' => '-2.00'], 'add'],
    'both eyes in one' => [['half' => '62'], 'half'],
    'sight' => [['best' => '20/20'], 'best'],
]);

it('asks for a second look, and compares lenses, not ways of writing', function (): void {
    $p = ($this->patient)();
    ($this->test)($p, ['sphere' => '+1.00'], ['sphere' => '-1.00'])->assertSessionHas('message.kind', 'stopped')->assertSessionHas('doubts');
    expect(($this->eyes)($p)['tests'])->toBe([]);
    ($this->test)($p, ['sphere' => '+1.00'], ['sphere' => '-1.00'], ['looked' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->eyes)($p)['lines'][0]['words'])->toContain('right +1.00, left -1.00');
    $rules = app(EyeRules::class);
    $body = fn (array $r, array $l): array => ['right' => ($this->eye)($r), 'left' => ($this->eye)($l)];
    $minus = $body(['sphere' => '-1.00', 'cylinder' => '-3.00', 'axis' => '90'], []);
    $plus = $body(['sphere' => '-4.00', 'cylinder' => '+3.00', 'axis' => '180'], []);
    expect($rules->doubts($plus, $minus))->toBe([])->and($rules->doubts($body(['sphere' => '-4.00'], []), $body([], [])))->toHaveCount(1)
        ->and($rules->doubts($body(['add' => '+2.00'], []), null))->toHaveCount(1)->and($rules->doubts($body(['half' => '28'], []), null))->toHaveCount(1);
});

it('signs glasses for less than a year, and follows the order until it is collected', function (): void {
    $p = ($this->patient)();
    ($this->link)($p);
    ($this->test)($p, ['half' => ''], [], ['day' => '2027-06-01'])->assertSessionHas('message.kind', 'done');
    ($this->sign)($p)->assertSessionHas('message.text', 'First fill in your registration number.');
    ($this->me)()->post('/centre/eyes/registration', ['qualification' => 'BOptom', 'registration' => 'OP 1'])->assertSessionHas('message.kind', 'done');
    // Without the distance of the pupils there is no prescription.
    ($this->sign)($p)->assertSessionHas('message.kind', 'stopped');
    $test = ($this->eyes)($p)['tests'][0]['id'];
    ($this->test)($p, [], [], ['day' => '2027-06-01', 'corrects' => $test, 'why' => 'Pupils added'])->assertSessionHas('message.kind', 'done');
    ($this->sign)($p, ['looked' => false])->assertSessionHasErrors('looked');
    ($this->sign)($p, ['kind' => 'near'])->assertSessionHas('message.kind', 'stopped');
    ($this->sign)($p, ['months' => 13])->assertSessionHasErrors('months');
    ($this->sign)($p)->assertSessionHas('message.kind', 'done');
    $file = ($this->eyes)($p);
    expect($file['scripts'][0])->toMatchArray(['number' => 1, 'state' => 'good', 'signed' => 'paper'])->and($file['scripts'][0]['paper'])->toMatchArray(['until' => '2028-05-31', 'tested' => '2027-06-01', 'lens' => 'Clear 1.5'])
        ->and($file['tests'][1]['corrected']['why'])->toBe('Pupils added');
    // A test behind a good prescription does not change under it.
    ($this->test)($p, [], [], ['corrects' => $file['tests'][0]['id'], 'why' => 'Other'])->assertSessionHas('message.kind', 'stopped');
    ($this->props)(($this->me)()->get("/centre/eyes/scripts/{$file['scripts'][0]['id']}"));

    $order = ['key' => ($this->key)(), 'frame' => 'Black 48', 'from' => 'Lab', 'due' => '2027-06-10'];
    ($this->me)()->post("/centre/eyes/scripts/{$file['scripts'][0]['id']}/orders", [...$order, 'due' => '2027-12-10'])->assertSessionHasErrors('due');
    ($this->me)()->post("/centre/eyes/scripts/{$file['scripts'][0]['id']}/orders", $order)->assertSessionHas('message.kind', 'done');
    ($this->me)()->post("/centre/eyes/scripts/{$file['scripts'][0]['id']}/orders", $order);
    $id = ($this->eyes)($p)['orders'][0]['id'];
    expect(($this->eyes)($p)['orders'])->toHaveCount(1);
    $go = fn (string $to, array $more = []) => ($this->me)()->post("/centre/eyes/orders/{$id}", ['to' => $to, ...$more]);
    $this->travel(4)->days();
    expect(($this->props)(($this->me)()->get('/centre/eyes'))['board']['numbers']['late'])->toBe(1);
    $go('collected')->assertSessionHas('message.kind', 'stopped');
    $go('here')->assertSessionHas('message.kind', 'done');
    $go('ready')->assertSessionHas('message.kind', 'stopped');
    $go('ordered', ['due' => '2027-06-20'])->assertSessionHasErrors('words');
    $go('ordered', ['due' => '2027-06-20', 'words' => 'Left axis wrong'])->assertSessionHas('message.kind', 'done');
    $go('here');
    $go('ready', ['measured' => true])->assertSessionHas('message.text', 'The patient gets a message.');
    expect(($this->in)(fn (): int => CentreMessage::query()->where('template', 'order_here')->count()))->toBe(1);
    $mine = ($this->mine)(Account::forPhone(Phone::from(SPEC_ME)))['glasses'];
    expect($mine[0]['order']['state'])->toBe('ready')->and($mine[0]['paper']['right']['sphere'])->toBe('-1.00');
    $go('collected')->assertSessionHas('message.kind', 'done');
    ($this->me)()->post("/centre/eyes/scripts/{$file['scripts'][0]['id']}/stop", ['why' => 'Headache'])->assertSessionHas('message.kind', 'done');
    expect(($this->mine)(Account::forPhone(Phone::from(SPEC_ME)))['glasses'])->toBe([]);
    ($this->me)()->post("/centre/eyes/scripts/{$file['scripts'][0]['id']}/orders", [...$order, 'due' => '2027-06-20', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'stopped');
    // A year after the test nobody can sign it any more.
    $this->travelTo(new DateTimeImmutable('2028-06-01 10:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->sign)($p)->assertSessionHas('message.kind', 'stopped');
});

it('follows a goal with sessions, and takes a wrong one back', function (): void {
    $p = ($this->patient)();
    $plan = ($this->begin)($p);
    $say = fn (array $more) => ($this->me)()->post("/centre/therapy/{$plan}/sessions", ['key' => ($this->key)(), 'day' => '2027-06-07', 'words' => 'Stretched', ...$more]);
    $say(['value' => 70, 'pain' => 4, 'service' => ($this->service)('Filling')])->assertSessionHas('message.kind', 'done');
    $say(['value' => 700, 'day' => '2027-06-03'])->assertSessionHas('message.kind', 'done');
    $say(['day' => '2027-06-08'])->assertSessionHasErrors('day');
    $say(['day' => '2027-06-03', 'service' => ($this->service)('Filling')])->assertSessionHasErrors('service');
    $say(['pain' => 11])->assertSessionHasErrors('pain');
    expect(($this->in)(fn (): int => Treatment::query()->whereNotNull('service_id')->count()))->toBe(1);
    $wrong = ($this->therapy)($plan)['sessions'][0];
    expect($wrong['value'])->toBe(700);
    ($this->me)()->post("/centre/therapy/{$plan}/sessions/{$wrong['id']}/back", ['why' => 'One zero too much'])->assertSessionHas('message.kind', 'done');
    expect(($this->therapy)($plan)['sessions'][0]['gone'])->toBe('One zero too much');
    expect(($this->props)(($this->me)()->get('/centre/therapy'))['board'])->toMatchArray(['rows' => [[...($this->props)(($this->me)()->get('/centre/therapy'))['board']['rows'][0], 'state' => 'book', 'what' => 'Stairs. 1 of 6 sessions']]]);
    ($this->me)()->post("/centre/therapy/{$plan}/end", ['words' => 'Goal reached'])->assertSessionHas('message.kind', 'done');
    $say([])->assertSessionHas('message.kind', 'stopped');
    ($this->me)()->post("/centre/therapy/new/{$p}", ['key' => ($this->key)(), 'kind' => 'physio', 'problem' => 'x', 'goal' => 'x', 'measure' => 'x', 'unit' => 'x', 'start' => 5, 'target' => 5, 'sessions' => 1, 'stop_at' => 5, 'by' => 'patient', 'agreed' => true])->assertSessionHasErrors('target');
});

it('stops the exercises when it hurts, and opens them after somebody looked', function (): void {
    $p = ($this->patient)();
    $account = ($this->link)($p);
    $plan = ($this->begin)($p);
    ($this->move)($plan)->assertSessionHas('message.kind', 'done');
    ($this->move)($plan, 'Only Monday', ['days' => [1]]);
    $mine = ($this->mine)($account)['therapy'][0];
    [$bend, $monday] = $mine['exercises'];
    $tap = fn (string $exercise, array $more = [], ?string $link = null) => $this->withoutMiddleware(KnowThePerson::class)->actingAs($account)->post('/me/treatment/'.($link ?? $mine['link'])."/therapy/{$plan}", ['exercise' => $exercise, 'day' => '2027-06-07', 'state' => 'done', 'key' => ($this->key)(), ...$more]);
    $same = ($this->key)();
    $tap($bend['id'], ['pain' => 3, 'key' => $same])->assertRedirect();
    $tap($bend['id'], ['pain' => 9, 'key' => $same]);
    $tap($bend['id'], ['day' => '2027-06-06'])->assertSessionHas('message.kind', 'stopped');
    $tap($bend['id'], ['day' => '2027-06-08'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->mine)($account)['therapy'][0])->toMatchArray(['stopped' => false])->and(($this->mine)($account)['therapy'][0]['ticks'])->toHaveCount(1);
    $tap($bend['id'], ['pain' => 7, 'state' => 'part']);
    $tap($bend['id'], ['pain' => 6, 'state' => 'part', 'note' => 'It pulls']);
    // The therapist hears it at once, and only once until somebody has looked.
    $sent = ($this->in)(fn (): array => CentreMessage::query()->where('template', 'care_now')->get()->map(fn (CentreMessage $m): ?array => $m->values)->all());
    expect($sent)->toHaveCount(1)->and(json_encode($sent))->not->toContain('Bend');
    $now = ($this->mine)($account)['therapy'][0];
    // The last tap of the day counts, and six is the limit of the therapist.
    expect($now['stopped'])->toBeTrue()->and($now['ticks'])->toHaveCount(1)->and($now['ticks'][0]['pain'])->toBe(6);
    $file = ($this->therapy)($plan);
    expect($file['alert'])->toMatchArray(['pain' => 6, 'exercise' => 'Bend'])->and($file['notes'][0]['note'])->toBe('It pulls')->and(end($file['home']))->toMatchArray(['done' => 1, 'all' => 2, 'pain' => 6]);
    $page = ($this->props)(($this->me)()->get('/centre/therapy'));
    expect($page['special']['therapy'])->toBe(1)->and($page['board']['rows'][0]['state'])->toBe('pain');
    ($this->me)()->post("/centre/therapy/{$plan}/looked", ['words' => 'Called, half as far'])->assertSessionHas('message.kind', 'done');
    ($this->me)()->post("/centre/therapy/{$plan}/looked", ['words' => 'Again'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->mine)($account)['therapy'][0]['stopped'])->toBeFalse();

    // Changed tomorrow: the old taps keep the old words.
    $this->travel(1)->days();
    ($this->move)($plan, 'Bend half as far', ['instead' => $bend['id']])->assertSessionHas('message.kind', 'done');
    $tap($monday['id'], ['day' => '2027-06-08'])->assertSessionHas('message.kind', 'stopped');
    $tap($bend['id'], ['day' => '2027-06-08'])->assertSessionHas('message.kind', 'stopped');
    $tap($bend['id'], ['day' => '2027-06-07', 'pain' => 1])->assertSessionMissing('message');
    expect(array_column(($this->mine)($account)['therapy'][0]['exercises'], 'title'))->toBe(['Only Monday', 'Bend half as far']);

    // A tap before the end that comes later still counts. A new one does not.
    $before = now()->toIso8601String();
    $this->travel(1)->hours();
    ($this->me)()->post("/centre/therapy/{$plan}/end", ['words' => 'Moved away']);
    expect(($this->mine)($account)['therapy'])->toBe([]);
    $this->travel(1)->minutes();
    $tap($monday['id'], ['day' => '2027-06-07', 'at' => $before])->assertSessionMissing('message');
    $tap($monday['id'], ['day' => '2027-06-07'])->assertSessionHas('message.kind', 'stopped');
});

it('opens only for the right role, the right centre, and when the update is on', function (): void {
    $p = ($this->patient)();
    $plan = ($this->begin)($p);
    ($this->mark)($p, 36, 'decay');

    foreach (['/centre/teeth', '/centre/eyes', '/centre/therapy'] as $board) {
        at($this, SPEC_NURSE, $this->centre)->get($board)->assertForbidden();
        ($this->props)(($this->me)()->get($board));
    }

    // A nurse reads, and cannot write. The desk does neither.
    foreach (["/centre/teeth/patients/{$p}", "/centre/eyes/patients/{$p}", "/centre/therapy/{$plan}"] as $page) {
        expect(($this->props)(at($this, SPEC_NURSE, $this->centre)->get($page))['file']['may'])->toBeFalse();
        at($this, SPEC_DESK, $this->centre)->get($page)->assertForbidden();
    }

    at($this, SPEC_NURSE, $this->centre)->post("/centre/teeth/patients/{$p}/marks", ['tooth' => 36, 'what' => 'loose', 'key' => ($this->key)()])->assertForbidden();
    expect(array_column(($this->props)(at($this, SPEC_NURSE, $this->centre)->get("/centre/patients/{$p}"))['specialists'], 'words'))->toBe(['1 tooth needs something. 0 open in a plan', 'No test here yet', 'Goal: Stairs'])
        ->and(($this->props)(at($this, SPEC_DESK, $this->centre)->get("/centre/patients/{$p}"))['specialists'])->toBe([]);

    // Another centre finds nothing, not even with the number of the row.
    $other = openCentre('Other', SPEC_OTHER);
    expect(($this->in)(fn (): int => ToothMark::query()->count() + TherapyPlan::query()->count() + SpecialistLine::query()->count() + DentalPlan::query()->count() + GlassesScript::query()->count(), $other))->toBe(0);
    $account = ($this->link)($p);
    ($this->turn)('off');

    foreach (["/centre/teeth/patients/{$p}", '/centre/eyes', "/centre/therapy/{$plan}"] as $page) {
        ($this->me)()->get($page)->assertNotFound();
    }

    expect(($this->mine)($account))->toMatchArray(['plans' => [], 'glasses' => [], 'therapy' => []]);
    expect(($this->props)(($this->me)()->get('/centre'))['special'])->toBe(['teeth' => null, 'eyes' => null, 'counsel' => null, 'births' => null, 'rounds' => null, 'trips' => null, 'therapy' => null]);
});

it('bills what the patient said yes to, also after the price went up', function (): void {
    $p = ($this->patient)();
    $plan = ($this->plan)($p, [($this->item)(36, 'filling', 'Filling', ['O']), ($this->item)(37, 'filling', 'Filling', ['O'])]);
    ($this->agree)($plan);
    ($this->in)(fn () => app(PriceBook::class)->set(Service::query()->where('name', 'Filling')->sole(), Payer::Cash, 90_000, '2027-06-08', null, $this->za, StaffMember::query()->oldest()->firstOrFail()));
    $this->travelTo(new DateTimeImmutable('2027-06-08 10:00', new DateTimeZone('Africa/Johannesburg')));
    $filling = ($this->service)('Filling');
    $visit = ($this->in)(fn (): string => Visit::create(['patient_id' => $p, 'staff_member_id' => StaffMember::query()->oldest()->firstOrFail()->id, 'service_id' => $filling, 'starts_at' => now(), 'ends_at' => now()->addMinutes(30), 'state' => 'inside', 'key' => ($this->key)(), 'booked_by' => StaffMember::query()->oldest()->firstOrFail()->id])->id);

    foreach (($this->mouth)($p)['plans'][0]['items'] as $i => $item) {
        ($this->me)()->post("/centre/teeth/plans/{$plan['id']}/items/{$item['id']}/done", ['tooth' => 36 + $i, 'looked' => true, 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
    }

    $page = ($this->props)(at($this, SPEC_DESK, $this->centre)->get("/centre/patients/{$p}/bill?visit={$visit}"));
    expect($page['visit']['agreed'])->toBe([$filling => [78_000, 78_000]]);
    // Three were done: two of the plan, and one more at the price of today.
    $bill = fn (int $expected) => at($this, SPEC_DESK, $this->centre)->from('/centre/bills')->post("/centre/patients/{$p}/bill", ['key' => ($this->key)(), 'payer' => 'cash', 'lines' => [['service' => $filling, 'quantity' => 3]], 'visit' => $visit, 'expected' => $expected]);
    $bill(270_000)->assertSessionHas('message.kind', 'stopped');
    $bill(246_000);
    expect(($this->in)(fn (): array => BillLine::query()->orderBy('id')->get(['quantity', 'price_cents'])->map(fn (BillLine $l): array => [$l->quantity, $l->price_cents])->all()))->toBe([[2, 78_000], [1, 90_000]]);

    // A second bill for this visit takes the price list.
    $bill(270_000);
    expect(($this->in)(fn (): int => Bill::query()->max('total_cents')))->toBe(270_000);
});
