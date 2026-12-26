<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\FirstWeeks\FirstWeeks;
use App\FirstWeeks\Training;
use App\Fixes\Fix;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Support\HelpRequest;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const F_CHIEF = '0820000001';
const F_TRAINER = '0820000002';
const F_SUPPORT = '0820000003';
const F_OWNER = '0821544001';
const F_NURSE = '0821544002';
const F_DESK = '0821544003';

beforeEach(function (): void {
    config(['platform.demo' => false]);
    // A Tuesday, three in the afternoon.
    $this->travelTo(new DateTimeImmutable('2027-01-05 15:00', new DateTimeZone('Africa/Johannesburg')));
    hqMember();
    $this->trainer = hqMember('hq-onboarding-and-training', F_TRAINER);
    hqMember('hq-support', F_SUPPORT);
    $this->centre = openCentre('Sunrise', F_OWNER);
    app(CentreContext::class)->run($this->centre->id, function (): void {
        foreach ([F_NURSE => ['nurse', 'Thandi Nkosi'], F_DESK => ['receptionist', 'Zodwa Sithole']] as $phone => [$role, $name]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], StaffMember::query()->firstOrFail());
        }
    });
    $this->turn = function (bool $on): void {
        Update::query()->delete();
        $on && Update::query()->create(['key' => FirstWeeks::UPDATE, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)(true);
    $this->plan = fn (array $more = [], string $by = F_TRAINER) => at($this, $by)->post('/hq/training', ['centre' => $this->centre->id, 'trainer' => $this->trainer->id, 'kind' => 'site', 'day' => '2027-01-07', 'time' => '09:00', 'minutes' => 120, 'topics' => ['desk', 'nurse'], 'key' => (string) Str::uuid(), ...$more]);
    $this->board = fn (): array => at($this, F_TRAINER)->get('/hq/training')->assertOk()->viewData('page')['props']['page'];
    $this->weeks = fn (string $phone = F_NURSE): ?array => at($this, $phone, $this->centre)->get('/centre')->assertOk()->viewData('page')['props']['weeks'];
    $this->ask = function (string $phone, string $words = 'The page of bills stays white.'): HelpRequest {
        at($this, $phone, $this->centre)->post('/centre/help', ['topic' => 'broken', 'words' => $words])->assertSessionHas('message.kind', 'done');

        return HelpRequest::query()->orderByDesc('number')->firstOrFail();
    };
});

it('plans a training, tells the centre, and shows it to everybody there', function (): void {
    $key = (string) Str::uuid();
    ($this->plan)(['key' => $key])->assertSessionHas('message.title', 'The training is planned');
    ($this->plan)(['key' => $key]);
    expect(Training::query()->count())->toBe(1)->and(HqMessage::query()->where('template', 'training_set')->count())->toBe(1)
        ->and(($this->weeks)()['next'])->toMatchArray(['day' => '2027-01-07', 'time' => '09:00', 'until' => '11:00', 'topics' => ['Reception: register, book, arrived', 'Nurse: queue and measuring']]);
    ($this->plan)([], F_SUPPORT)->assertForbidden();
    ($this->plan)(['trainer' => HqMember::query()->where('role', 'hq-support')->sole()->id])->assertSessionHasErrors('trainer');
    ($this->plan)(['topics' => [], 'centre' => ''])->assertSessionHasErrors(['topics', 'centre']);
    ($this->plan)(['day' => '2027-01-05', 'time' => '14:00'])->assertSessionHas('message.kind', 'stopped');
});

