<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\FamilySays\FamilySay;
use App\FamilySays\SayDesk;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Privacy\MyData;
use App\Support\HelpRequest;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const SAYS_OWNER = '0821940001';
const SAYS_NURSE = '0821940002';
const SAYS_LEAD = '0821940003';
const SAYS_MOTHER = '0831940004';
const SAYS_OTHER = '0831940005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-05 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', SAYS_OWNER);
    Update::query()->updateOrCreate(['key' => SayDesk::UPDATE], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $account = Account::forPhone(Phone::from(SAYS_MOTHER));
    $people = [];

    foreach ([['self', 'Nomvula', '1985-02-25'], ['child', 'Amo', '2020-03-01'], ['parent', 'Grace', '1950-01-01']] as [$relation, $first, $born]) {
        $people[$first] = $account->people()->create(['relation' => $relation, 'first_name' => $first, 'last_name' => 'Dube', 'birth_date' => $born]);
    }

    ($this->in)(function () use ($people): void {
        $owner = StaffMember::query()->sole();
        app(Team::class)->invite(Phone::from(SAYS_NURSE), 'Grace', ['nurse'], $owner);
        app(Team::class)->invite(Phone::from(SAYS_LEAD), 'Lerato', ['quality-lead'], $owner);
        StaffMember::query()->update(['status' => 'active']);

        foreach ($people as $first => $person) {
            $p = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', (string) $person->birth_date, 'female', 'none', null, null, 'cash', null, null), [], 40, $owner)->id;
            $this->{$first} = CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $p, 'checked_at' => now(), 'sees_all' => true])->id;
        }
    });
    $this->tell = fn (array $more = [], string $by = SAYS_MOTHER) => at($this, $by)->from('/me/says')->post('/me/says', ['link' => $this->Nomvula, 'about' => 'words', 'hard' => 3, 'words' => 'I did not know the word fasting', 'named' => false, 'key' => (string) str()->uuid(), ...$more]);
    $this->mine = fn (string $by = SAYS_MOTHER): array => at($this, $by)->get('/me/says')->assertOk()->viewData('page')['props']['page'];
    $this->board = fn (string $by = SAYS_LEAD): array => at($this, $by, $this->centre)->get('/centre/family-says')->assertOk()->viewData('page')['props']['board'];
    $this->step = fn (string $step, ?string $words = null, string $by = SAYS_LEAD) => at($this, $by, $this->centre)->from('/centre/family-says')->post('/centre/family-says/'.($this->in)(fn () => FamilySay::query()->orderByDesc('created_at')->firstOrFail()->id)."/{$step}", ['key' => (string) str()->uuid(), 'words' => $words]);
});

it('is gone when it is off, but nobody loses an answer', function (): void {
    ($this->tell)()->assertSessionHas('message.kind', 'done');
    ($this->step)('answer', 'Thank you, we changed it.');
    Update::query()->where('key', SayDesk::UPDATE)->delete();
    app()->forgetScopedInstances();
    at($this, SAYS_LEAD, $this->centre)->get('/centre/family-says')->assertNotFound();
    ($this->tell)()->assertNotFound();
    expect(($this->mine)())->toMatchArray(['places' => []])->and(($this->mine)()['rows'][0]['answer']['words'])->toBe('Thank you, we changed it.');
});

it('hides who wrote it, unless this person wants to be named', function (): void {
    ($this->tell)()->assertSessionHas('message.kind', 'done');
    at($this, SAYS_LEAD, $this->centre)->get('/centre/family-says')->assertOk()->assertDontSee('Nomvula')->assertDontSee($this->Nomvula)->assertSee('fasting');
    ($this->tell)(['link' => $this->Amo, 'named' => true]);
    expect(array_column(($this->board)()['rows'], 'name'))->toEqualCanonicalizing([null, 'A parent of Amo Dube']);
    // Locked in the database, and only for the people who answer.
    expect(json_encode(DB::connection('pgsql_owner')->table('family_says')->get(['words', 'name'])))->not->toContain('fasting')->not->toContain('Amo');
    at($this, SAYS_NURSE, $this->centre)->get('/centre/family-says')->assertForbidden();
});

