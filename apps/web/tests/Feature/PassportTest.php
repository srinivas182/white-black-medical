<?php

declare(strict_types=1);

use App\Care\Treatment;
use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Identity\Phone;
use App\Passport\OwnRecord;
use App\Passport\Paper;
use App\Patients\Patient;
use App\Patients\SearchMarks;
use App\Tenancy\CentreContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

const SIPHO_PHONE = '0834444444';
const NOSY = '0835555555';
const KEEPERS = '0821111111';

function inPassport(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

function kin(string $phone, string $first, string $born, string $relation, string $last = 'Khumalo'): string
{
    return Account::forPhone(Phone::from($phone))->people()->create(['first_name' => $first, 'last_name' => $last, 'birth_date' => $born, 'relation' => $relation])->id;
}

/** A photo of a page with a dark block, taken with the phone on its side when `turned`. */
function photo(bool $turned = false, int $wide = 600, int $high = 400): string
{
    $page = imagecreatetruecolor($wide, $high);
    imagefill($page, 0, 0, (int) imagecolorallocate($page, 250, 250, 250));
    imagefilledrectangle($page, 0, 0, intdiv($wide, 4), intdiv($high, 4), (int) imagecolorallocate($page, 20, 20, 20));
    ob_start();
    imagejpeg($page, null, 90);
    $jpg = (string) ob_get_clean();
    // The notes of a camera: how it was held (6), and words that must not stay.
    $notes = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x02\x01\x0E\0\x02\0\0\0\x0C\0\0\0\x26\x01\x12\0\x03\0\0\0\x01\0".chr($turned ? 6 : 1)."\0\0\0\0\0\0Lives here!\0";

    return substr($jpg, 0, 2)."\xFF\xE1".pack('n', strlen($notes) + 2).$notes.substr($jpg, 2);
}

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo(new DateTimeImmutable('2027-01-05 12:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => KEEPERS]);
    $this->centre = Centre::query()->sole();
    $this->file = inPassport($this->centre, fn (): string => Patient::query()->where('file_number', 1)->sole()->id);
    $this->me = kin(SIPHO_PHONE, 'Sipho', '1975-03-30', 'self');
    $this->code = function (string $file): string {
        at($this, KEEPERS, $this->centre)->post("/centre/patients/{$file}/code");

        return (string) session('code');
    };
    $this->connect = function (string $phone, string $who, string $file) {
        $code = ($this->code)($file);

        return at($this, $phone)->post('/me/connect', ['who' => $who, 'code' => $code]);
    };
    $this->page = fn (string $phone = SIPHO_PHONE, ?string $who = null): array => at($this, $phone)->get('/me/passport'.($who === null ? '' : "?who={$who}"))->assertOk()->viewData('page')['props'];
    $this->kinds = fn (array $page): array => array_count_values(array_column($page['entries'], 'kind'));
    $this->send = fn (string $file, array $change = [], string $phone = SIPHO_PHONE) => at($this, $phone)->from('/me/passport')->post('/me/passport/papers', ['who' => $this->me, 'kind' => 'result', 'title' => 'Blood test', 'day' => '2026-12-20', 'picture' => UploadedFile::fake()->createWithContent('photo.jpg', $file), ...$change]);
});

it('asks for the birth date before it opens the pages of a family', function (): void {
    $account = Account::forPhone(Phone::from(SIPHO_PHONE));
    $visit = fn (string $path) => $this->actingAs($account)->withSession(['door_open' => null])->get($path);
    $visit('/me/passport')->assertRedirect('/me/door');
    $visit('/me')->assertRedirect('/me/door');
    $visit('/me/door')->assertInertia(fn (AssertableInertia $p) => $p->component('me/Door')->where('own', true)->missing('name'));
    $try = fn (string $date) => $this->actingAs($account)->post('/me/door', ['birth_date' => $date]);
    $try('1975-03-31')->assertSessionHas('message.kind', 'stopped');
    $this->actingAs($account)->get('/me')->assertRedirect('/me/door');
    $try('1975-03-30')->assertRedirect();
    $this->actingAs($account)->get('/me')->assertOk();
    $this->actingAs($account)->get('/me/privacy')->assertSee('Somebody typed a wrong birth date');

    // Another account on the same browser starts closed.
    kin(NOSY, 'Zodwa', '1980-01-01', 'self');
    $this->actingAs(Account::forPhone(Phone::from(NOSY)))->get('/me')->assertRedirect('/me/door');
});

it('stops guessing the birth date after five times', function (): void {
    $account = Account::forPhone(Phone::from(SIPHO_PHONE));

    foreach (range(1, 5) as $day) {
        $this->actingAs($account)->withSession(['door_open' => null])->post('/me/door', ['birth_date' => "1975-04-0{$day}"]);
    }

    $this->actingAs($account)->post('/me/door', ['birth_date' => '1975-03-30'])->assertSessionHas('message.text', 'This was wrong too often. Try again tomorrow, or use a code from your centre.');
    $this->travel(25)->hours();
    $this->actingAs($account)->post('/me/door', ['birth_date' => '1975-03-30'])->assertRedirect();
    $this->actingAs($account)->get('/me')->assertOk();
});

it('tells the story of a centre only after a code from the desk, with who wrote it', function (): void {
    expect(($this->page)()['entries'])->toBe([]);
    ($this->connect)(SIPHO_PHONE, $this->me, $this->file)->assertSessionHas('message.kind', 'done');
    inPassport($this->centre, fn () => Treatment::create(['patient_id' => $this->file, 'what' => 'Injection: left arm', 'items' => [['name' => 'Syringe', 'count' => 1, 'batch' => 'B77']], 'done_by' => StaffMember::query()->firstOrFail()->id, 'key' => (string) Str::uuid()]));
    $page = ($this->page)();
    expect(($this->kinds)($page))->toMatchArray(['vitals' => 6, 'visit' => 1, 'treatment' => 1])->and($page['centres'])->toBe([['name' => 'Sunrise Medical Centre', 'all' => true]]);
    $set = collect($page['entries'])->firstWhere('kind', 'vitals');
    expect($set)->toMatchArray(['centre' => 'Sunrise Medical Centre', 'by' => 'Thandi Radebe', 'corrected' => false])->and(((array) $set['values'])['systolic'])->toBe(138);
    // Newest first.
    expect(array_column($page['entries'], 'at'))->toBe(collect($page['entries'])->pluck('at')->sortDesc()->values()->all());
});

it('shows a corrected value once, and never a line that was taken out, a note or a sign', function (): void {
    ($this->connect)(SIPHO_PHONE, $this->me, $this->file);
    inPassport($this->centre, function (): void {
        $by = StaffMember::query()->firstOrFail()->id;
        $line = fn (array $more): VitalSigns => VitalSigns::create(['patient_id' => $this->file, 'taken_at' => now(), 'taken_by' => $by, 'key' => (string) Str::uuid(), ...$more]);
        $wrong = $line(['values' => ['pulse' => 199], 'note' => 'Seems nervous', 'signals' => ['version' => 'x', 'points' => ['pulse' => 3]]]);
        $line(['values' => ['pulse' => 99], 'note' => 'Seems nervous', 'signals' => ['version' => 'x', 'points' => ['pulse' => 1]], 'corrects_id' => $wrong->id, 'why' => 'Wrong key']);
        $other = $line(['values' => ['weight' => 41.5]]);
        $line(['values' => [], 'corrects_id' => $other->id, 'why' => 'Another patient']);
    });
    $all = json_encode(($this->page)(), JSON_THROW_ON_ERROR);
    expect($all)->toContain('"pulse":99')->not->toContain('"pulse":199')->not->toContain('41.5')->not->toContain('nervous')->not->toContain('points')->not->toContain('Another patient')
        ->and(collect(($this->page)()['entries'])->where('corrected', true))->toHaveCount(1);
});

it('keeps what a centre writes about somebody of 12 years or older away from other accounts', function (): void {
    [$child, $teen, $partner] = [kin(SIPHO_PHONE, 'Amo', '2018-02-02', 'child'), kin(SIPHO_PHONE, 'Tumi', '2015-01-06', 'child'), kin(SIPHO_PHONE, 'Lerato', '1978-08-14', 'partner')];
    // Tumi turns 12 tomorrow.
    $files = inPassport($this->centre, function (): array {
        foreach ([[3, '2018-02-02'], [2, '2015-01-06']] as [$n, $born]) {
            Patient::query()->where('file_number', $n)->sole()->update(['birth_date' => $born, 'birth_mark' => app(SearchMarks::class)->of('birth', $born)]);
        }

        return Patient::query()->orderBy('file_number')->pluck('id')->all();
    });
    ($this->connect)(SIPHO_PHONE, $child, $files[2])->assertSessionHas('message.kind', 'done');
    ($this->connect)(SIPHO_PHONE, $teen, $files[1])->assertSessionHas('message.kind', 'done');
    expect(($this->page)(SIPHO_PHONE, $child)['centres'][0]['all'])->toBeTrue()->and(($this->page)(SIPHO_PHONE, $teen)['entries'])->not->toBe([]);

    $this->travel(1)->days();
    $page = ($this->page)(SIPHO_PHONE, $teen);
    expect($page['entries'])->toBe([])->and($page['person']['private'])->toBeTrue()->and($page['centres'][0]['all'])->toBeFalse()->and(($this->page)(SIPHO_PHONE, $partner)['person']['private'])->toBeTrue();

    // A younger birth date does not open it again: the desk has to look at an ID first.
    at($this, SIPHO_PHONE)->put("/me/people/{$teen}", ['first_name' => 'Tumi', 'last_name' => 'Khumalo', 'birth_date' => '2017-01-06', 'relation' => 'child'])->assertSessionHas('message.kind', 'done');
    expect(($this->page)(SIPHO_PHONE, $teen)['entries'])->toBe([]);
});

it('keeps medicines and allergies in the words of the patient', function (): void {
    $write = fn (array $data, string $phone = SIPHO_PHONE) => at($this, $phone)->from('/me/passport')->post('/me/passport/records', ['who' => $this->me, ...$data]);
    $write(['kind' => 'medicine', 'name' => ''])->assertSessionHasErrors('name');
    $write(['kind' => 'medicine', 'name' => 'Metformin', 'since' => '2030-01-01'])->assertSessionHasErrors('since');
    $write(['kind' => 'medicine', 'name' => 'Metformin 500 mg', 'how' => '1 in the morning', 'since' => '2025-03-01', 'from' => 'Dr Mokoena'])->assertSessionHas('message.kind', 'done');
    $write(['kind' => 'allergy', 'name' => 'Penicillin', 'what' => 'Rash'])->assertSessionHas('message.kind', 'done');
    $write(['kind' => 'allergy', 'name' => 'x'], NOSY)->assertNotFound();
    expect(OwnRecord::query()->toBase()->pluck('details')->implode(' '))->not->toContain('Penicillin');

    $page = ($this->page)();
    expect($page['medicines'][0])->toMatchArray(['name' => 'Metformin 500 mg', 'how' => '1 in the morning', 'ended' => null])->and($page['allergies'][0])->toMatchArray(['name' => 'Penicillin', 'what' => 'Rash'])->and(($this->kinds)($page))->toBe(['medicine' => 1]);
    $id = $page['medicines'][0]['id'];

    foreach ([['post', "{$id}/stop", ['stopped' => true]], ['delete', $id, []]] as [$method, $path, $data]) {
        at($this, NOSY)->{$method}("/me/passport/records/{$path}", $data)->assertNotFound();
    }

    at($this, SIPHO_PHONE)->post("/me/passport/records/{$id}/stop", ['stopped' => true])->assertSessionHas('message.title', 'Marked as stopped');
    expect(($this->page)()['medicines'][0]['ended'])->toBe('2027-01-05');
    at($this, SIPHO_PHONE)->delete("/me/passport/records/{$id}")->assertSessionHas('message.kind', 'done');
    expect(($this->page)()['medicines'])->toBe([]);
});

it('stores a paper drawn again, turned, locked, and only for the own account', function (): void {
    ($this->send)(photo(turned: true))->assertSessionHas('message.kind', 'done');
    $paper = Paper::query()->sole();
    $stored = (string) Storage::disk('local')->get($paper->path());
    expect($stored)->not->toContain('JFIF')->not->toContain('Lives here')->and($paper->getRawOriginal('title'))->not->toContain('Blood');

    $jpg = at($this, SIPHO_PHONE)->get("/me/passport/papers/{$paper->id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
    expect(getimagesizefromstring($jpg))->toMatchArray([400, 600, IMAGETYPE_JPEG])->and($jpg)->not->toContain('Lives here')->not->toContain('Exif');
    // The dark corner went from the left top to the right top.
    $seen = imagecreatefromstring($jpg);
    expect(imagecolorat($seen, 390, 10) & 255)->toBeLessThan(80)->and(imagecolorat($seen, 10, 10) & 255)->toBeGreaterThan(200);

    foreach (['get', 'delete'] as $method) {
        at($this, NOSY)->{$method}("/me/passport/papers/{$paper->id}")->assertNotFound();
        at($this, KEEPERS, $this->centre)->{$method}("/me/passport/papers/{$paper->id}")->assertNotFound();
    }

    at($this, SIPHO_PHONE)->delete("/me/passport/papers/{$paper->id}")->assertSessionHas('message.kind', 'done');
    Storage::disk('local')->assertMissing($paper->path());
    expect(Paper::query()->count())->toBe(0);
});

it('takes only pictures, and not without end', function (): void {
    foreach (['%PDF-1.7 something' => 'PDF', '<svg></svg>' => 'not a picture', photo(wide: 90, high: 90) => 'too small'] as $file => $words) {
        ($this->send)($file)->assertSessionHas('message.kind', 'stopped');
        expect(session('message.text'))->toContain($words);
    }

    ($this->send)(photo(), ['day' => '2027-02-01'])->assertSessionHasErrors('day');
    ($this->send)(photo(), ['title' => ''])->assertSessionHasErrors('title');
    ($this->send)(photo(), [], NOSY)->assertNotFound();

    foreach (range(1, 60) as $i) {
        Paper::create(['person_id' => $this->me, 'kind' => 'other', 'title' => "Old {$i}", 'day' => '2020-01-01', 'bytes' => 1]);
    }

    ($this->send)(photo())->assertSessionHas('message.text', 'There is room for 60 papers. Delete an old one first.');
    Storage::disk('local')->assertDirectoryEmpty('papers');
});

it('fills the form before a visit from the passport, and sends nothing by itself', function (): void {
    OwnRecord::create(['person_id' => $this->me, 'kind' => 'medicine', 'details' => ['name' => 'Metformin', 'how' => '1 in the morning']]);
    OwnRecord::create(['person_id' => $this->me, 'kind' => 'medicine', 'details' => ['name' => 'Old pill'], 'ended_on' => '2026-01-01']);
    OwnRecord::create(['person_id' => $this->me, 'kind' => 'allergy', 'details' => ['name' => 'Penicillin', 'what' => 'Rash']]);
    ($this->connect)(SIPHO_PHONE, $this->me, $this->file);
    $next = at($this, SIPHO_PHONE)->get('/me/visits')->viewData('page')['props']['next'][0];
    $visit = at($this, SIPHO_PHONE)->get("/me/visits/{$next['link']}/{$next['id']}")->viewData('page')['props']['visit'];
    expect($visit['own'])->toBe(['medicines' => 'Metformin, 1 in the morning', 'allergies' => 'Penicillin, Rash'])->and($visit['health'])->toBeNull();
    at($this, KEEPERS, $this->centre)->get("/centre/visits/{$next['id']}")->assertInertia(fn (AssertableInertia $p) => $p->where('form.filled', false))->assertDontSee('Penicillin');
});

it('puts the passport into the download', function (): void {
    ($this->connect)(SIPHO_PHONE, $this->me, $this->file);
    OwnRecord::create(['person_id' => $this->me, 'kind' => 'allergy', 'details' => ['name' => 'Penicillin']]);
    ($this->send)(photo());
    $get = fn (string $kind) => at($this, SIPHO_PHONE)->withSession(['signed_in_at' => now()->getTimestamp()])->get("/me/privacy/my-data.{$kind}")->assertOk();
    $data = json_decode($get('json')->getContent(), true);
    expect($data['passport'][0]['allergies'][0]['name'])->toBe('Penicillin')->and($data['passport'][0]['care'])->toHaveCount(6)->and($data['papers'][0]['picture'])->toStartWith('data:image/jpeg;base64,');
    $get('html')->assertSee('Penicillin')->assertSee('data:image/jpeg;base64,', false)->assertSee('Thandi Radebe');
});

it('works the same in the patient app', function (): void {
    $token = Account::forPhone(Phone::from(SIPHO_PHONE))->createToken('Test phone')->plainTextToken;
    $call = function (string $method, string $path, array $data = []) use ($token) {
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();

        return $this->withToken($token)->json($method, "/api/v1/me/{$path}", $data);
    };
    $call('GET', 'passport')->assertForbidden()->assertJsonPath('code', 'birth_date');
    $call('GET', 'door')->assertJsonPath('open', false);
    $call('POST', 'door', ['birth_date' => '1975-03-29'])->assertConflict();
    $call('POST', 'door', ['birth_date' => '1975-03-30'])->assertOk();
    $call('GET', 'door')->assertJsonPath('open', true);
    $call('POST', 'passport/records', ['who' => $this->me, 'kind' => 'allergy', 'name' => 'Nuts'])->assertOk()->assertJsonPath('allergies.0.name', 'Nuts');
    app()->forgetScopedInstances();
    app('auth')->forgetGuards();
    $id = $this->withToken($token)->post('/api/v1/me/passport/papers', ['who' => $this->me, 'kind' => 'card', 'title' => 'Vaccines', 'day' => '2020-05-05', 'picture' => UploadedFile::fake()->createWithContent('p.jpg', photo())], ['Accept' => 'application/json'])->assertOk()->json('entries.0.id');
    expect($call('GET', "passport/papers/{$id}")->assertOk()->json('picture'))->toStartWith('data:image/jpeg;base64,');
    $call('DELETE', "passport/papers/{$id}")->assertOk()->assertJsonPath('papers', 0);
});