it('sends nobody to two centres at the same time', function (): void {
    ($this->plan)();
    $other = openCentre('Baobab', '0821544009');
    ($this->plan)(['centre' => $other->id, 'time' => '10:30'])->assertSessionHas('message.kind', 'stopped');
    ($this->plan)(['centre' => $other->id, 'time' => '11:00'])->assertSessionHas('message.kind', 'done');
    $late = Training::query()->where('for_centre_id', $other->id)->sole();
    at($this, F_TRAINER)->post("/hq/training/{$late->id}/move", ['day' => '2027-01-07', 'time' => '10:00'])->assertSessionHas('message.kind', 'stopped');
    at($this, F_TRAINER)->post("/hq/training/{$late->id}/move", ['day' => '2027-01-08', 'time' => '10:00'])->assertSessionHas('message.title', 'Moved');
    at($this, F_TRAINER)->post("/hq/training/{$late->id}/move", ['day' => '2027-01-08', 'time' => '10:00']);
    expect(HqMessage::query()->where('template', 'training_moved')->count())->toBe(1);
    at($this, F_TRAINER)->post("/hq/training/{$late->id}/off", ['why' => 'The road is closed'])->assertSessionHas('message.title', 'Called off');
    at($this, F_TRAINER)->post("/hq/training/{$late->id}/off", ['why' => 'The road is closed'])->assertSessionHas('message.kind', 'stopped');
    expect(HqMessage::query()->where('template', 'training_off')->count())->toBe(1);
});

it('writes down how it went, and asks each person once if they can work alone', function (): void {
    ($this->plan)();
    $t = Training::query()->sole();
    $finish = fn (array $more = []) => at($this, F_TRAINER)->post("/hq/training/{$t->id}/finish", ['people' => 5, 'results' => ['desk' => 'alone', 'nurse' => 'again'], ...$more]);
    $finish()->assertSessionHas('message.kind', 'stopped');
    $this->travelTo(new DateTimeImmutable('2027-01-07 15:00', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->board)()['plans'][0]['late'])->toBeTrue()->and(at($this, F_TRAINER)->get('/hq')->viewData('page')['props']['openTraining'])->toBe(1);
    $finish(['results' => ['desk' => 'alone']])->assertSessionHasErrors('results.nurse');
    $finish(['results' => ['desk' => 'alone', 'nurse' => 'again', 'moon' => 'alone']])->assertSessionHasErrors('results');
    $finish()->assertSessionHas('message.title', 'Written down');
    $finish()->assertSessionHas('message.kind', 'stopped');
    expect(($this->weeks)()['rate']['id'])->toBe($t->id);
    at($this, F_NURSE, $this->centre)->post("/centre/help/training/{$t->id}", ['answer' => 'no'])->assertSessionHas('message.kind', 'done');
    at($this, F_NURSE, $this->centre)->post("/centre/help/training/{$t->id}", ['answer' => 'alone']);
    at($this, F_DESK, $this->centre)->post("/centre/help/training/{$t->id}", ['answer' => 'alone']);
    expect(($this->weeks)()['rate'])->toBeNull();
    $page = ($this->board)();
    expect($page['numbers'])->toMatchArray(['alone' => 50, 'answers' => 2])->and($page['rows'][0]['troubles'])->toBe(['again', 'unsure'])->and($page['again'])->toBe([['name' => 'Nurse: queue and measuring', 'value' => 1]]);
    // Shown again, and now it is enough.
    ($this->plan)(['day' => '2027-01-08', 'topics' => ['nurse'], 'kind' => 'video']);
    $this->travel(1)->days();
    at($this, F_TRAINER)->post('/hq/training/'.Training::query()->where('state', 'planned')->sole()->id.'/finish', ['people' => 2, 'results' => ['nurse' => 'alone']])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['rows'][0]['again'])->toBe([]);
});

