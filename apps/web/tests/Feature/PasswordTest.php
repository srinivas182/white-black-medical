<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Passwords;
use App\Identity\Phone;
use App\Identity\SecondStep;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

const GOOD = 'green kettle nine rivers';

function nurseAt(Centre $centre): StaffMember
{
    return app(CentreContext::class)->run($centre->id, fn (): StaffMember => app(Team::class)->invite(Phone::from('0822222222'), 'Lerato Nkosi', ['nurse'], StaffMember::query()->firstOrFail()));
}

beforeEach(function (): void {
    $this->make = function (string $phone, string $password = GOOD): Account {
        $account = Account::forPhone(Phone::from($phone));
        app(Passwords::class)->choose($account, $password);

        return $account;
    };
    $this->start = fn (string $phone) => $this->post('/sign-in', ['phone' => $phone, 'way' => 'password'])->assertRedirect('/sign-in')->assertSessionMissing('test_code');
    $this->type = fn (string $password) => $this->post('/sign-in/password', ['password' => $password]);
    $this->out = function (): void {
        $this->post('/sign-out');
        $this->flushSession();
        app('auth')->forgetGuards();
    };
    $this->withApp = function (Account $account): string {
        $step = app(SecondStep::class);
        $step->prepare($account);
        $codes = $step->confirm($account->refresh(), app(Google2FA::class)->getCurrentOtp((string) $account->refresh()->authenticator_secret));

        return $codes[0];
    };
});

it('asks for the password, then for a code, and on an own device only for the password', function (): void {
    ($this->make)('0821234567');
    ($this->start)('0821234567');
    ($this->type)(GOOD)->assertRedirect('/sign-in')->assertSessionHas('test_code');
    $this->assertGuest();
    $answer = $this->post('/sign-in/code', ['code' => session('test_code'), 'own' => true])->assertRedirect('/start');
    $this->assertAuthenticated();
    $key = $answer->getCookie('own_device')?->getValue();
    expect($key)->toMatch('/^[a-f0-9]{64}$/')->and(DB::table('own_devices')->value('key_hash'))->not->toBe($key);

    ($this->out)();
    ($this->start)('0821234567');
    $this->withCookie('own_device', $key);
    ($this->type)(GOOD)->assertRedirect('/start');
    $this->assertAuthenticated();

    // Another person on the same device shows two things.
    ($this->out)();
    ($this->make)('0827654321');
    ($this->start)('0827654321');
    ($this->type)(GOOD)->assertRedirect('/sign-in');
    $this->assertGuest();
});

it('remembers the device of somebody who works for 30 days only', function (): void {
    openCentre('Sunrise', '0821111111');
    ($this->make)('0821111111');
    ($this->start)('0821111111');
    ($this->type)(GOOD);
    $key = $this->post('/sign-in/code', ['code' => session('test_code'), 'own' => true])->getCookie('own_device')?->getValue();
    ($this->out)();
    $this->travel(31)->days();
    ($this->start)('0821111111');
    $this->withCookie('own_device', $key);
    ($this->type)(GOOD)->assertRedirect('/sign-in');
    $this->assertGuest();
});

it('says the same for a wrong password, an unknown number and somebody without a password', function (): void {
    ($this->make)('0821234567');
    Account::forPhone(Phone::from('0822222222'));
    $before = Account::query()->count();
    $words = array_map(function (string $phone): mixed {
        ($this->start)($phone);
        ($this->type)('not the right one')->assertSessionHas('message.kind', 'stopped');

        return session('message');
    }, ['0821234567', '0822222222', '0823333333']);
    expect($words[1])->toBe($words[0])->and($words[2])->toBe($words[0])->and(Account::query()->count())->toBe($before);
    $this->assertGuest();
});

it('stops guessing after five wrong passwords, and a code still opens', function (): void {
    ($this->make)('0821234567');
    ($this->start)('0821234567');
    foreach (range(1, 5) as $i) {
        ($this->type)("wrong {$i}");
    }
    ($this->type)(GOOD)->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'Too many'));
    $this->assertGuest();
    $this->post('/sign-in/send-code')->assertSessionHas('test_code');
    $this->post('/sign-in/code', ['code' => session('test_code')])->assertRedirect('/start');
    $this->assertAuthenticated();
});

