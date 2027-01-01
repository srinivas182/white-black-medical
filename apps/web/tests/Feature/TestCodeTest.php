<?php

declare(strict_types=1);

use App\Demo\DemoPeople;
use App\Identity\Account;
use App\Identity\Phone;
use App\Identity\SecondStep;
use App\Identity\TestCode;
use App\Refusal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    config(['platform.demo' => true, 'platform.test_code' => '482915', 'platform.robot_code' => '739164']);
    $this->ask = function (string $phone, string $code) {
        $this->post('/sign-in', ['phone' => $phone])->assertRedirect('/sign-in');

        return $this->post('/sign-in/code', ['code' => $code]);
    };
});

it('shows no code, and lets the team in with its own one', function (): void {
    $this->post('/sign-in', ['phone' => '0821234567']);
    expect(session('test_code'))->toBeNull();
    $this->postJson('/api/v1/sign-in', ['phone' => '0821234567'])->assertJsonPath('testCode', null)->assertDontSee('482915');
    $this->get('/sign-in')->assertDontSee('482915')->assertSee('"team":true', false);
    ($this->ask)('0821234567', '111111')->assertSessionHas('message.kind', 'stopped');
    ($this->ask)('0821234567', '482915')->assertRedirect('/start');
});

it('keeps the accounts of the robot and those of the team apart', function (): void {
    ($this->ask)('0825559001', '482915')->assertSessionHas('message.kind', 'stopped');
    ($this->ask)('0821234567', '739164')->assertSessionHas('message.kind', 'stopped');
    ($this->ask)('0825559001', '739164')->assertRedirect('/start');
});

it('opens the second step with the same code, and an app still works', function (): void {
    $account = Account::forPhone(Phone::from('0821234567'));
    $step = app(SecondStep::class);
    $step->prepare($account);
    expect($step->confirm($account, '482915'))->toHaveCount(8)->and($step->check($account->refresh(), '482915'))->toBeTrue()->and($step->check($account, '482915'))->toBeTrue()->and($step->check($account, '739164'))->toBeFalse();
});

it('never works on the live system', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    expect(app(TestCode::class)->for(Phone::from('0821234567')))->toBeNull()->and(app(TestCode::class)->isOn())->toBeFalse();
    app()->detectEnvironment(fn (): string => 'testing');
    config(['platform.demo' => false]);
    expect(app(TestCode::class)->for(Phone::from('0821234567')))->toBeNull();
});

it('takes only six numbers as a code', function (string $code): void {
    config(['platform.test_code' => $code]);
    expect(app(TestCode::class)->isOn())->toBeFalse()->and(app(TestCode::class)->for(Phone::from('0821234567')))->toBeNull();
})->with(['', '12345', 'abcdef', '1234567']);

it('stops somebody who tries many numbers', function (): void {
    foreach (range(1, 15) as $i) {
        ($this->ask)('08212300'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), '000000');
    }

    ($this->ask)('0821234567', '482915')->assertSessionHas('message.kind', 'stopped');
    expect(fn () => app(TestCode::class)->guard())->toThrow(Refusal::class);
    RateLimiter::clear('test-code:127.0.0.1');
    ($this->ask)('0821234567', '482915')->assertRedirect('/start');
});

it('asks the team for its password after the code, on the website and in the apps', function (): void {
    config(['platform.test_password' => hash('sha256', 'Made$up#1')]);
    ($this->ask)('0821234567', '482915')->assertRedirect('/sign-in');
    $this->assertGuest();
    $this->get('/sign-in')->assertSee('"step":"password"', false);
    $this->post('/sign-in/password', ['password' => 'made$up#1'])->assertSessionHas('message.kind', 'stopped');
    $this->assertGuest();
    $this->post('/sign-in/password', ['password' => 'Made$up#1'])->assertRedirect('/start');
    $this->assertAuthenticated();

    $this->postJson('/api/v1/sign-in', ['phone' => '0821234567'])->assertJsonPath('needsPassword', true);
    $this->postJson('/api/v1/sign-in/code', ['phone' => '0821234567', 'code' => '482915', 'device' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->postJson('/api/v1/sign-in/code', ['phone' => '0821234567', 'code' => '482915', 'device' => 'x', 'password' => 'Made$up#1'])->assertOk();
});

it('lets nobody in with the password alone, and not long after the code', function (): void {
    config(['platform.test_password' => hash('sha256', 'Made$up#1')]);
    $this->post('/sign-in/password', ['password' => 'Made$up#1'])->assertRedirect('/sign-in');
    $this->assertGuest();
    ($this->ask)('0821234567', '482915');
    $this->travel(11)->minutes();
    $this->post('/sign-in/password', ['password' => 'Made$up#1'])->assertRedirect('/sign-in');
    $this->assertGuest();
});

it('asks the robot for no password', function (): void {
    config(['platform.test_password' => hash('sha256', 'Made$up#1')]);
    ($this->ask)('0825559001', '739164')->assertRedirect('/start');
});

it('asks nobody on a test system for an app, and always on the live one', function (): void {
    hqMember(phone: '0821234567');
    ($this->ask)('0821234567', '482915')->assertRedirect('/start');
    $this->get('/hq')->assertOk();
    // After a quiet time one field asks for the same code.
    $this->travel(31)->minutes();
    $this->get('/hq')->assertRedirect('/second-step');
    $this->get('/second-step')->assertSee('"way":"test"', false);
    $this->post('/second-step', ['code' => '482915'])->assertRedirect('/hq');
    $this->get('/hq')->assertOk();

    config(['platform.demo' => false]);
    $this->flushSession();
    $this->actingAs(Account::forPhone(Phone::from('0821234567')))->get('/hq')->assertRedirect('/second-step');
    $this->post('/second-step', ['code' => '482915'])->assertSessionHas('message.kind', 'stopped');
});

it('gives the made-up people a fresh place, and nobody else may ask for one', function (): void {
    app(DemoPeople::class)->fill(true);
    config(['platform.test_code' => '482915']);
    ($this->ask)('0825559040', '739164');
    $this->post('/start/round', ['place' => 'hospital'])->assertSessionHas('message.title', 'Hillside Hospital Robot, round 2 is ready');
    $this->get('/start')->assertSee('round 2', false);
    expect(DB::table('workplaces')->where('account_id', Account::forPhone(Phone::from('0825559043'))->id)->count())->toBe(1);
    $this->post('/start/round', ['place' => 'shop'])->assertSessionHas('message.title', 'Ubuntu Medical Supplies Robot, round 2 is ready');
    app(DemoPeople::class)->fill(true);
    expect(DB::table('centres')->where('name', 'Hillside Hospital Robot')->count())->toBe(1);
    $this->post('/sign-out');
    app('auth')->forgetGuards();
    ($this->ask)('0821234567', '482915');
    $this->post('/start/round', ['place' => 'hospital'])->assertNotFound();
});