it('asks how the day went, once a day, and never keeps who', function (): void {
    expect(($this->weeks)()['ask'])->toBeTrue();
    at($this, F_NURSE, $this->centre)->post('/centre/help/day', ['mood' => 'great'])->assertSessionHasErrors('mood');
    at($this, F_NURSE, $this->centre)->post('/centre/help/day', ['mood' => 'bad'])->assertRedirect('/centre/help?page=/centre');
    at($this, F_NURSE, $this->centre)->post('/centre/help/day', ['mood' => 'good']);
    at($this, F_DESK, $this->centre)->post('/centre/help/day', ['mood' => 'bad']);
    expect(DB::table('day_moods')->get()->map(fn ($r) => [$r->mood, $r->n])->all())->toBe([['bad', 2]])
        ->and(($this->weeks)())->toBeNull()->and(($this->board)()['rows'][0]['troubles'])->toBe(['bad', 'untrained'])
        ->and(DB::getSchemaBuilder()->getColumnListing('day_mood_marks'))->toBe(['mark', 'day']);
    $this->travel(1)->days();
    expect(($this->weeks)()['ask'])->toBeTrue();
    $this->travelTo(new DateTimeImmutable('2027-01-07 09:00', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->weeks)())->toBeNull();
    // The marks go, and after a month nobody is asked any more.
    $this->travelTo(new DateTimeImmutable('2027-01-10 15:00', new DateTimeZone('Africa/Johannesburg')));
    Centre::query()->update(['created_at' => now()->subDays(31)]);
    $this->artisan('starts:watch')->assertSuccessful();
    expect(($this->weeks)())->toBeNull()->and(DB::table('day_mood_marks')->count())->toBe(0);
    at($this, F_NURSE, $this->centre)->post('/centre/help/day', ['mood' => 'good'])->assertSessionHas('message.kind', 'stopped');
});

it('changes nothing for a centre that does not have it yet', function (): void {
    ($this->plan)();
    ($this->turn)(false);
    expect(($this->weeks)())->toBeNull()->and(at($this, F_NURSE, $this->centre)->get('/centre/help')->viewData('page')['props']['repaired'])->toBe([]);
    at($this, F_NURSE, $this->centre)->post('/centre/help/day', ['mood' => 'good'])->assertNotFound();
    // HQ plans and sees as before.
    expect(($this->board)()['plans'])->toHaveCount(1);
});

it('puts the same questions on one line, and tells everybody once when it is repaired', function (): void {
    [$first, $second] = [($this->ask)(F_NURSE), ($this->ask)(F_DESK, 'Bills: only a white page.')];
    at($this, F_SUPPORT)->post("/hq/help/{$first->id}/fix", ['title' => '', 'kind' => 'fault', 'harm' => 'stops', 'key' => (string) Str::uuid()])->assertSessionHasErrors('title');
    at($this, F_SUPPORT)->post("/hq/help/{$first->id}/fix", ['title' => 'The page of bills is white', 'kind' => 'fault', 'harm' => 'stops', 'key' => (string) Str::uuid()])->assertSessionHas('message.kind', 'done');
    $fix = Fix::query()->sole();
    at($this, F_SUPPORT)->post("/hq/help/{$second->id}/fix", ['fix' => $fix->id])->assertSessionHas('message.kind', 'done');
    at($this, F_SUPPORT)->post("/hq/help/{$second->id}/fix", ['fix' => $fix->id]);
    expect($second->messages()->count())->toBe(2)->and($first->refresh()->stage)->toBe('answered');
    $list = fn (): array => at($this, F_SUPPORT)->get('/hq/fixes')->assertOk()->viewData('page')['props'];
    expect($list()['page']['fixes'][0])->toMatchArray(['asked' => 2, 'centres' => 1, 'late' => null]);
    $this->travel(9)->hours();
    expect($list()['page']['fixes'][0]['late'])->toBe(1)->and($list()['openFixes'])->toBe(1);
    at($this, F_SUPPORT)->post("/hq/fixes/{$fix->id}/end", ['done' => true, 'words' => 'Short'])->assertSessionHasErrors('words');
    at($this, F_SUPPORT)->post("/hq/fixes/{$fix->id}/end", ['done' => true, 'words' => 'The page opens again. Load it once more.'])->assertSessionHas('message.text', 'All 2 people who asked get a message.');
    at($this, F_SUPPORT)->post("/hq/fixes/{$fix->id}/end", ['done' => true, 'words' => 'The page opens again. Load it once more.'])->assertSessionHas('message.kind', 'stopped');
    expect($first->refresh()->stage)->toBe('done')->and($first->messages()->get()->last()?->words)->toBe('The page opens again. Load it once more.')->and($second->messages()->count())->toBe(3);
    $seen = at($this, F_OWNER, $this->centre)->get('/centre/help')->viewData('page')['props']['repaired'];
    expect($seen)->toHaveCount(1)->and($seen[0])->toMatchArray(['title' => 'The page of bills is white', 'yours' => true]);
    // Another centre reads it too, without knowing who asked.
    $other = openCentre('Baobab', '0821544009');
    expect(at($this, '0821544009', $other)->get('/centre/help')->viewData('page')['props']['repaired'][0]['yours'])->toBeFalse();
    $third = ($this->ask)(F_NURSE);
    at($this, F_SUPPORT)->post("/hq/help/{$third->id}/fix", ['fix' => $fix->id])->assertSessionHas('message.kind', 'stopped');
    at($this, F_SUPPORT)->post("/hq/fixes/{$fix->id}/again")->assertSessionHas('message.title', 'Open again');
    at($this, F_SUPPORT)->post("/hq/help/{$third->id}/fix", ['fix' => $fix->id])->assertSessionHas('message.kind', 'done');
});

