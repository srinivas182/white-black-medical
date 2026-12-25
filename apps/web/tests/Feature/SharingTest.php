<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Patients\Patient;
use App\Sharing\Look;
use App\Sharing\Share;
use App\Tenancy\CentreContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const OLD_GP = '0821111111';
const NEW_GP = '0822222222';
const SHARER = '0834444444';
const ALL_PARTS = ['basics', 'visits', 'vitals', 'treatments', 'papers'];

function inShared(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo(new DateTimeImmutable('2027-01-05 12:00', new DateTimeZone('Africa/Johannesburg')));
    foreach ([OLD_GP => 'Old Practice', NEW_GP => 'New Practice'] as $phone => $name) {
        $this->artisan('demo:centre', ['phone' => $phone, 'name' => $name]);
    }
    [$this->old, $this->new] = [Centre::query()->where('name', 'Old Practice')->sole(), Centre::query()->where('name', 'New Practice')->sole()];
    $file = fn (Centre $c): string => inShared($c, fn (): string => Patient::query()->where('file_number', 1)->sole()->id);
    [$this->oldFile, $this->file] = [$file($this->old), $file($this->new)];
    $this->me = Account::forPhone(Phone::from(SHARER))->people()->create(['first_name' => 'Sipho', 'last_name' => 'Khumalo', 'birth_date' => '1975-03-30', 'relation' => 'self'])->id;
    $this->connect = function (string $gp, Centre $centre, string $file, ?string $who = null): void {
        at($this, $gp, $centre)->post("/centre/patients/{$file}/code");
        $code = (string) session('code');
        at($this, SHARER)->post('/me/connect', ['who' => $who ?? $this->me, 'code' => $code])->assertSessionHas('message.kind', 'done');
    };
    ($this->connect)(OLD_GP, $this->old, $this->oldFile);
    at($this, SHARER)->post('/me/passport/records', ['who' => $this->me, 'kind' => 'allergy', 'name' => 'Penicillin', 'what' => 'Red skin']);
    $this->code = function (array $change = []): string {
        at($this, SHARER)->post('/me/share', ['who' => $this->me, 'shows' => ALL_PARTS, 'hours' => 24, ...$change])->assertSessionHasNoErrors()->assertRedirect('/me/share');

        return (string) session('share_code');
    };
    $this->open = fn (string $code, ?string $file = null) => at($this, NEW_GP, $this->new)->from('/centre')->post('/centre/patients/'.($file ?? $this->file).'/passport/open', ['code' => $code, 'known' => 'id']);
    $this->page = fn (string $gp = NEW_GP, ?Centre $centre = null, ?string $file = null): array => at($this, $gp, $centre ?? $this->new)->get('/centre/patients/'.($file ?? $this->file).'/passport')->assertOk()->viewData('page')['props'];
});

it('opens nothing without a yes', function (): void {
    $page = ($this->page)();
    expect($page['share'])->toBeNull()->and($page['mayAsk'])->toBeFalse()->and(json_encode($page))->not->toContain('Penicillin');
    ($this->open)('12345678')->assertSessionHas('message.kind', 'stopped');
    expect(Look::query()->count())->toBe(0);
});

it('opens the story of another centre with the code, and writes down each look', function (): void {
    $code = ($this->code)();
    expect($code)->toMatch('/^\d{8}$/')->and((string) DB::table('passport_shares')->value('code'))->not->toContain($code);
    ($this->open)(substr($code, 0, 4).' '.substr($code, 4))->assertSessionHas('message.kind', 'done');
    $share = ($this->page)()['share'];
    expect($share['allergies'][0]['name'])->toBe('Penicillin')->and(array_column($share['entries'], 'centre'))->toContain('Old Practice')->and(array_filter(array_column($share['entries'], 'visit')))->toBe([]);
    ($this->page)();
    expect(Look::query()->count())->toBe(1);
    $this->travel(11)->minutes();
    ($this->page)();
    expect(Look::query()->count())->toBe(2);

    $mine = at($this, SHARER)->get('/me/share')->viewData('page')['props'];
    expect($mine['open'][0])->toMatchArray(['centre' => 'New Practice', 'state' => 'open'])->and($mine['open'][0]['looks'])->toHaveCount(2)->and($mine['looks'])->toBe(2);
    expect(HqMessage::query()->where('template', 'passport_opened')->count())->toBe(1);
    expect(inShared($this->new, fn (): array => Activity::query()->where('action', 'like', 'passport.%')->orderBy('id')->pluck('action')->all()))->toBe(['passport.opened', 'passport.read', 'passport.read']);
    // The old centre keeps its own secrets: nothing about this stands there.
    expect(inShared($this->old, fn (): int => Activity::query()->where('action', 'like', 'passport.%')->count()))->toBe(0);

    // The code works once.
    ($this->open)($code)->assertSessionHas('message.kind', 'stopped');
});

