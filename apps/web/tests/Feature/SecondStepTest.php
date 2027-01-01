<?php

declare(strict_types=1);

use App\Identity\Account;
use App\Identity\Phone;
use Inertia\Testing\AssertableInertia;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    $this->centre = openCentre('Sunrise', '0821111111');
    $this->account = Account::forPhone(Phone::from('0821111111'));
    $this->actingAs($this->account);
});

function appCode(Account $account): string
{
    return app(Google2FA::class)->getCurrentOtp((string) $account->refresh()->authenticator_secret);
}

it('keeps staff out of a centre until the second step is done', function (): void {
    $this->post("/start/centres/{$this->centre->id}")->assertRedirect('/second-step');
    $this->get('/centre')->assertRedirect('/second-step');
    $this->get('/hq')->assertRedirect('/second-step');
});

it('sets up the app, shows recovery codes once, and accepts each code once', function (): void {
    $this->get('/second-step?way=setup')->assertInertia(fn (AssertableInertia $p) => $p->component('SecondStep')->has('setup.secret')->has('setup.picture'));
    $code = appCode($this->account);
    $this->post('/second-step/set-up', ['code' => $code])->assertSessionHas('recovery_codes', fn (array $codes): bool => count($codes) === 8);
    $recovery = session('recovery_codes');

    // The secret is never shown again.
    $this->get('/second-step?way=setup')->assertInertia(fn (AssertableInertia $p) => $p->where('setup', null));
    $this->flushSession()->actingAs($this->account->refresh());

    // The same code a second time, for example read over a shoulder.
    $this->post('/second-step', ['code' => $code])->assertSessionHas('message.kind', 'stopped')->assertSessionMissing('second_step_at');

    $this->withSession(['proofs' => ['code' => now()->getTimestamp()]])->post('/second-step', ['code' => $recovery[0]])->assertRedirect('/start')->assertSessionHas('second_step_at');
    $this->flushSession()->actingAs($this->account);
    $this->post('/second-step', ['code' => $recovery[0]])->assertSessionHas('message.kind', 'stopped');
});

it('stops guessing after five wrong codes', function (): void {
    $this->get('/second-step?way=setup');

    foreach (range(1, 5) as $_) {
        $this->post('/second-step/set-up', ['code' => 'wrong']);
    }

    $this->post('/second-step/set-up', ['code' => appCode($this->account)])->assertSessionMissing('recovery_codes');
});

it('asks again after 30 quiet minutes', function (): void {
    at($this, '0821111111', $this->centre)->get('/centre')->assertOk();
    $this->travel(31)->minutes();
    $this->get('/centre')->assertRedirect('/second-step');
});