it('says why something will not be done, and keeps other people of HQ out', function (): void {
    at($this, F_SUPPORT)->post('/hq/fixes', ['title' => 'A button in pink', 'kind' => 'idea', 'harm' => 'small', 'key' => (string) Str::uuid()])->assertSessionHas('message.kind', 'done');
    $fix = Fix::query()->sole();
    at($this, F_SUPPORT)->put("/hq/fixes/{$fix->id}", ['title' => 'A button in another colour', 'kind' => 'idea', 'harm' => 'small', 'doing' => true])->assertSessionHas('message.title', 'Saved');
    at($this, F_SUPPORT)->post("/hq/fixes/{$fix->id}/end", ['done' => false, 'words' => 'Colours have a meaning here, so all centres have the same.'])->assertSessionHas('message.title', 'Closed');
    expect(at($this, F_OWNER, $this->centre)->get('/centre/help')->viewData('page')['props']['repaired'])->toBe([]);
    hqMember('hq-finance', '0820000004');
    at($this, '0820000004')->get('/hq/fixes')->assertForbidden();
    at($this, '0820000004')->get('/hq/training')->assertForbidden();
    at($this, F_SUPPORT)->get('/hq/training')->assertForbidden();
});

it('sees each hour how many have practised, also after practice begins anew', function (): void {
    $this->artisan('starts:watch')->assertSuccessful();
    // Invited people do not count before their first sign-in.
    $row = fn () => DB::table('centre_starts')->where('for_centre_id', $this->centre->id)->first(['team', 'practised']);
    $before = $row()->team;
    at($this, F_NURSE, $this->centre)->get('/centre');
    at($this, F_DESK, $this->centre)->get('/centre');
    $this->artisan('starts:watch');
    expect($row()->team)->toBeGreaterThanOrEqual($before)->and($row()->practised)->toBe(0);
    DB::table('centre_starts')->update(['practised' => 2]);
    $this->artisan('starts:watch');
    expect($row()->practised)->toBe(min(2, $row()->team));
});

it('fills the pages on a test system only, and asks at most 110 questions of the database', function (): void {
    $this->artisan('demo:first-weeks', ['owner' => F_OWNER, 'trainer' => F_TRAINER])->assertFailed();
    config(['platform.demo' => true]);
    ($this->turn)(false);
    $this->artisan('demo:first-weeks', ['owner' => F_OWNER, 'trainer' => F_TRAINER, '--over' => true])->assertSuccessful();
    app()->forgetScopedInstances();
    foreach (['/hq/training', '/hq/fixes'] as $page) {
        DB::enableQueryLog();
        at($this, F_TRAINER)->get($page)->assertOk();
        expect(count(DB::getQueryLog()))->toBeLessThan(110);
        DB::flushQueryLog();
    }
    expect(($this->board)()['numbers'])->toMatchArray(['centres' => 1, 'alone' => 75])->and(($this->weeks)(F_OWNER)['next'])->not->toBeNull();
    at($this, F_TRAINER)->get('/hq/training/'.Training::query()->where('state', 'done')->sole()->id)->assertOk();
});
