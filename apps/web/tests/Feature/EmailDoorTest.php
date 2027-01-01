<?php

declare(strict_types=1);

use App\Identity\Account;
use App\Identity\Email;
use App\Identity\EmailDoor;
use App\Identity\Phone;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config(['platform.demo' => true]);
    $this->me = Account::forPhone(Phone::from('0821234567'));
    $this->add = function (Account $who, string $email): void {
        $this->actingAs($who)->withSession(['signed_in_at' => now()->getTimestamp(), 'session_round' => 1])->post('/email', ['email' => $email])->assertRedirect('/email');
        $this->post('/email/code', ['code' => (string) session('test_code')]);
    };
    $this->out = function (): void {
        $this->post('/sign-out');
        $this->app['auth']->forgetGuards();
    };
});

it('signs in with an email that its owner confirmed, in any way of writing', function (): void {
    ($this->add)($this->me, 'Nomsa@Example.com');
    $this->get('/email')->assertInertia(fn (AssertableInertia $p) => $p->component('MyEmail')->where('now', 'n***@example.com'));
    expect(DB::table('account_emails')->value('email'))->not->toContain('example');
    ($this->out)();
    $this->post('/sign-in', ['email' => ' nomsa@example.COM ']);
    $this->post('/sign-in/code', ['code' => (string) session('test_code')])->assertRedirect('/start');
    $this->assertAuthenticatedAs($this->me);
});

it('says the same for an address that nobody has', function (): void {
    $this->post('/sign-in', ['email' => 'nobody@example.com'])->assertRedirect('/sign-in');
    expect(session('test_code'))->toBeNull();
    $this->get('/sign-in')->assertInertia(fn (AssertableInertia $p) => $p->where('sentTo', 'n***@example.com')->where('email', true));
    $this->post('/sign-in/code', ['code' => '123456'])->assertSessionHas('message.kind', 'stopped');
    $this->assertGuest();
    $this->post('/sign-in', ['email' => 'no address'])->assertSessionHasErrors('email');
});

it('saves nothing without the right code, and no address twice', function (): void {
    $this->actingAs($this->me)->withSession(['signed_in_at' => now()->getTimestamp(), 'session_round' => 1])->post('/email', ['email' => 'a@example.com']);
    $code = (string) session('test_code');
    $this->post('/email/code', ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHas('message.kind', 'stopped');
    expect(DB::table('account_emails')->count())->toBe(0);
    $this->post('/email/code', ['code' => $code])->assertSessionHas('message.kind', 'done');

    $other = Account::forPhone(Phone::from('0829999999'));
    ($this->add)($other, 'a@example.com');
    expect(app(EmailDoor::class)->account(Email::from('a@example.com'))?->id)->toBe($this->me->id);
});

it('takes the email out again', function (): void {
    ($this->add)($this->me, 'a@example.com');
    $this->delete('/email')->assertSessionHas('message.kind', 'done');
    expect(app(EmailDoor::class)->account(Email::from('a@example.com')))->toBeNull();
});

it('uses the code of the team on a test system, and shows none', function (): void {
    config(['platform.test_code' => '482915', 'platform.robot_code' => '739164']);
    $this->actingAs($this->me)->withSession(['signed_in_at' => now()->getTimestamp(), 'session_round' => 1])->post('/email', ['email' => 'a@example.com']);
    expect(session('test_code'))->toBeNull();
    $this->post('/email/code', ['code' => '482915'])->assertSessionHas('message.kind', 'done');
    ($this->out)();
    $this->post('/sign-in', ['email' => 'a@example.com']);
    $this->post('/sign-in/code', ['code' => '482915'])->assertRedirect('/start');
});
