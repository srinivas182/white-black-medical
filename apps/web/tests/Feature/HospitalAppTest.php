<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\FamilySays\FamilySay;
use App\HospitalApp\AppMeasure;
use App\HospitalApp\AppRules;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\StayForm;
use App\Wards\StayPlan;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const HA_OWNER = '0821980001';
const HA_COMES = '0831980002';
const HA_HERE = '0831980003';
const HA_STRANGER = '0831980004';
const HA_HQ = '0821980005';
const HA_SUPPORT = '0821980006';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    config(['platform.demo' => true]);
    $this->page = fn (string $phone): array => at($this, $phone)->get('/me/stay/all')->assertOk()->viewData('page')['props']['page'];
    $this->home = fn (string $phone): ?array => at($this, $phone)->get('/me')->assertOk()->viewData('page')['props']['hospital'];
    $this->parts = fn (string $phone): array => array_column(($this->page)($phone)['parts'], 'when', 'key');
    $this->demo = function (): void {
        $this->artisan('demo:centre', ['phone' => HA_OWNER, 'name' => 'Hillside', '--scripts' => true, '--beds' => '', '--coming' => HA_COMES, '--round' => '', '--nurse' => '', '--day' => HA_HERE, '--says' => HA_COMES, '--hospital-app' => true])->assertSuccessful();
        $this->centre = Centre::query()->where('name', 'Hillside')->sole();
    };
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->off = function (): void {
        Update::query()->where('key', AppRules::UPDATE)->delete();
        app()->forgetScopedInstances();
    };
});

it('shows the whole way on one page, and only to the person itself', function (): void {
    ($this->demo)();
    $page = ($this->page)(HA_COMES);
    expect($page)->toMatchArray(['on' => true, 'now' => 'before', 'here' => null])->and($page['next'])->toMatchArray(['who' => null, 'day' => '2027-10-09', 'time' => '07:30'])
        ->and(($this->parts)(HA_COMES))->toMatchArray(['stay' => 'before', 'says' => 'after'])->not->toHaveKey('day');
    $here = ($this->page)(HA_HERE);
    expect($here['now'])->toBe('inside')->and(($this->parts)(HA_HERE))->toMatchArray(['day' => 'inside'])->and($here['emergency'])->not->toBe([]);
    // The questions of the round stand here with their answers, and the words of the family too.
    expect(array_unique(array_column($here['asks'], 'when')))->toBe(['inside'])->and(array_column($page['asks'], 'when'))->toBe(['said']);
    // The app gets exactly the same.
    expect(($this->home)(HA_COMES))->toMatchArray(['now' => 'before', 'open' => 1, 'answers' => 0])->and(($this->home)(HA_HERE)['now'])->toBe('inside');
    expect(($this->page)(HA_STRANGER))->toMatchArray(['on' => false, 'parts' => [], 'asks' => []])->and(($this->home)(HA_STRANGER))->toBeNull();

    // When it is off, the single buttons are back and nothing is lost.
    ($this->off)();
    expect(($this->page)(HA_COMES))->toMatchArray(['on' => false, 'parts' => []])->and(($this->home)(HA_COMES))->toBeNull();
    expect(at($this, HA_COMES)->get('/me')->viewData('page')['props']['stay'])->toBe(1);
    at($this, HA_OWNER, $this->centre)->get('/centre/beds/patients')->assertNotFound();
});

it('counts where patients stop, without who does not have the app', function (): void {
    ($this->demo)();
    $board = fn (): array => at($this, HA_OWNER, $this->centre)->get('/centre/beds/patients')->assertOk()->viewData('page')['props']['board'];
    $steps = array_column($board()['steps'], null, 'key');
    // 27 stays in seven weeks. The people of the demo without a phone are not counted.
    expect($steps['form']['of'])->toBe($steps['pack']['of'])->and($steps['pack']['done'])->toBeLessThan($steps['form']['done'])->and($steps['pack']['hidden'])->toBeFalse()->and($steps['after']['hidden'])->toBeTrue();
    $asks = array_column($board()['asks'], null, 'key');
    expect($asks['water']['of'])->toBeGreaterThanOrEqual(4)->and($asks['water']['waits'][0])->toBeGreaterThanOrEqual(4)->and($asks['talk']['waits'][1])->toBe(1);

    // Somebody packs today: one more did it.
    ($this->in)(function (): void {
        $here = StayPlan::query()->where('state', 'here')->where('day', '<', '2027-10-04')->pluck('id');
        StayForm::query()->whereIn('plan_id', $here)->get()->first(fn (StayForm $f): bool => ($f->packed ?? []) === [])->fill(['packed' => ['x']])->save();
    });
    expect(array_column($board()['steps'], 'done', 'key')['pack'])->toBe($steps['pack']['done'] + 1);
    // Not a word, not a name.
    expect(json_encode($board()))->not->toContain('Made-up example: when')->not->toContain('Thandi');
});

