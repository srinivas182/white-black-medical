<?php

declare(strict_types=1);

use App\Country\Country;
use App\Country\CountryKit;
use App\Identity\Account;
use App\Identity\Phone;
use App\Updates\Update;
use App\Words\Languages;
use App\Words\WordRules;
use App\Words\WordText;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

const LW_BOSS = '0820000001';
const LW_LAND = '0820000002';
const LW_ME = '0721960001';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-04 09:00', new DateTimeZone('Africa/Johannesburg')));

    foreach (['languages', 'word-trials', CountryKit::UPDATE] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    app()->forgetScopedInstances();
    hqMember('hq-super-admin', LW_BOSS);
    hqMember('hq-country-manager', LW_LAND);
    $this->hq = fn (string $path, array $said = [], string $by = LW_BOSS) => at($this, $by)->from('/hq/words')->post("/hq/{$path}", $said);
    $this->extra = fn (string $by = LW_BOSS): array => at($this, $by)->get('/hq/countries/ZA')->assertOk()->viewData('page')['props']['page']['extra'];
    $this->board = fn (string $lang = 'zu', string $place = ''): array => at($this, LW_BOSS)->get("/hq/words/{$lang}/trials".($place ? "?place={$place}" : ''))->assertOk()->viewData('page')['props']['board'];
    $this->live = function (): void {
        config(['platform.demo' => false]);
        app()->forgetScopedInstances();
        Cache::flush();
    };
});

it('counts a free day only after a second person has looked at the source', function (): void {
    $said = ['day' => '2027-11-03', 'title' => 'Election day', 'source' => 'Government notice, made up for this test'];
    ($this->hq)('countries/ZA/free-days', [...$said, 'day' => '2027-10-01'])->assertSessionHasErrors('day');
    ($this->hq)('countries/ZA/free-days', [...$said, 'source' => ''])->assertSessionHasErrors('source');
    ($this->hq)('countries/ZA/free-days', [...$said, 'day' => '2027-12-25'])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)('countries/ZA/free-days', $said)->assertSessionHas('message.kind', 'done');
    ($this->hq)('countries/ZA/free-days', $said)->assertSessionHas('message.kind', 'stopped');
    $id = ($this->extra)()[0]['id'];
    expect(Country::here()->holiday('2027-11-03'))->toBeNull()->and(($this->extra)()[0]['mine'])->toBeTrue()->and(($this->extra)(LW_LAND)[0]['mine'])->toBeFalse();
    ($this->hq)("countries/ZA/free-days/{$id}/check")->assertSessionHas('message.kind', 'stopped');
    ($this->hq)("countries/ZA/free-days/{$id}/check", [], LW_LAND)->assertSessionHas('message.kind', 'done');
    app()->forgetScopedInstances();
    expect(Country::here()->holiday('2027-11-03'))->toBe('Election day')->and(Country::here()->isWorkday(now()->setDate(2027, 11, 3)))->toBeFalse()->and(Country::of('XT')->holiday('2027-11-03'))->toBeNull();
    ($this->hq)("countries/XT/free-days/{$id}/off")->assertNotFound();
    ($this->hq)("countries/ZA/free-days/{$id}/off");
    app()->forgetScopedInstances();
    expect(Country::here()->holiday('2027-11-03'))->toBeNull()
        ->and(fn () => DB::transaction(fn () => DB::statement("update extra_free_days set title = 'x'")))->toThrow(PDOException::class);
});

it('adds a language that begins empty, and nobody can choose it before native speakers have read the first pages', function (): void {
    ($this->live)();
    ($this->hq)('words', ['key' => 'swahili', 'title' => 'Kiswahili'])->assertSessionHasErrors('key');
    ($this->hq)('words', ['key' => 'ar', 'title' => 'Arabic'])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)('words', ['key' => 'zu', 'title' => 'Zulu'])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)('words', ['key' => 'SW', 'title' => 'Kiswahili'])->assertRedirect('/hq/words/sw');
    app()->forgetScopedInstances();
    expect(array_keys(app(WordRules::class)->languages()))->toBe(['zu', 'xh', 'af', 'sw'])->and(app(Languages::class)->mayChoose('sw'))->toBeFalse();
    $board = at($this, LW_BOSS)->get('/hq/words/sw')->assertOk()->viewData('page')['props']['board'];
    expect($board['own'])->toBeTrue()->and($board['numbers']['checked'])->toBe(0);
    $id = array_key_first(app(WordRules::class)->words());
    at($this, LW_BOSS)->put("/hq/words/sw/{$id}", ['text' => app(WordRules::class)->words()[$id]['en'].' sw', 'version' => 0])->assertSessionHas('message.kind', 'done');
    ($this->hq)('words/sw/off')->assertSessionHas('message.kind', 'stopped');
    WordText::query()->where('lang', 'sw')->delete();
    ($this->hq)('words/sw/off')->assertSessionHas('message.kind', 'done');
    ($this->hq)('words', ['key' => 'sw', 'title' => 'Kiswahili'], LW_LAND)->assertForbidden();
});

