<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Identity\Phone;
use App\Notes\Note;
use App\Notes\NoteDraft;
use App\Patients\Patient;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const WRITER = '0821111111';
const COLLEAGUE = '0823333333';
const READER = '0834444444';
const WORDS = ['reason' => 'Cough for five days', 'think' => 'Common cold', 'advice' => 'Drink a lot. Come back if you get a fever.'];

function inNotes(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 12:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => WRITER, 'name' => 'Sun Practice']);
    $this->centre = Centre::query()->sole();
    $this->file = inNotes($this->centre, fn (): string => Patient::query()->where('file_number', 1)->sole()->id);
    $this->colleague = function (string $role): void {
        at($this, WRITER, $this->centre)->post('/centre/team', ['name' => 'Thabo Dlamini', 'phone' => COLLEAGUE, 'roles' => [$role]])->assertSessionHas('message.kind', 'done');
    };
    $this->sign = fn (array $change = [], string $phone = WRITER) => at($this, $phone, $this->centre)->from('/centre')->post("/centre/patients/{$this->file}/notes", ['body' => WORDS, ...$change]);
    $this->story = fn (string $phone = WRITER): array => at($this, $phone, $this->centre)->get("/centre/patients/{$this->file}/story")->assertOk()->viewData('page')['props'];
    $this->notes = fn (string $phone = WRITER): array => array_values(array_filter(($this->story)($phone)['entries'], fn (array $e): bool => $e['kind'] === 'note'));
    $this->patient = function (string $born = '1975-03-30', string $relation = 'self'): string {
        $id = Account::forPhone(Phone::from(READER))->people()->create(['first_name' => 'Sipho', 'last_name' => 'Khumalo', 'birth_date' => $born, 'relation' => $relation])->id;
        at($this, WRITER, $this->centre)->post("/centre/patients/{$this->file}/code");
        $code = (string) session('code');
        at($this, READER)->post('/me/connect', ['who' => $id, 'code' => $code])->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->passport = fn (): array => array_values(array_filter(at($this, READER)->get('/me/passport')->viewData('page')['props']['entries'], fn (array $e): bool => $e['kind'] === 'note'));
});

it('signs a note with name and time, and locks the words', function (): void {
    ($this->sign)()->assertSessionHas('message.title', 'Signed');
    $note = ($this->notes)()[0];
    expect(array_column($note['parts'], 'text', 'key'))->toBe(WORDS)->and($note['by'])->toBe('Dr Naledi Mokoena')->and($note['at'])->toBe('2027-01-05 12:00')->and($note['note'])->toMatchArray(['mine' => true, 'open' => false, 'late' => null]);
    expect((string) inNotes($this->centre, fn () => DB::table('notes')->value('body')))->not->toContain('Cough');
    ($this->sign)(['body' => ['reason' => '  ']])->assertSessionHasErrors('body');
    ($this->sign)(['body' => ['diagnosis' => 'x']])->assertSessionHasErrors('body');

    // The log tells that, not what.
    $log = json_encode(inNotes($this->centre, fn () => Activity::query()->where('action', 'like', 'note.%')->get(['action', 'details'])->toArray()));
    expect($log)->toContain('note.signed')->not->toContain('Cough')->not->toContain('cold');
});

it('counts a note once when it is tapped twice', function (): void {
    $key = (string) str()->uuid();
    ($this->sign)(['key' => $key]);
    ($this->sign)(['key' => $key])->assertSessionHas('message.kind', 'done');
    expect(($this->notes)())->toHaveCount(1);
});

it('never changes a signed note, also not in the database', function (): void {
    ($this->sign)();
    expect(fn () => inNotes($this->centre, fn () => DB::table('notes')->update(['closed' => true])))->toThrow(QueryException::class);
});

it('corrects with a new version and a reason, and keeps the old one', function (): void {
    ($this->sign)(['open' => true]);
    $id = ($this->notes)()[0]['id'];
    $this->travel(20)->minutes();
    $correct = fn (string $note, array $change = [], string $phone = WRITER) => at($this, $phone, $this->centre)->from('/centre')->post("/centre/patients/{$this->file}/notes/{$note}/correct", ['body' => [...WORDS, 'think' => 'Flu'], 'why' => 'Test was positive', ...$change]);
    $correct($id, ['why' => ' '])->assertSessionHasErrors('why');
    $correct($id)->assertSessionHas('message.kind', 'done');
    $notes = ($this->notes)();
    expect($notes)->toHaveCount(1)->and($notes[0]['corrected'])->toBeTrue()->and($notes[0]['at'])->toBe('2027-01-05 12:00')->and($notes[0]['note'])->toMatchArray(['open' => true, 'signed' => '2027-01-05 12:20']);
    expect($notes[0]['note']['older'][0]['why'])->toBe('Test was positive')->and(array_column($notes[0]['note']['older'][0]['parts'], 'text', 'key')['think'])->toBe('Common cold');
    // Two people on two screens: the old version cannot be corrected again.
    $correct($id)->assertSessionHas('message.kind', 'stopped');
    ($this->colleague)('doctor-and-solo-gp');
    $correct($notes[0]['id'], [], COLLEAGUE)->assertSessionHas('message.kind', 'stopped');
});