it('gives HQ only sums that many made', function (): void {
    ($this->demo)();
    app(AppMeasure::class)->run();
    app(AppMeasure::class)->run();
    expect(DB::table('hospital_app_weeks')->where('key', 'pack')->max('centres'))->toBe(1)
        ->and(array_values(array_filter(Schema::getColumnListing('hospital_app_weeks'), fn (string $c): bool => str_contains($c, 'centre') || str_contains($c, 'patient'))))->toBe(['centres']);
    hqMember('hq-super-admin', HA_HQ);
    hqMember('hq-support', HA_SUPPORT);
    $board = fn (): array => at($this, HA_HQ)->get('/hq/hospital-app')->assertOk()->viewData('page')['props']['board'];
    // One hospital alone stays hidden.
    expect($board())->toMatchArray(['stale' => false, 'hidden' => 8])->and(array_column($board()['steps'], 'hidden'))->not->toContain(false)->and(array_sum($board()['line']['of']))->toBe(0);
    at($this, HA_SUPPORT)->get('/hq/hospital-app')->assertForbidden();
    at($this, HA_SUPPORT)->post('/hq/hospital-app', [])->assertForbidden();
    at($this, HA_OWNER, $this->centre)->get('/hq/hospital-app')->assertNotFound();

    $this->artisan('demo:hospital-app')->assertSuccessful();
    $this->artisan('demo:hospital-app')->assertSuccessful();
    $now = $board();
    // The first week has only three hospitals.
    expect($now['hidden'])->toBe(1)->and($now['line']['of'][0])->toBe(0)->and($now['line']['of'][1])->toBeGreaterThan(0);
    $changes = array_column($now['changes'], null, 'key');
    expect($changes)->toHaveCount(2)->and($changes['pack']['since'])->toBeGreaterThan($changes['pack']['before'])->and($changes['home']['since'])->toBeNull();

    $this->travel(3)->days();
    expect($board()['stale'])->toBeTrue();
});

it('writes down what HQ made better, once, and nobody can change it', function (): void {
    hqMember('hq-super-admin', HA_HQ);
    $said = ['part' => 'pack', 'words' => 'Bigger boxes to tap in the list for the bag.', 'key' => (string) str()->uuid()];
    $post = fn (array $more = []) => at($this, HA_HQ)->from('/hq/hospital-app')->post('/hq/hospital-app', [...$said, ...$more]);
    $post(['part' => 'nothing', 'words' => 'short'])->assertSessionHasErrors(['part', 'words']);
    $post()->assertSessionHas('message.kind', 'done');
    $post();
    expect(DB::table('hospital_app_changes')->count())->toBe(1)->and(DB::table('hospital_app_changes')->value('by'))->toBe(HqMember::query()->firstOrFail()->name);

    foreach (['update hospital_app_changes set words = \'x\'', 'delete from hospital_app_changes'] as $sql) {
        expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class, 'permission denied');
    }
});

it('sends a message about an answer, but never when it would show who wrote without a name', function (): void {
    ($this->demo)();
    $link = CareLink::query()->whereIn('person_id', Account::forPhone(Phone::from(HA_COMES))->people()->select('id'))->sole();
    ($this->in)(fn () => Patient::query()->findOrFail($link->patient_id)->update(['phone' => (string) Phone::from(HA_COMES), 'messages' => 'yes']));
    $answer = function (bool $named) use ($link): string {
        at($this, HA_COMES)->post('/me/says', ['link' => $link->id, 'about' => 'words', 'hard' => 3, 'words' => 'I did not understand it', 'named' => $named, 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
        $this->travel(1)->minutes();
        $id = ($this->in)(fn (): string => FamilySay::query()->latest()->firstOrFail()->id);
        $key = (string) str()->uuid();
        $said = at($this, HA_OWNER, $this->centre)->from('/centre/family-says')->post("/centre/family-says/{$id}/answer", ['words' => 'We have written it anew.', 'key' => $key])->assertSessionHas('message.kind', 'done');
        $text = (string) $said->getSession()->get('message.text');
        // The same tap twice sends nothing twice.
        at($this, HA_OWNER, $this->centre)->from('/centre/family-says')->post("/centre/family-says/{$id}/answer", ['words' => 'We have written it anew.', 'key' => $key]);

        return $text;
    };
    $sent = fn (): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', 'says_answer')->count());
    expect($answer(false))->toContain('No message goes out without a name')->and($sent())->toBe(0);
    expect($answer(true))->toContain('gets a message')->and($sent())->toBe(1);
    expect(json_encode(($this->in)(fn () => CentreMessage::query()->where('template', 'says_answer')->pluck('values'))))->not->toContain('written it anew');
    expect(($this->home)(HA_COMES)['answers'])->toBe(2);
    ($this->off)();
    expect($answer(true))->toContain('No message')->and($sent())->toBe(1);
});

it('is only for people who lead', function (): void {
    ($this->demo)();
    $nurse = ($this->in)(fn () => StaffMember::query()->where('status', 'active')->get()->first(fn (StaffMember $m): bool => str_contains($m->name, 'Grace Moloi')));
    at($this, Account::query()->findOrFail($nurse->account_id)->phone, $this->centre)->get('/centre/beds/patients')->assertForbidden();
});