it('gives each country its own languages, and the made-up country a made-up one', function (): void {
    expect(array_keys(app(WordRules::class)->languages()))->toBe(['zu', 'xh', 'af']);
    config(['platform.country' => 'XT']);
    app()->forgetScopedInstances();
    $rules = app(WordRules::class);
    expect(array_keys($rules->languages()))->toBe(['xt'])->and($rules->drafts('xt')['We sent 6 numbers to {0}. They work for {1} minutes.'])->toStartWith('Wë')->toContain('{0}', '{1}')
        ->and(app(Languages::class)->mayChoose('xt'))->toBeTrue()->and(app(Languages::class)->mayChoose('zu'))->toBeFalse();
    ($this->live)();
    expect(app(Languages::class)->mayChoose('xt'))->toBeFalse();
});

it('keeps what a patient did not understand, and nothing about the patient', function (): void {
    $me = Account::forPhone(Phone::from(LW_ME));
    $me->people()->create(['first_name' => 'Zanele', 'last_name' => 'Dube', 'birth_date' => '1991-04-17', 'relation' => 'self']);
    $tell = fn (array $said) => at($this, LW_ME)->from('/me')->post('/me/unclear', $said);
    $en = array_values(app(WordRules::class)->words())[2]['en'];
    $tell(['text' => 'Zanele has a sore back', 'why' => 'word'])->assertSessionHas('message.kind', 'stopped');
    $tell(['text' => $en, 'why' => 'My back hurts'])->assertSessionHasErrors('why');
    $tell(['text' => $en, 'why' => 'long'])->assertSessionHas('message.kind', 'done');
    expect((array) DB::table('word_doubts')->sole())->toHaveKeys(['lang', 'word_id', 'mark', 'why', 'day'])->toHaveCount(6)
        ->and(($this->board)('en')['bad'][0])->toMatchArray(['en' => $en, 'doubts' => ['long' => 1]]);
    expect(at($this, LW_ME)->get('/me')->viewData('page')['props']['words']['tell'])->toBeTrue();
    Update::query()->where('key', 'word-trials')->delete();
    $tell(['text' => $en, 'why' => 'long'])->assertNotFound();
});

it('tries a text with people, and begins again when the text changes', function (): void {
    $first = ($this->board)()['next'][0];
    $try = fn (array $row, string $result, string $person, ?string $said = null) => ($this->hq)("words/zu/{$row['id']}/try", ['mark' => $row['mark'], 'person' => $person, 'result' => $result, 'said' => $said]);
    [$one, $two] = [(string) str()->uuid(), (string) str()->uuid()];
    $try($first, 'maybe', $one)->assertSessionHasErrors('result');
    $try($first, 'no', $one, 'It says I have to pay');
    // The same person and the same text count once.
    $try($first, 'yes', $one);
    $try($first, 'yes', $two);
    $board = ($this->board)();
    expect($board['bad'][0])->toMatchArray(['id' => $first['id'], 'yes' => 1, 'partly' => 0, 'no' => 1, 'said' => ['It says I have to pay']])->and($board['numbers'])->toMatchArray(['people' => 2, 'answers' => 2, 'tried' => 1])->and(array_column($board['next'], 'id'))->not->toContain($first['id']);
    at($this, LW_BOSS)->put("/hq/words/zu/{$first['id']}", ['text' => $first['text'].' okulula', 'version' => 0])->assertSessionHas('message.kind', 'done');
    Cache::flush();
    $try($first, 'yes', (string) str()->uuid())->assertSessionHas('message.kind', 'stopped');
    expect(($this->board)()['bad'])->toBe([])->and(($this->board)()['numbers']['answers'])->toBe(0);
});

it('never shows a text to a person that no native speaker has read', function (): void {
    ($this->live)();
    expect(($this->board)()['next'])->toBe([])->and(($this->board)('en')['next'])->toHaveCount(8);
    $id = array_key_first(app(WordRules::class)->words());
    ($this->hq)("words/zu/{$id}/try", ['mark' => str_repeat('a', 16), 'person' => (string) str()->uuid(), 'result' => 'yes'])->assertSessionHas('message.kind', 'stopped');
    expect(DB::table('word_tries')->count())->toBe(0);
    at($this, LW_LAND)->get('/hq/words/zu/trials')->assertForbidden();
});

it('fills the demo once', function (): void {
    $this->artisan('demo:languages', ['--trials' => true])->assertSuccessful();
    $n = DB::table('word_tries')->count();
    $this->artisan('demo:languages', ['--trials' => true])->assertSuccessful();
    expect($n)->toBe(60)->and(DB::table('word_tries')->count())->toBe(60)->and(($this->board)()['bad'])->toHaveCount(3);
});

it('tells a patient who books that a day is a public holiday', function (): void {
    expect(Country::here()->holiday('2027-12-16'))->not->toBeNull();
    $words = array_column(app(WordRules::class)->words(), 'en');

    foreach (Country::here()->holidays() as $h) {
        expect($words)->toContain($h['title']);
    }

    foreach (Country::here()->emergency as $e) {
        expect($words)->toContain($e['title']);
    }
});