it('asks why when a note is written later', function (): void {
    ($this->sign)(['day' => '2027-01-03'])->assertSessionHasErrors('late');
    ($this->sign)(['day' => '2027-01-06', 'late' => 'x'])->assertSessionHasErrors('day');
    ($this->sign)(['day' => '2027-01-03', 'late' => 'No electricity'])->assertSessionHasNoErrors();
    expect(($this->notes)()[0])->toMatchArray(['at' => '2027-01-03'])->and(($this->notes)()[0]['note']['late'])->toBe('No electricity');
});

it('is for people who give care, never for the desk', function (string $role, bool $reads): void {
    ($this->sign)();
    ($this->colleague)($role);
    $answer = at($this, COLLEAGUE, $this->centre)->get("/centre/patients/{$this->file}/story");
    $reads ? $answer->assertOk() : $answer->assertForbidden();
    $signed = ($this->sign)([], COLLEAGUE);
    $reads ? $signed->assertSessionHas('message.kind', 'done') : $signed->assertForbidden();
})->with([['nurse', true], ['doctor-and-solo-gp', true], ['counsellor-psychologist-or-social-worker', true], ['receptionist', false], ['practice-manager', false], ['billing-and-claims', false], ['community-health-worker', false]]);

it('shows a private note only to the writer', function (): void {
    ($this->sign)(['closed' => true, 'open' => true]);
    ($this->colleague)('nurse');
    $seen = ($this->notes)(COLLEAGUE)[0];
    expect($seen['parts'])->toBe([])->and($seen['note'])->toMatchArray(['locked' => true, 'closed' => true])->and(json_encode($seen))->not->toContain('cold');
    expect(($this->notes)()[0]['parts'])->toHaveCount(3)->and(($this->notes)()[0]['note']['open'])->toBeFalse();
});

it('keeps a draft for the writer alone, and throws it away after signing', function (): void {
    at($this, WRITER, $this->centre)->put("/centre/patients/{$this->file}/note/draft", ['body' => ['reason' => 'Cou']])->assertNoContent();
    $this->put("/centre/patients/{$this->file}/note/draft", ['body' => ['reason' => 'Cough', 'plan' => null]])->assertNoContent();
    expect((array) ($this->story)()['draft']['body'])->toBe(['reason' => 'Cough'])->and(($this->notes)())->toBe([]);
    expect(at($this, WRITER, $this->centre)->get('/centre')->viewData('page')['props']['drafts'][0]['name'])->toBe('Sipho Khumalo');
    ($this->colleague)('nurse');
    expect(($this->story)(COLLEAGUE)['draft'])->toBeNull();
    ($this->sign)();
    expect(inNotes($this->centre, fn (): int => NoteDraft::query()->count()))->toBe(0);
});

it('lets the patient read what the writer decides', function (): void {
    ($this->patient)();
    ($this->sign)();
    expect(array_column(($this->passport)()[0]['parts'], 'key'))->toBe(['advice'])->and(($this->passport)()[0])->not->toHaveKey('note');
    $id = ($this->notes)()[0]['id'];
    $open = fn (bool $yes) => at($this, WRITER, $this->centre)->from('/centre')->put("/centre/patients/{$this->file}/notes/{$id}/open", ['open' => $yes])->assertSessionHas('message.kind', 'done');
    $open(true);
    expect(array_column(($this->passport)()[0]['parts'], 'key'))->toBe(['reason', 'think', 'advice']);
    $open(false);
    expect(array_column(($this->passport)()[0]['parts'], 'key'))->toBe(['advice']);
    // Without words for the patient there is nothing to see.
    ($this->sign)(['body' => ['think' => 'Wait for the test']]);
    expect(($this->passport)())->toHaveCount(1);
});