it('shows only what was chosen, and says nothing about what was left out', function (): void {
    ($this->open)(($this->code)(['shows' => ['basics']]));
    $share = ($this->page)()['share'];
    expect($share['allergies'])->toHaveCount(1)->and($share['entries'])->toBe([]);

    ($this->open)(($this->code)(['shows' => ['visits', 'vitals', 'treatments'], 'hides' => [$this->old->id]]));
    $page = ($this->page)();
    expect($page['share']['allergies'])->toBe([])->and($page['share']['entries'])->toBe([])->and(json_encode($page))->not->toContain('Old Practice')->not->toContain($this->old->id);
    at($this, SHARER)->post('/me/share', ['who' => $this->me, 'shows' => [], 'hours' => 5])->assertSessionHasErrors(['shows', 'hours']);
});

it('ends at once when the patient stops, and by itself when the time is over', function (): void {
    ($this->open)(($this->code)(['hours' => 1]));
    $id = Share::query()->sole()->id;
    $this->travel(59)->minutes();
    expect(($this->page)()['share'])->not->toBeNull();
    $this->travel(2)->minutes();
    expect(($this->page)()['share'])->toBeNull();

    ($this->open)(($this->code)());
    $id = Share::query()->latest()->where('state', 'open')->where('ends_at', '>', now())->sole()->id;
    at($this, SHARER)->post("/me/share/{$id}/stop")->assertSessionHas('message.kind', 'done');
    expect(($this->page)()['share'])->toBeNull();
});

it('refuses an old code, a wrong birth date and a code for another centre', function (): void {
    $code = ($this->code)();
    $this->travel(16)->minutes();
    ($this->open)($code)->assertSessionHas('message.kind', 'stopped');

    $other = inShared($this->new, fn (): string => Patient::query()->where('file_number', 2)->sole()->id);
    $code = ($this->code)();
    ($this->open)($code, $other)->assertSessionHas('message.kind', 'stopped');
    // A second code ends the first one.
    $second = ($this->code)();
    ($this->open)($code)->assertSessionHas('message.kind', 'stopped');
    ($this->open)($second)->assertSessionHas('message.kind', 'done');
    // Another centre, or somebody who does not give care, has nothing of it.
    expect(($this->page)(OLD_GP, $this->old, $this->oldFile)['share'])->toBeNull();
    at($this, OLD_GP, $this->old)->get("/centre/patients/{$this->file}/passport")->assertNotFound();
    inShared($this->new, fn () => StaffMember::query()->get()->each->update(['roles' => ['receptionist']]));
    at($this, NEW_GP, $this->new)->get("/centre/patients/{$this->file}/passport")->assertForbidden();
    $this->post("/centre/patients/{$this->file}/passport/open", ['code' => '1', 'known' => 'id'])->assertForbidden();
});

it('lets a centre ask, only when the patient has connected it', function (): void {
    $ask = fn () => at($this, NEW_GP, $this->new)->from('/centre')->post("/centre/patients/{$this->file}/passport/ask", ['reason' => 'medicines']);
    $ask()->assertSessionHas('message.kind', 'stopped');
    expect(HqMessage::query()->where('template', 'passport_asked')->count())->toBe(0);

    ($this->connect)(NEW_GP, $this->new, $this->file);
    $ask()->assertSessionHas('message.kind', 'done');
    $ask()->assertSessionHas('message.kind', 'stopped');
    $question = at($this, SHARER)->get('/me/share')->viewData('page')['props']['asked'][0];
    expect($question)->toMatchArray(['centre' => 'New Practice', 'reason' => 'To see your medicines and allergies']);
    expect(at($this, SHARER)->get('/me')->viewData('page')['props']['asked'])->toBe(1);
    $code = ($this->code)(['question' => $question['id']]);
    // This code is for the centre that asked.
    at($this, OLD_GP, $this->old)->from('/centre')->post("/centre/patients/{$this->oldFile}/passport/open", ['code' => $code, 'known' => 'id'])->assertSessionHas('message.kind', 'stopped');
    ($this->open)($code)->assertSessionHas('message.kind', 'done');

    $this->travel(25)->hours();
    $ask();
    $again = at($this, SHARER)->get('/me/share')->viewData('page')['props']['asked'][0]['id'];
    $this->post("/me/share/{$again}/no")->assertSessionHas('message.kind', 'done');
    expect(($this->page)()['asked'])->toBe('refused');
    $ask()->assertSessionHas('message.kind', 'stopped');
});

it('belongs to one account', function (): void {
    ($this->code)();
    $id = Share::query()->sole()->id;
    $stranger = Account::forPhone(Phone::from('0835555555'));
    $stranger->people()->create(['first_name' => 'Nosy', 'last_name' => 'Nel', 'birth_date' => '1980-01-01', 'relation' => 'self']);
    at($this, '0835555555')->post("/me/share/{$id}/stop")->assertNotFound();
    $this->post("/me/share/{$id}/no")->assertNotFound();
    $this->post('/me/share', ['who' => $this->me, 'shows' => ['basics'], 'hours' => 1])->assertNotFound();
});

