<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Words\Languages;
use App\Words\WordEvent;
use App\Words\WordRules;
use App\Words\WordText;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const L_ME = '0721533001';
const L_OWNER = '0821533002';

beforeEach(function (): void {
    $this->on = function (string $state = 'done'): void {
        Update::query()->delete();
        Update::query()->create(['key' => 'languages', 'state' => $state, 'percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->on)();
    // As on the live system: nothing that nobody has checked.
    $this->live = function (): void {
        config(['platform.demo' => false]);
        app()->forgetScopedInstances();
    };
    $this->hq = function (string $role = 'hq-super-admin', string $phone = '0820000001'): object {
        Account::forPhone(Phone::from($phone))->id === HqMember::query()->where('role', $role)->value('account_id') || hqMember($role, $phone);

        return at($this, $phone);
    };
    $this->id = fn (string $en): string => 'w'.substr(hash('sha256', $en), 0, 15);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    /** Every text of the first pages, read by a native speaker. */
    $this->core = function (string $but = ''): void {
        $rules = app(WordRules::class);

        foreach ($rules->words() as $id => $word) {
            if ($rules->places()[$word['place']]['core'] && $word['en'] !== $but) {
                WordText::query()->updateOrCreate(['lang' => 'zu', 'word_id' => $id], ['en' => $word['en'], 'text' => "Z {$word['en']}", 'state' => 'checked', 'by' => 'Nomsa Dlamini', 'checked_at' => now(), 'written_by' => 'HQ']);
            }
        }

        Cache::flush();
        app()->forgetScopedInstances();
    };
});

it('has the list of all texts up to date, with our first try for texts that exist', function (): void {
    exec('node '.escapeshellarg(base_path('../../packages/domain/scripts/words.mjs')).' --check 2>&1', $said, $code);
    expect($code)->toBe(0, implode("\n", $said));
    $rules = app(WordRules::class);
    $english = array_column($rules->words(), 'en');

    foreach (array_keys($rules->languages()) as $lang) {
        foreach ($rules->drafts($lang) as $en => $text) {
            expect($english)->toContain($en)->and(WordRules::blanks($text))->toBe(WordRules::blanks($en), $en);
        }
    }
});

it('shows our first try only on a test system', function (): void {
    $this->get('/words/zu')->assertOk()->assertJsonPath('texts.Home', 'Ikhaya');
    ($this->live)();
    $this->get('/words/zu')->assertNotFound();
    expect(app(Languages::class)->choices())->toBe([]);
    $this->put('/language', ['language' => 'zu'])->assertSessionHas('message.kind', 'stopped');
});

it('offers a language only when every text of the first pages was checked', function (): void {
    ($this->live)();
    ($this->core)('Book a visit');
    expect(app(Languages::class)->mayChoose('zu'))->toBeFalse();
    ($this->core)();
    expect(app(Languages::class)->mayChoose('zu'))->toBeTrue()->and(array_column(app(Languages::class)->choices(), 'key'))->toBe(['en', 'zu']);
    // A page about consent that nobody has checked stays English, word by word.
    $texts = app(Languages::class)->texts('zu');
    expect($texts)->toHaveKey('Home')->not->toHaveKey('Counting without names');
    // It may not say that it is isiZulu while most of it is English: a voice would read it wrong.
    $this->put('/language', ['language' => 'zu'])->assertRedirect();
    expect(($this->props)($this->get('/sign-in'))['words'])->toMatchArray(['lang' => 'zu', 'page' => 'en', 'test' => false]);
});

it('takes a language away at once when a text of the first pages is taken back', function (): void {
    ($this->live)();
    ($this->core)();
    $id = ($this->id)('Home');
    $row = WordText::query()->where('word_id', $id)->sole();
    ($this->hq)()->post("/hq/words/zu/{$id}/back", ['version' => $row->version])->assertSessionHas('message.title', 'Taken back');
    app()->forgetScopedInstances();
    expect($row->refresh()->only(['state', 'by']))->toBe(['state' => 'draft', 'by' => ''])->and(app(Languages::class)->mayChoose('zu'))->toBeFalse();
});

it('keeps the choice with the person, before and after the sign-in', function (): void {
    $this->put('/language', ['language' => 'zu'])->assertRedirect();
    expect(($this->props)($this->get('/sign-in'))['words']['lang'])->toBe('zu');
    $this->post('/sign-in', ['phone' => L_ME]);
    $this->post('/sign-in/code', ['code' => session('test_code')])->assertRedirect();
    $account = Account::forPhone(Phone::from(L_ME))->refresh();
    expect($account->language)->toBe('zu')->and(($this->props)($this->actingAs($account)->withSession(['language' => null])->get('/me'))['words']['lang'])->toBe('zu');
    // Back to English is a choice too.
    $this->put('/language', ['language' => 'en'])->assertRedirect();
    expect($account->refresh()->language)->toBeNull();
    $this->put('/language', ['language' => 'xx'])->assertSessionHas('message.kind', 'stopped');
});

it('keeps the pages of the staff in English', function (): void {
    $centre = openCentre('Sunrise', L_OWNER);
    Account::forPhone(Phone::from(L_OWNER))->forceFill(['language' => 'zu'])->save();
    expect(($this->props)(at($this, L_OWNER, $centre)->get('/centre'))['words'])->toBeNull();
});

it('is all English again when the function goes back', function (): void {
    $account = Account::forPhone(Phone::from(L_ME));
    $account->forceFill(['language' => 'zu'])->save();
    ($this->on)('back');
    expect(app(Languages::class)->of($account))->toBe('en')->and(app(Languages::class)->choices())->toBe([]);
    $this->get('/words/zu')->assertNotFound();
    // The choice stays for the day when it comes back.
    ($this->on)();
    expect(app(Languages::class)->of($account->refresh()))->toBe('zu');
});

it('lets HQ write and check one text at a time, and a change makes it a draft again', function (): void {
    $id = ($this->id)('Free now');
    $at = "/hq/words/zu/{$id}";
    ($this->hq)()->post("{$at}/check", ['name' => 'Nomsa Dlamini', 'read' => true, 'version' => 0])->assertSessionHas('message.text', 'There is no text yet. Write it first.');
    ($this->hq)()->put($at, ['text' => ' Kuvulekile  manje ', 'version' => 0])->assertSessionHas('message.kind', 'done');
    $row = WordText::query()->where('word_id', $id)->sole();
    expect($row->only(['text', 'state', 'version']))->toBe(['text' => 'Kuvulekile manje', 'state' => 'draft', 'version' => 1]);
    ($this->hq)()->post("{$at}/check", ['name' => 'Nomsa', 'read' => true, 'version' => 1])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)()->post("{$at}/check", ['name' => 'Nomsa Dlamini', 'version' => 1])->assertSessionHasErrors('read');
    ($this->hq)()->post("{$at}/check", ['name' => 'Nomsa Dlamini', 'read' => true, 'version' => 1])->assertSessionHas('message.title', 'Checked');
    // Somebody else had the page open and would write over it.
    ($this->hq)()->put($at, ['text' => 'Okunye', 'version' => 1])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)()->put($at, ['text' => 'Kuvulekile', 'version' => 2])->assertSessionHas('message.kind', 'done');
    expect($row->refresh()->only(['text', 'state', 'by']))->toBe(['text' => 'Kuvulekile', 'state' => 'draft', 'by' => '']);
    expect(WordEvent::query()->where('word_id', $id)->oldest()->pluck('what')->all())->toEqualCanonicalizing(['written', 'checked', 'written']);
});

it('wants two different people for words about health and consent', function (): void {
    $word = collect(app(WordRules::class)->words())->firstWhere('en', 'Counting without names');
    $at = "/hq/words/zu/{$word['id']}";
    ($this->hq)()->put($at, ['text' => 'Ukubala ngaphandle kwamagama', 'version' => 0]);
    ($this->hq)()->post("{$at}/check", ['name' => 'Nomsa Dlamini', 'read' => true, 'version' => 1])->assertSessionHas('message.title', 'One of two');
    ($this->live)();
    expect(app(Languages::class)->texts('zu'))->not->toHaveKey('Counting without names');
    ($this->hq)()->post("{$at}/check", ['name' => 'nomsa  dlamini', 'read' => true, 'version' => 2])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)()->post("{$at}/check", ['name' => 'Thabo Zulu', 'read' => true, 'version' => 2])->assertSessionHas('message.title', 'Checked');
    app()->forgetScopedInstances();
    expect(app(Languages::class)->texts('zu'))->toHaveKey('Counting without names');
});