it('keeps notes about a child from 12 years away from the parent', function (): void {
    inNotes($this->centre, fn () => Patient::query()->whereKey($this->file)->update(['birth_date' => Patient::query()->make(['birth_date' => '2015-01-10'])->getAttributes()['birth_date']]));
    ($this->patient)('2015-01-10', 'child');
    ($this->sign)(['open' => true]);
    expect(($this->passport)())->toHaveCount(1);
    $this->travelTo(new DateTimeImmutable('2027-01-11 12:00', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->passport)())->toBe([]);
});

it('puts a shared passport next to the own story, only while it is open', function (): void {
    $me = ($this->patient)();
    ($this->sign)();
    $this->artisan('demo:centre', ['phone' => '0822222222', 'name' => 'Hill Practice']);
    $hill = Centre::query()->where('name', 'Hill Practice')->sole();
    $file = inNotes($hill, fn (): string => Patient::query()->where('file_number', 1)->sole()->id);
    $page = fn (): array => at($this, '0822222222', $hill)->get("/centre/patients/{$file}/story")->assertOk()->viewData('page')['props'];
    expect($page()['shared'])->toBeNull()->and(array_unique(array_column($page()['entries'], 'centre')))->toBe(['Hill Practice']);

    at($this, READER)->post('/me/share', ['who' => $me, 'shows' => ['vitals'], 'hours' => 1]);
    $code = (string) session('share_code');
    at($this, '0822222222', $hill)->post("/centre/patients/{$file}/passport/open", ['code' => $code, 'known' => 'id'])->assertSessionHas('message.kind', 'done');
    $seen = $page();
    expect(array_values(array_unique(array_column($seen['entries'], 'centre'))))->toEqualCanonicalizing(['Hill Practice', 'Sun Practice'])->and(json_encode($seen))->not->toContain('Drink a lot');

    // With notes: only what the patient can read.
    at($this, READER)->post('/me/share', ['who' => $me, 'shows' => ['notes'], 'hours' => 1]);
    $code = (string) session('share_code');
    at($this, '0822222222', $hill)->post("/centre/patients/{$file}/passport/open", ['code' => $code, 'known' => 'id']);
    expect(json_encode($page()))->toContain('Drink a lot')->not->toContain('Common cold');
    $this->travel(61)->minutes();
    expect(json_encode($page()))->not->toContain('Drink a lot');
});

it('belongs to one centre and one patient', function (): void {
    ($this->sign)();
    $id = ($this->notes)()[0]['id'];
    $other = inNotes($this->centre, fn (): string => Patient::query()->where('file_number', 2)->sole()->id);
    at($this, WRITER, $this->centre)->post("/centre/patients/{$other}/notes/{$id}/correct", ['body' => WORDS, 'why' => 'x'])->assertNotFound();
    $hill = openCentre('Hill Practice', '0829999999');
    inNotes($hill, fn () => StaffMember::query()->first()?->update(['roles' => ['doctor-and-solo-gp']]));
    at($this, '0829999999', $hill)->get("/centre/patients/{$this->file}/story")->assertNotFound();
    expect(inNotes($hill, fn (): int => Note::query()->count()))->toBe(0);
});

it('works in the care app and stands in the download of the patient', function (): void {
    ($this->patient)();
    $t = Account::forPhone(Phone::from(WRITER))->createToken('phone');
    $t->accessToken->forceFill(['second_step_at' => now()])->save();
    $api = function () use ($t) {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        return $this->withToken($t->plainTextToken);
    };
    $base = "/api/v1/centres/{$this->centre->id}/patients/{$this->file}";
    $api()->putJson("{$base}/note/draft", ['body' => ['reason' => 'Cough']])->assertOk();
    $api()->getJson("{$base}/story")->assertOk()->assertJsonPath('draft.body.reason', 'Cough')->assertJsonMissingPath('frame');
    $api()->postJson("{$base}/notes", ['body' => WORDS])->assertCreated();
    $id = collect($api()->getJson("{$base}/story")->json('entries'))->firstWhere('kind', 'note')['id'];
    $api()->putJson("{$base}/notes/{$id}/open", ['open' => true])->assertOk();
    $api()->postJson("{$base}/notes/{$id}/correct", ['body' => WORDS, 'why' => 'Typing'])->assertOk();
    $this->flushHeaders();
    app('auth')->forgetGuards();
    at($this, READER)->withSession(['signed_in_at' => now()->getTimestamp()])->get('/me/privacy/my-data.html')->assertOk()->assertSee('Drink a lot');
});
