<?php

declare(strict_types=1);

use App\Access\HqAbility;
use App\Bills\Bill;
use App\Bills\Sum;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Country\CountryKit;
use App\Country\CountryLine;
use App\Country\IdNumbers;
use App\Diary\Visit;
use App\Finance\BankFileReader;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Prices\Money;
use App\Refusal;
use App\Scripts\ScriptDesk;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\Updates;
use App\Watch\Cell;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Inertia\Testing\AssertableInertia;

const LAND_HQ = '0820000701';
const LAND_CHIEF = '+99971234567';
const LAND_KEEPER = '0820000702';

function testland(): Country
{
    config(['platform.country' => 'XT']);

    return Country::here();
}

function kitOn(): void
{
    Update::query()->updateOrCreate(['key' => CountryKit::UPDATE], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    app()->forgetScopedInstances();
}

it('knows the free days of South Africa, also the Monday after a Sunday', function (): void {
    $za = Country::of('ZA');
    $free = fn (int $year): array => array_values(array_filter(array_map(fn (int $i): ?string => $za->holiday($d = Carbon::create($year, 1, 1)->addDays($i)) === null ? null : $d->format('m-d'), range(0, 364))));

    // As on the page of the government, https://www.gov.za/about-sa/public-holidays
    expect($free(2027))->toBe(['01-01', '03-21', '03-22', '03-26', '03-29', '04-27', '05-01', '06-16', '08-09', '09-24', '12-16', '12-25', '12-26', '12-27'])
        ->and($free(2026))->toBe(['01-01', '03-21', '04-03', '04-06', '04-27', '05-01', '06-16', '08-09', '08-10', '09-24', '12-16', '12-25', '12-26'])
        ->and($za->holiday('2027-03-22'))->toBe('Human Rights Day, the day after')
        // Thursday before Easter: Friday to Monday are free.
        ->and($za->addWorkdays(Carbon::parse('2027-03-25 09:00'), 2)->toDateTimeString())->toBe('2027-03-31 09:00:00')
        ->and($za->week())->toBe('Monday to Friday')->and(Country::of('XT')->week())->toBe('Sunday to Thursday')
        ->and(Country::of('XT')->addWorkdays(Carbon::parse('2027-01-07'), 1)->toDateString())->toBe('2027-01-10');
});

it('writes and reads money, phones and numbers in the way of each country', function (): void {
    expect(Money::text(152_050))->toBe('R1 520,50')->and(Money::parse('R 1 520,50'))->toBe(152_050)->and((string) Phone::from('082 123 4567'))->toBe('+27821234567')
        ->and(IdNumbers::kinds(Country::here()))->toBe(['za', 'passport', 'none'])->and(IdNumbers::mistake(Country::here(), 'za', '9001015800085'))->not->toBeNull();
    testland();

    expect(Money::text(152_000))->toBe('T$1.520')->and(Money::parse('T$ 1520'))->toBe(152_000)->and(fn () => Money::parse('15,50'))->toThrow(InvalidArgumentException::class, 'without cents')
        // 8% of 100 is 7,41. Nobody can pay 41 cents there.
        ->and(Money::vatInside(10_000, 800))->toBe(700)->and(Sum::discount('10%', 5_500))->toBe(600)->and(Sum::spread(10_000, [1, 1, 1]))->toBe([3_400, 3_300, 3_300])
        ->and((string) Phone::from('7234 5678'))->toBe('+99972345678')->and(Phone::from('+999 7234 5678')->masked())->toBe('+999 ** *** 5678')->and(fn () => Phone::from('082 123 4567'))->toThrow(InvalidArgumentException::class)
        ->and(IdNumbers::kinds(Country::here()))->toBe(['xt', 'passport', 'none'])->and(IdNumbers::mistake(Country::here(), 'xt', 't12345678'))->toBeNull()->and(IdNumbers::mistake(Country::here(), 'xt', '123'))->toContain('The letter T and 8 numbers')
        ->and(BankFileReader::cents('T$ 1.520'))->toBe(152_000)->and(BankFileReader::cents('XTS-1.520'))->toBe(-152_000)
        ->and(Country::here()->vatRateOn('2027-06-30'))->toBe(800)->and(Country::here()->vatRateOn('2027-07-01'))->toBe(950)
        ->and(Country::zone())->toBe('Asia/Kathmandu');
});

it('opens each page of a centre in a country where everything is different, without a word of South Africa', function (): void {
    testland();
    config(['platform.demo' => true]);
    [$owner, $mother] = [Phone::demo('7001'), Phone::demo('7002')];
    $this->artisan('demo:centre', ['phone' => $owner, 'name' => 'Testland Clinic', '--finance' => '', '--desk' => '', '--tests' => '', '--quality' => '', '--checks' => true, '--family' => $mother, '--shelf' => true, '--online' => true, '--employers' => '', '--talks' => true, '--work' => ''])->assertSuccessful();
    app()->forgetScopedInstances();
    hqMember('hq-super-admin', LAND_CHIEF);
    kitOn();
    $centre = Centre::query()->where('name', 'Testland Clinic')->sole();
    $ids = app(CentreContext::class)->run($centre->id, fn (): array => ['{patient}' => Patient::query()->oldest()->firstOrFail()->id, '{visit}' => Visit::query()->where('state', 'booked')->firstOrFail()->id, '{bill}' => Bill::query()->firstOrFail()->id]);
    $seen = ['centre' => 0, 'me' => 0, 'hq' => 0];
    $found = [];

    foreach (['centre' => $owner, 'me' => $mother, 'hq' => LAND_CHIEF] as $part => $phone) {
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $path = strtr($route->uri(), $ids);

            // These pages of HQ hold our questions to people in South Africa, by name of the law. Each country gets its own under Countries.
            // And a new cell can be made for each country, so that page lists all of them.
            if (! in_array('GET', $route->methods(), true) || preg_match("~^{$part}(/|$)~", $path) !== 1 || str_contains($path, '{') || in_array($path, ['hq/countries', 'hq/settings/levels', 'hq/launch', 'hq/updates', 'hq/cell-plans'], true)) {
                continue;
            }

            $answer = at($this, $phone, $part === 'centre' ? $centre : null)->get("/{$path}");
            $answer->getStatusCode() < 500 || $found[] = "{$path}: {$answer->getStatusCode()} ".($answer->exception?->getMessage() ?? '');

            if ($answer->getStatusCode() !== 200) {
                continue;
            }

            $seen[$part]++;
            $view = $answer->baseResponse instanceof Response ? $answer->baseResponse->getOriginalContent() : null;
            $text = $view instanceof View ? (string) json_encode($view->getData()['page']['props'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : (string) $answer->getContent();

            // The number of a row can hold the five digits of an emergency number by chance. Nobody reads it.
            $text = (string) preg_replace('/\b[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\b/', 'id', $text);

            foreach (['South Afric', 'Johannesburg', 'HPCSA', 'SAHPRA', 'CIPC', '10177', '+27', '"za"', 'ZAR', 'POPIA'] as $word) {
                str_contains($text, $word) && $found[] = "{$path}: {$word}, ".mb_substr($text, max(0, (int) mb_strpos($text, $word) - 60), 130);
            }

            preg_match('/["\s]R ?\d[\d ]*(,\d\d)?["\s.,]/', $text, $m) === 1 && $found[] = "{$path}: {$m[0]}";
        }
    }

    expect($found)->toBe([])->and($seen['centre'])->toBeGreaterThan(50)->and($seen['me'])->toBeGreaterThan(8)->and($seen['hq'])->toBeGreaterThan(20);
});

it('keeps functions closed until somebody has written their rules for the country', function (): void {
    $centre = openCentre('Rules Clinic', '0821110701');
    Update::query()->updateOrCreate(['key' => 'claims'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    Update::query()->updateOrCreate(['key' => 'finance'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    app()->forgetScopedInstances();
    expect(app(Updates::class)->has('claims', $centre))->toBeTrue();
    $centre->country = 'XT';
    expect(app(Updates::class)->has('claims', $centre))->toBeFalse()->and(app(Updates::class)->has('finance', $centre))->toBeTrue();

    app(CentreContext::class)->run($centre->id, function () use ($centre): void {
        expect(fn () => app(ScriptDesk::class)->sign(new Patient, ['key' => (string) str()->uuid()], $centre, StaffMember::query()->firstOrFail()))->toThrow(Refusal::class, 'rules for prescriptions in Testland');
    });
});

it('lets the country manager write down who has said what, and a check ends when the answer changes', function (): void {
    kitOn();
    hqMember('hq-country-manager', LAND_KEEPER);
    $go = fn (string $method, string $path, array $data = []) => at($this, LAND_KEEPER)->{$method}("/hq/countries{$path}", $data);
    $point = function (string $code, string $key): array {
        app()->forgetScopedInstances();

        return collect(app(CountryKit::class)->page($code)['points'])->firstWhere('key', $key);
    };

    $go('post', '', ['code' => 'ke', 'title' => 'Kenya'])->assertRedirect('/hq/countries/KE');
    $go('get', '/KE')->assertInertia(fn (AssertableInertia $p) => $p->component('hq/Country')->where('page.empty', 26)->where('page.checked', 0)->where('page.built', false)->where('page.cells', []));
    $go('post', '', ['code' => 'KE', 'title' => 'Kenya again'])->assertSessionHas('message.kind', 'stopped');

    // Nobody can check what is not there.
    $empty = $point('KE', 'phone');
    $go('post', '/KE/phone', ['kind' => 'checked', 'mark' => $empty['mark'], 'person' => 'Made-up Person', 'source' => 'A made-up letter', 'on' => now()->toDateString()])->assertSessionHas('message.kind', 'stopped');
    $go('post', '/KE/phone', ['kind' => 'said', 'mark' => $empty['mark'], 'words' => 'An answer for this test', 'source' => 'A made-up page'])->assertSessionHas('message.kind', 'done');
    $said = $point('KE', 'phone');
    expect($said['state'])->toBe('said');
    // The page of somebody else is older than this answer.
    $go('post', '/KE/phone', ['kind' => 'checked', 'mark' => $empty['mark'], 'person' => 'Made-up Person', 'source' => 'A made-up letter', 'on' => now()->toDateString()])->assertSessionHas('message.kind', 'stopped');
    $go('post', '/KE/phone', ['kind' => 'checked', 'mark' => $said['mark']])->assertSessionHasErrors(['person', 'source', 'on']);
    $go('post', '/KE/phone', ['kind' => 'checked', 'mark' => $said['mark'], 'person' => 'Made-up Person', 'source' => 'A made-up letter', 'on' => now()->toDateString()])->assertSessionHas('message.kind', 'done');
    expect($point('KE', 'phone')['state'])->toBe('checked');
    $go('post', '/KE/phone', ['kind' => 'said', 'mark' => $said['mark'], 'words' => 'Another answer', 'source' => 'A made-up page'])->assertSessionHas('message.kind', 'done');
    expect($point('KE', 'phone'))->state->toBe('said')->before->toHaveCount(3);

    // What stands in the program changes only with the program.
    $tax = $point('ZA', 'tax');
    expect($tax)->words->toBe('15% from 2018-04-01')->state->toBe('said');
    $go('post', '/ZA/tax', ['kind' => 'said', 'mark' => $tax['mark'], 'words' => '16%', 'source' => 'Nowhere'])->assertSessionHas('message.kind', 'stopped');
    $go('post', '/ZA/tax', ['kind' => 'doubt', 'mark' => $tax['mark'], 'words' => 'Look again', 'person' => 'Made-up Accountant', 'source' => 'A made-up letter', 'on' => now()->toDateString()])->assertSessionHas('message.kind', 'done');
    expect($point('ZA', 'tax')['state'])->toBe('doubt');
    $go('get', '/ZA/questions/accountant')->assertInertia(fn (AssertableInertia $p) => $p->component('hq/CountryPaper')->has('page.points', 3)->where('page.points.1.state', 'doubt'));
    $go('get', '')->assertInertia(fn (AssertableInertia $p) => $p->component('hq/Countries')->has('page.rows', 3)->where('page.all', 26));
    $go('get', '/QQ')->assertNotFound();

    expect(fn () => DB::transaction(fn () => CountryLine::query()->update(['words' => 'x'])))->toThrow(Exception::class, 'permission denied');
});

it('is for the country manager and the super admin only, and not there before the update is on', function (): void {
    hqMember('hq-country-manager', LAND_KEEPER);
    hqMember('hq-support', LAND_HQ);
    Update::query()->where('key', CountryKit::UPDATE)->delete();
    app()->forgetScopedInstances();
    at($this, LAND_KEEPER)->get('/hq/countries')->assertNotFound();
    kitOn();
    at($this, LAND_KEEPER)->get('/hq/countries')->assertOk();
    at($this, LAND_HQ)->get('/hq/countries')->assertForbidden();
    at($this, LAND_HQ)->post('/hq/countries/ZA/tax', [])->assertForbidden();
    expect(HqAbility::KeepCountries->allowed('hq-finance'))->toBeFalse();
});

it('shows in which country each cell stands, and hears cells with the program before this one', function (): void {
    kitOn();
    $report = ['version' => '2027.8', 'test' => false, 'ok' => true, 'alarms' => 0, 'used' => 4, 'room' => 1000, 'print' => str_repeat('a', 12)];
    Cell::create(['name' => 'za-9', 'title' => 'Second', 'address' => 'https://two.example', 'secret' => str_repeat('b', 64), 'report' => [...$report, 'country' => 'ZA', 'place' => 'A made-up town'], 'seen_at' => now()]);
    Cell::create(['name' => 'za-8', 'title' => 'Old', 'address' => 'https://old.example', 'secret' => str_repeat('c', 64), 'report' => $report, 'seen_at' => now()]);
    config(['platform.data_place' => 'Here for a test']);
    $cells = app(CountryKit::class)->page('ZA')['cells'];
    expect(array_column($cells, 'place'))->toBe(['Here for a test', 'A made-up town']);
});

it('never opens a centre of a made-up country on the live system', function (): void {
    testland();
    app()->detectEnvironment(fn (): string => 'production');
    expect(array_keys(app(CountryKit::class)->names()))->not->toContain('XT');
    app()->detectEnvironment(fn (): string => 'testing');
});

it('has no fixed place of South Africa in the program any more', function (): void {
    $found = [];
    $root = base_path('../..');

    foreach (['apps/web/app', 'apps/web/resources/js', 'apps/web/routes', 'apps/patient/app', 'apps/care/app', 'apps/delivery/app', 'packages/mobile/src', 'packages/api/src', 'packages/domain/src'] as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", FilesystemIterator::SKIP_DOTS)) as $file) {
            // Tests, and the first clickable screens with made-up people.
            if (preg_match('~\.(php|tsx?)$~', $file->getPathname()) !== 1 || preg_match('~\.test\.ts|/visit/|domain/src/place\.ts|/pages/(Owner|Doctor|Patient|Reception|Nurse|Kit)\.tsx$~', $file->getPathname()) === 1) {
                continue;
            }

            foreach (['Africa/Johannesburg', "'en-ZA'", '10177', '082 123 4567', "'ZAR'", 'HPCSA {', 'SAHPRA'] as $word) {
                str_contains((string) file_get_contents($file->getPathname()), $word) && $found[] = str_replace($root, '', $file->getPathname()).": {$word}";
            }
        }
    }

    expect($found)->toBe([]);
});

it('fills the demo of the page once', function (): void {
    config(['platform.demo' => true]);
    $this->artisan('demo:countries')->assertSuccessful();
    $lines = CountryLine::query()->count();
    $this->artisan('demo:countries')->assertSuccessful();
    app()->forgetScopedInstances();
    $file = app(CountryKit::class)->page('ZA');
    expect(CountryLine::query()->count())->toBe($lines)->and($file['checked'])->toBe(8)->and($file['doubt'])->toBe(1);
});
