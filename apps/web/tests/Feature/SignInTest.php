<?php

declare(strict_types=1);

use App\Identity\Account;
use App\Identity\CodeSender;
use App\Identity\OnScreenCodeSender;
use App\Identity\Phone;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

function askCode(string $phone = '082 123 4567'): string
{
    test()->post('/sign-in', ['phone' => $phone])->assertRedirect('/sign-in');

    return (string) session('test_code');
}

it('signs a new patient in with a code', function (): void {
    $code = askCode();
    $this->get('/sign-in')->assertInertia(fn (AssertableInertia $p) => $p->component('SignIn')->where('sentTo', '+27 ** *** 4567'));
    $this->post('/sign-in/code', ['code' => $code])->assertRedirect('/start');
    $this->get('/start')->assertRedirect('/me');
    $this->get('/me')->assertInertia(fn (AssertableInertia $p) => $p->component('Me')->has('people', 0));
});

it('keeps one account for one number', function (): void {
    $this->post('/sign-in/code', ['code' => askCode('0821234567')]);
    $this->post('/sign-out');
    $this->post('/sign-in/code', ['code' => askCode('+27 82 123 4567')]);

    expect(Account::query()->count())->toBe(1);
});

it('refuses a wrong code and stops after five tries, even with the right code', function (): void {
    $code = askCode();
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $_) {
        $this->post('/sign-in/code', ['code' => $wrong])->assertSessionHas('message.kind', 'stopped');
    }

    $this->post('/sign-in/code', ['code' => $code])->assertSessionHas('message.kind', 'stopped');
    $this->assertGuest();
});

it('refuses an old code and a used code', function (): void {
    $code = askCode();
    $this->travel(11)->minutes();
    $this->post('/sign-in/code', ['code' => $code]);
    $this->assertGuest();

    $this->post('/sign-in/code', ['code' => $fresh = askCode()]);
    $this->assertAuthenticated();
    $this->post('/sign-out');
    $this->withSession(['sign_in_phone' => '+27821234567'])->post('/sign-in/code', ['code' => $fresh]);
    $this->assertGuest();
});

it('ends the old code when a new one is asked', function (): void {
    $old = askCode();
    $new = askCode();
    $this->post('/sign-in/code', ['code' => $old === $new ? '999999' : $old]);
    $this->assertGuest();
});

it('sends at most five codes per hour to one number', function (): void {
    foreach (range(1, 5) as $_) {
        askCode();
    }

    $this->post('/sign-in', ['phone' => '0821234567'])->assertSessionHas('message.kind', 'stopped');
});

it('never stores the number or the code in the clear', function (): void {
    $code = askCode();
    $this->post('/sign-in/code', ['code' => $code]);
    $rows = json_encode([DB::table('accounts')->get(), DB::table('sign_in_codes')->get()]);

    expect($rows)->not->toContain('821234567')->not->toContain($code);
});

it('gives no code on the screen in production or without the test setting', function (): void {
    config(['platform.demo' => false]);
    expect(fn () => (new OnScreenCodeSender)->send(Phone::from('0821234567'), '123456'))->toThrow(LogicException::class);

    config(['platform.demo' => true]);
    app()->detectEnvironment(fn () => 'production');
    expect(fn () => app(CodeSender::class)->send(Phone::from('0821234567'), '123456'))->toThrow(LogicException::class);
});

it('asks for a number that can exist', function (): void {
    $this->post('/sign-in', ['phone' => '12'])->assertSessionHasErrors('phone');
});

it('signs in somebody who was invited before their first visit', function (): void {
    openCentre('Sunrise', '0821234567');
    $this->post('/sign-in/code', ['code' => askCode()])->assertRedirect('/start');
    $this->get('/start')->assertInertia(fn (AssertableInertia $p) => $p->component('Places')->has('centres', 1));
});