it('takes no password that others guess', function (string $bad): void {
    config(['platform.test_password' => hash('sha256', 'Made$up#1 for all')]);
    expect(fn () => app(Passwords::class)->choose(Account::forPhone(Phone::from('0821234567')), $bad))->toThrow(Refusal::class);
})->with(['short one' => 'abc123', 'known' => 'Password2027', 'one letter' => 'aaaaaaaaaaaa', 'the phone number' => 'my0821234567', 'of the test system' => 'Made$up#1 for all']);

it('keeps staff out of work with a code alone, and lets them in with a password too', function (): void {
    $centre = openCentre('Sunrise', '0821111111');
    nurseAt($centre);
    $this->post('/sign-in', ['phone' => '0822222222']);
    $this->post('/sign-in/code', ['code' => session('test_code')])->assertRedirect('/start');
    $this->post("/start/centres/{$centre->id}")->assertRedirect('/second-step');
    $this->get('/second-step')->assertSee('"way":"choose"', false);
    $this->post('/second-step/choose', ['password' => GOOD])->assertRedirect();
    $this->post("/start/centres/{$centre->id}")->assertRedirect('/centre');
    $this->get('/centre')->assertOk();

    // The next time somebody has only the phone. That is not enough, and it cannot change the password either.
    ($this->out)();
    $this->post('/sign-in', ['phone' => '0822222222']);
    $this->post('/sign-in/code', ['code' => session('test_code')]);
    $this->post("/start/centres/{$centre->id}")->assertRedirect('/second-step');
    $this->post('/second-step/choose', ['password' => 'the thief was here'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/second-step/set-up', ['code' => '123456'])->assertSessionHas('message.kind', 'stopped');
    $this->put('/my-sign-in/password', ['password' => 'the thief was here'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/my-sign-in/keys', ['answer' => '{}'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/second-step/password', ['password' => GOOD])->assertRedirect();
    $this->post("/start/centres/{$centre->id}")->assertRedirect('/centre');
});

it('lets the owner of the centre help somebody who forgot the password', function (): void {
    $centre = openCentre('Sunrise', '0821111111');
    $nurse = nurseAt($centre);
    ($this->make)('0822222222', 'forgotten words of mine');
    app(CentreContext::class)->run($centre->id, fn () => $nurse->update(['status' => 'active']));
    at($this, '0821111111', $centre)->post("/centre/team/{$nurse->id}/new-password")->assertSessionHas('message.kind', 'done');
    ($this->out)();
    $this->post('/sign-in', ['phone' => '0822222222']);
    $this->post('/sign-in/code', ['code' => session('test_code')]);
    $this->post('/second-step/choose', ['password' => GOOD])->assertRedirect();
    $this->post("/start/centres/{$centre->id}")->assertRedirect('/centre');
    expect(app(Passwords::class)->isReleased(Account::forPhone(Phone::from('0822222222'))))->toBeFalse();
});

it('gives no help for owners, for HQ and for people who work elsewhere too', function (): void {
    $centre = openCentre('Sunrise', '0821111111');
    $nurse = nurseAt($centre);
    nurseAt(openCentre('Moon', '0823333333'));
    at($this, '0821111111', $centre)->post("/centre/team/{$nurse->id}/new-password")->assertSessionHas('message.kind', 'stopped');
    expect(app(Passwords::class)->isReleased(Account::forPhone(Phone::from('0822222222'))))->toBeFalse();
});

it('asks HQ and owners for the app, a password and a code are not enough', function (): void {
    hqMember(phone: '0821234567');
    $centre = openCentre('Sunrise', '0821111111');
    foreach (['0821234567' => '/hq', '0821111111' => '/centre'] as $phone => $page) {
        $account = ($this->make)((string) $phone);
        ($this->start)((string) $phone);
        ($this->type)(GOOD);
        $this->post('/sign-in/code', ['code' => session('test_code')])->assertRedirect('/start');
        $page === '/centre' && $this->post("/start/centres/{$centre->id}")->assertRedirect();
        $this->get($page)->assertRedirect('/second-step');
        $this->get('/second-step')->assertSee('"way":"setup"', false);
        $this->post('/second-step/password', ['password' => GOOD]);
        $this->get($page)->assertRedirect('/second-step');
        $code = app(Google2FA::class)->getCurrentOtp((string) $account->refresh()->authenticator_secret);
        $this->post('/second-step/set-up', ['code' => $code])->assertSessionHas('recovery_codes');
        $this->get($page)->assertOk();
        ($this->out)();
    }
});

it('takes the app after the password, and then nobody needs a code by message', function (): void {
    hqMember(phone: '0821234567');
    $recovery = ($this->withApp)(($this->make)('0821234567'));
    ($this->start)('0821234567');
    ($this->type)(GOOD)->assertSessionMissing('test_code');
    $this->get('/sign-in')->assertSee('"step":"app"', false);
    $this->post('/sign-in/app', ['code' => '000000'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/sign-in/app', ['code' => $recovery])->assertRedirect('/start');
    $this->get('/hq')->assertOk();
});

it('never skips the password with the app alone', function (): void {
    $recovery = ($this->withApp)(($this->make)('0821234567'));
    ($this->start)('0821234567');
    $this->post('/sign-in/app', ['code' => $recovery])->assertRedirect('/sign-in');
    $this->assertGuest();
});

it('changes the password only after a fresh proof, and throws everybody else out', function (): void {
    $account = ($this->make)('0821234567');
    $this->actingAs($account)->withSession(['signed_in_at' => now()->getTimestamp(), 'session_round' => $account->session_round]);
    $this->put('/my-sign-in/password', ['password' => 'seven tall grey stones'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/my-sign-in/sure', ['password' => 'wrong'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/my-sign-in/sure', ['password' => GOOD])->assertRedirect('/my-sign-in');
    $this->put('/my-sign-in/password', ['password' => 'seven tall grey stones'])->assertSessionHas('message.kind', 'done');
    expect($account->refresh()->session_round)->toBeGreaterThan(0)->and(app(Passwords::class)->fits($account, 'seven tall grey stones', 'x'))->toBeTrue()->and(app(Passwords::class)->fits($account, GOOD, 'x'))->toBeFalse();
    $this->get('/my-sign-in')->assertOk();
    $this->travel(11)->minutes();
    $this->put('/my-sign-in/password', ['password' => 'eight tall grey stones'])->assertSessionHas('message.kind', 'stopped');
});

it('uses the same way with an email, and the password of the test system', function (): void {
    config(['platform.demo' => true, 'platform.test_code' => '482915', 'platform.robot_code' => '739164', 'platform.test_password' => hash('sha256', 'Made$up#1')]);
    hqMember(phone: '0821234567');
    ($this->start)('0821234567');
    ($this->type)('Made$up#1')->assertRedirect('/sign-in')->assertSessionMissing('test_code');
    $this->assertGuest();
    $this->post('/sign-in/code', ['code' => '482915'])->assertRedirect('/start');
    $this->get('/hq')->assertOk();
});

it('connects no app on a phone for somebody who knows only the code', function (): void {
    $centre = openCentre('Sunrise', '0821111111');
    nurseAt($centre);
    ($this->make)('0822222222');
    $code = $this->postJson('/api/v1/sign-in', ['phone' => '0822222222'])->json('testCode');
    $token = $this->postJson('/api/v1/sign-in/code', ['phone' => '0822222222', 'code' => $code, 'device' => 'x'])->assertOk()->json('token');
    $secret = $this->withToken($token)->getJson('/api/v1/second-step')->assertJsonPath('needsPassword', true)->json('setup.secret');
    $now = app(Google2FA::class)->getCurrentOtp($secret);
    $this->postJson('/api/v1/second-step/set-up', ['code' => $now])->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->postJson('/api/v1/second-step/set-up', ['code' => $now, 'password' => 'not this one'])->assertConflict();
    $this->postJson('/api/v1/second-step/set-up', ['code' => $now, 'password' => GOOD])->assertOk()->assertJsonCount(8, 'recoveryCodes');
});