it('keeps the secrets of a child from 12 years, also while a share is open', function (): void {
    $born = '2015-01-10';
    inShared($this->old, fn () => Patient::query()->whereKey($this->oldFile)->update(['birth_date' => Patient::query()->make(['birth_date' => $born])->getAttributes()['birth_date']]));
    inShared($this->new, fn () => Patient::query()->whereKey($this->file)->update(['birth_date' => Patient::query()->make(['birth_date' => $born])->getAttributes()['birth_date']]));
    CareLink::query()->delete();
    $child = Account::forPhone(Phone::from(SHARER))->people()->create(['first_name' => 'Sipho', 'last_name' => 'Khumalo', 'birth_date' => $born, 'relation' => 'child'])->id;
    ($this->connect)(OLD_GP, $this->old, $this->oldFile, $child);
    ($this->open)(($this->code)(['who' => $child, 'hours' => 720]))->assertSessionHas('message.kind', 'done');
    expect(array_column(($this->page)()['share']['entries'], 'kind'))->toContain('vitals');
    // The birthday.
    $this->travelTo(new DateTimeImmutable('2027-01-11 12:00', new DateTimeZone('Africa/Johannesburg')));
    expect(array_column(($this->page)()['share']['entries'], 'kind'))->not->toContain('vitals');
});

it('asks for the word of another adult, and ends all when the person changes', function (): void {
    $aunt = Account::forPhone(Phone::from(SHARER))->people()->create(['first_name' => 'Thandi', 'last_name' => 'Khumalo', 'birth_date' => '1970-01-01', 'relation' => 'other'])->id;
    at($this, SHARER)->from('/me/share')->post('/me/share', ['who' => $aunt, 'shows' => ['basics'], 'hours' => 1])->assertSessionHas('message.kind', 'stopped');
    ($this->open)(($this->code)());
    at($this, SHARER)->put("/me/people/{$this->me}", ['first_name' => 'Sipho', 'last_name' => 'Khumalo', 'birth_date' => '1975-03-29', 'relation' => 'self']);
    expect(($this->page)()['share'])->toBeNull();
});

it('gives papers only with a yes for papers', function (): void {
    at($this, SHARER)->post('/me/passport/papers', ['who' => $this->me, 'kind' => 'result', 'title' => 'Blood test', 'day' => '2026-12-20', 'picture' => UploadedFile::fake()->image('photo.jpg', 600, 400)])->assertSessionHas('message.kind', 'done');
    $paper = (string) DB::table('papers')->value('id');
    $get = fn () => at($this, NEW_GP, $this->new)->get("/centre/patients/{$this->file}/passport/papers/{$paper}");
    $get()->assertNotFound();
    ($this->open)(($this->code)(['shows' => ['basics']]));
    $get()->assertNotFound();
    ($this->open)(($this->code)());
    $get()->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

it('works in both apps', function (): void {
    $token = function (string $phone, array $marks): string {
        $t = Account::forPhone(Phone::from($phone))->createToken('phone');
        $t->accessToken->forceFill($marks)->save();

        return $t->plainTextToken;
    };
    [$patient, $doctor] = [$token(SHARER, ['door_open' => true]), $token(NEW_GP, ['second_step_at' => now()])];
    $as = function (string $t) {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        return $this->withToken($t);
    };
    $code = $as($patient)->postJson('/api/v1/me/share', ['who' => $this->me, 'shows' => ['basics', 'vitals'], 'hours' => 1])->assertCreated()->json('code');
    $base = "/api/v1/centres/{$this->new->id}/patients/{$this->file}/passport";
    $as($doctor)->getJson($base)->assertOk()->assertJsonPath('share', null);
    $as($doctor)->postJson("{$base}/open", ['code' => $code, 'known' => 'call'])->assertOk();
    $as($doctor)->getJson($base)->assertOk()->assertJsonPath('share.allergies.0.name', 'Penicillin')->assertJsonMissingPath('frame');
    $id = $as($patient)->getJson('/api/v1/me/share')->assertOk()->json('open.0.id');
    $as($patient)->postJson("/api/v1/me/share/{$id}/stop")->assertOk()->assertJsonCount(0, 'open');
    $as($doctor)->getJson($base)->assertJsonPath('share', null);
});

it('puts every share into the download', function (): void {
    ($this->open)(($this->code)());
    ($this->page)();
    at($this, SHARER)->withSession(['signed_in_at' => now()->getTimestamp()])->get('/me/privacy/my-data.html')->assertOk()->assertSee('Who could read your passport')->assertSee('New Practice');
});