it('never loses a blank, and takes no code from a page', function (): void {
    $id = ($this->id)('{0} at {1}.');
    $put = fn (string $text) => ($this->hq)()->put("/hq/words/zu/{$id}", ['text' => $text, 'version' => WordText::query()->where('word_id', $id)->value('version') ?? 0]);
    $put('{0} e-Soweto.')->assertSessionHas('message.kind', 'stopped');
    $put('{0} e-{2}.')->assertSessionHas('message.kind', 'stopped');
    $put('E-{1} no-<b>{0}</b>.')->assertSessionHas('message.kind', 'done');
    expect(WordText::query()->where('word_id', $id)->value('text'))->toBe('E-{1} no-{0}.');
});

it('gives a table to a translator, and everything that comes back is a draft', function (): void {
    $table = ($this->hq)()->get('/hq/words/zu/table')->assertOk()->getContent();
    expect($table)->toContain('"Home","Ikhaya","draft"')->toContain('"id","place","english","text"');
    $line = fn (string $en, string $text, ?string $id = null): string => implode(';', array_map(fn (string $c): string => '"'.str_replace('"', '""', $c).'"', [$id ?? ($this->id)($en), 'x', $en, $text, 'checked', 'Nomsa Dlamini']));
    $file = "id;place;english;text;state;checked by\r\n".implode("\r\n", [$line('Free now', 'Kuvulekile manje'), $line('Home', 'Ikhaya'), $line('{0} at {1}.', 'Akukho'), $line('An old text', 'Okudala', ($this->id)('Visits')), $line('Before', '')]);
    ($this->hq)()->post('/hq/words/zu/table', ['file' => UploadedFile::fake()->createWithContent('t.csv', "\u{FEFF}{$file}")])->assertSessionHas('message.title', '1 saved, 2 not');
    expect(WordText::query()->sole()->only(['text', 'state', 'by']))->toBe(['text' => 'Kuvulekile manje', 'state' => 'draft', 'by' => '']);
    ($this->hq)()->post('/hq/words/zu/table', ['file' => UploadedFile::fake()->createWithContent('t.csv', "a,b\r\n1,2")])->assertSessionHas('message.kind', 'stopped');
});