it('lets people write only for themselves and their young children', function (): void {
    expect(array_column(($this->mine)()['places'], 'who'))->toBe(['Nomvula', 'Amo']);
    ($this->tell)(['link' => $this->Grace])->assertNotFound();
    ($this->tell)([], SAYS_OTHER)->assertNotFound();
    expect(($this->mine)(SAYS_OTHER))->toBe(['places' => [], 'rows' => []]);
    ($this->tell)(['about' => 'stars'])->assertSessionHasErrors('about');
    ($this->tell)(['hard' => 9, 'words' => ''])->assertSessionHasErrors(['hard', 'words']);
    $key = (string) str()->uuid();
    ($this->tell)(['key' => $key]);
    ($this->tell)(['key' => $key]);
    expect(($this->mine)()['rows'])->toHaveCount(1);
    foreach (range(1, 4) as $i) {
        ($this->tell)();
    }
    ($this->tell)()->assertSessionHas('message.kind', 'stopped');
});

it('brings the answer to the phone, once', function (): void {
    ($this->tell)();
    expect(($this->mine)()['rows'][0])->toMatchArray(['state' => 'new', 'answer' => null, 'named' => false])->and(at($this, SAYS_LEAD, $this->centre)->get('/centre/family-says')->viewData('page')['props']['says'])->toBe(1);
    ($this->step)('look');
    expect(($this->mine)()['rows'][0]['state'])->toBe('look')->and(at($this, SAYS_MOTHER)->get('/me')->viewData('page')['props']['says'])->toBe(0);
    ($this->step)('answer', '')->assertSessionHasErrors('words');
    ($this->step)('answer', 'Fasting means: nothing to eat.')->assertSessionHas('message.kind', 'done');
    ($this->step)('answer', 'Another answer')->assertSessionHas('message.kind', 'stopped');
    expect(($this->mine)()['rows'][0]['answer']['words'])->toBe('Fasting means: nothing to eat.')->and(at($this, SAYS_MOTHER)->get('/me')->viewData('page')['props']['says'])->toBe(1);
    // The patient does not read who of the team wrote it down in the log, and downloads all of it.
    expect(json_encode(app(MyData::class)->collect(Account::forPhone(Phone::from(SAYS_MOTHER)))))->toContain('Fasting means');
    $this->travel(15)->days();
    expect(at($this, SAYS_MOTHER)->get('/me')->viewData('page')['props']['says'])->toBe(0);
});

it('gives HQ only what a person writes anew, never the message and never the name', function (): void {
    ($this->tell)(['named' => true]);
    ($this->step)('hq', 'nomvula cannot find the button')->assertSessionHas('message.kind', 'stopped');
    ($this->step)('hq', 'The button for yes is hard to find on a small phone.')->assertSessionHas('message.kind', 'done');
    ($this->step)('hq', 'The button for yes is hard to find on a small phone.');
    $asked = HelpRequest::query()->sole();
    expect($asked)->toMatchArray(['kind' => 'centre', 'topic' => 'broken'])->and(json_encode([$asked->toArray(), $asked->messages()->get()->toArray()]))->toContain('hard to find')->not->toContain('fasting')->not->toContain('Nomvula');
    expect(($this->board)()['rows'][0])->toMatchArray(['state' => 'hq'])->and(($this->board)()['rows'][0]['lines'][0]['help'])->toMatchArray(['done' => false, 'answered' => false]);
    ($this->step)('answer', 'It is on the list of repairs.')->assertSessionHas('message.kind', 'done');
});

it('writes down what somebody without a phone says, and nobody can change it', function (): void {
    at($this, SAYS_LEAD, $this->centre)->post('/centre/family-says', ['about' => 'time', 'hard' => 2, 'words' => 'We waited long', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['rows'][0])->toMatchArray(['wrote' => 'Lerato', 'name' => null, 'hard' => 2])->and(array_sum(($this->board)()['chart']['little']))->toBe(1);

    foreach (['update family_says set hard = 1', 'delete from family_says', 'delete from family_say_lines'] as $sql) {
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::statement($sql))))->toThrow(QueryException::class, 'permission denied');
    }

    $theirs = openCentre('Other', '0821940099');
    at($this, '0821940099', $theirs)->post('/centre/family-says/'.($this->in)(fn () => FamilySay::query()->sole()->id).'/look', ['key' => (string) str()->uuid()])->assertNotFound();
});

it('fills a test system with made-up words, and says so', function (): void {
    config(['platform.demo' => true]);
    $this->artisan('demo:centre', ['phone' => '0821940100', 'name' => 'Demo', '--says' => '0831940101'])->assertSuccessful();
    $board = at($this, '0821940100', Centre::query()->where('name', 'Demo')->sole())->get('/centre/family-says')->assertOk()->viewData('page')['props']['board'];
    expect($board['rows'])->toHaveCount(9)->and(array_filter($board['rows'], fn (array $r): bool => ! str_starts_with($r['words'], 'Made up')))->toBe([])->and(($this->mine)('0831940101')['rows'])->toHaveCount(1);
});