it('shows HQ the places, and only the roles that may see it', function (): void {
    $board = ($this->props)(($this->hq)()->get('/hq/words/zu?place=door&state=draft'))['board'];
    expect($board['numbers']['all'])->toBe(count(app(WordRules::class)->words()))->and($board['numbers']['checked'])->toBe(0)
        ->and(collect($board['rows'])->pluck('state')->unique()->all())->toBe(['draft'])->and($board['places'][0])->toMatchArray(['key' => 'door', 'core' => true]);
    ($this->hq)()->get('/hq/words/xx')->assertNotFound();
    ($this->hq)('hq-onboarding-and-training', '0820000002')->get('/hq/words')->assertOk();
    ($this->hq)('hq-finance', '0820000003')->get('/hq/words')->assertForbidden();
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->get('/hq/words')->assertRedirect();
});

it('keeps who checked what for good', function (): void {
    ($this->hq)()->put('/hq/words/zu/'.($this->id)('Free now'), ['text' => 'Kuvulekile', 'version' => 0]);
    expect(fn () => DB::transaction(fn () => WordEvent::query()->toBase()->update(['by' => 'x'])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => WordEvent::query()->toBase()->delete()))->toThrow(QueryException::class);
});

it('sends messages in the language of the person, unless the centre wrote its own', function (): void {
    $centre = openCentre('Sunrise', L_OWNER);
    Account::forPhone(Phone::from(L_ME))->forceFill(['language' => 'zu'])->save();
    $send = fn (string $template): ?string => app(CentreContext::class)->run($centre->id, function () use ($template): ?string {
        $patient = Patient::query()->first() ?? app(PatientBook::class)->register(new PatientDetails('Lerato', 'Khumalo', '1980-04-15', 'female', 'none', null, (string) Phone::from(L_ME), 'cash', null, 'yes'), [], 1, StaffMember::query()->firstOrFail());
        app(Messenger::class)->toPatient($template, ['centre' => 'Sunrise', 'day' => 'Thu 7 Jan', 'time' => '09:00'], $patient);

        return CentreMessage::query()->where('template', $template)->latest('id')->firstOrFail()->ownText();
    });
    expect($send('visit_booked'))->toContain('ukuvakasha kwakho kubhukhelwe')->and($send('visit_moved'))->toBeNull();
    ($this->live)();
    expect($send('visit_booked'))->toBeNull();
});

it('gives the app its texts, and remembers the choice', function (): void {
    $this->getJson('/api/v1/words')->assertOk()->assertJsonPath('choices.1.key', 'zu')->assertJsonPath('test', true);
    $version = $this->getJson('/api/v1/words/zu')->assertOk()->assertJsonPath('texts.Home', 'Ikhaya')->json('version');
    $this->get("/words/zu?v={$version}")->assertHeader('Cache-Control', 'immutable, max-age=604800, public');
    $code = $this->postJson('/api/v1/sign-in', ['phone' => L_ME, 'language' => 'zu'])->json('testCode');
    $answer = $this->postJson('/api/v1/sign-in/code', ['phone' => L_ME, 'code' => $code, 'device' => 'a phone', 'language' => 'zu'])->assertOk()->assertJsonPath('language', 'zu');
    $this->withToken($answer->json('token'))->putJson('/api/v1/me/language', ['language' => 'en'])->assertOk()->assertJsonPath('language', 'en');
    expect(Account::forPhone(Phone::from(L_ME))->refresh()->language)->toBeNull();
});
