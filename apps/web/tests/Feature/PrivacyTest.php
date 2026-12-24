<?php

declare(strict_types=1);

use App\Identity\Account;
use App\Identity\Person;
use App\Identity\Phone;
use App\Privacy\Consent;
use App\Privacy\ConsentBook;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

const FAMILY = '0821111111';

function person(string $name, string $born, string $relation, string $phone = FAMILY): Person
{
    return Account::forPhone(Phone::from($phone))->people()->create(['first_name' => $name, 'last_name' => 'Khumalo', 'birth_date' => $born, 'relation' => $relation]);
}

function say(Person $person, bool $yes, string $purpose = 'news', array $more = []): TestResponse
{
    return at(test()->target ?? test(), FAMILY)->post('/me/privacy/answers', ['person' => $person->id, 'purpose' => $purpose, 'answer' => $yes, ...$more]);
}

function allowed(Person $person, string $purpose = 'news'): bool
{
    return app(ConsentBook::class)->allows($person, $purpose);
}

it('means no until somebody says yes, and keeps every answer', function (): void {
    $me = person('Lerato', '1992-03-14', 'self');
    expect(allowed($me))->toBeFalse();
    say($me, true)->assertSessionHas('message.kind', 'done');
    expect(allowed($me))->toBeTrue()->and(allowed($me, 'reports'))->toBeFalse();
    say($me, false);
    expect(allowed($me))->toBeFalse()->and(Consent::query()->count())->toBe(2);

    at($this, FAMILY)->get('/me/privacy')->assertInertia(fn (AssertableInertia $p) => $p->component('MyPrivacy')
        ->where('people.0.answers.news', 'no')->where('people.0.answers.reports', 'open')->has('questions', 4)->where('history.0.text', 'You said no to "News and offers" for Lerato'));
});

it('asks again when the words change', function (): void {
    $me = person('Lerato', '1992-03-14', 'self');
    Consent::create(['person_id' => $me->id, 'account_id' => $me->account_id, 'purpose' => 'news', 'answer' => true, 'text_version' => 'old', 'asked_person' => false, 'was_adult' => true, 'channel' => 'website']);
    expect(allowed($me))->toBeFalse();
});

it('asks again when a child becomes an adult', function (): void {
    $amo = person('Amo', now()->subYears(17)->toDateString(), 'child');
    say($amo, true);
    expect(allowed($amo))->toBeTrue();
    $this->travel(1)->years();
    expect(allowed($amo))->toBeFalse();
});

it('needs another adult to be asked before a yes, never before a no', function (): void {
    $mother = person('Grace', '1958-01-01', 'parent');
    say($mother, true)->assertSessionHas('message.kind', 'stopped');
    say($mother, false)->assertSessionHas('message.kind', 'done');
    say($mother, true, more: ['asked' => true])->assertSessionHas('message.kind', 'done');
    expect(allowed($mother))->toBeTrue();
});

it('never answers for a person of another number', function (): void {
    $stranger = person('Johan', '1970-01-01', 'self', '0822222222');
    say($stranger, true)->assertNotFound();
    at($this, FAMILY)->put("/me/people/{$stranger->id}", ['first_name' => 'X', 'last_name' => 'Y', 'birth_date' => '1970-01-01', 'relation' => 'child'])->assertNotFound();
});

it('refuses to change or delete an answer in the database', function (string $statement): void {
    DB::statement($statement);
})->with(['update consents set answer = true', 'delete from consents', 'delete from account_events'])->throws(QueryException::class, 'permission denied');

it('corrects a person, but not into a double', function (): void {
    $amo = person('Amo', '2020-05-02', 'child');
    person('Lerato', '1992-03-14', 'self');
    $data = ['first_name' => 'Amogelang', 'last_name' => 'Khumalo', 'birth_date' => '2020-05-03', 'relation' => 'child'];
    at($this, FAMILY)->put("/me/people/{$amo->id}", $data)->assertSessionHas('message.kind', 'done');
    expect($amo->refresh()->first_name)->toBe('Amogelang');
    at($this, FAMILY)->put("/me/people/{$amo->id}", [...$data, 'relation' => 'self'])->assertSessionHas('message.kind', 'stopped');
});

it('downloads everything after a fresh sign-in only', function (): void {
    $me = person('Lerato', '1992-03-14', 'self');
    person('Johan', '1970-01-01', 'self', '0822222222');
    say($me, true);
    at($this, FAMILY)->get('/me/privacy/my-data.json')->assertSessionHas('message.kind', 'stopped');

    $fresh = fn (string $kind) => at($this, FAMILY)->withSession(['signed_in_at' => now()->getTimestamp()])->get("/me/privacy/my-data.{$kind}");
    $fresh('json')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="my-data.json"')->assertJsonPath('phone', '+27821111111')->assertJsonPath('people.0.name', 'Lerato Khumalo')->assertJsonPath('answers.0.answer', 'yes')->assertDontSee('Johan');
    $fresh('html')->assertOk()->assertSee('Lerato Khumalo')->assertDontSee('Johan');

    foreach (range(1, 3) as $_) {
        $fresh('json')->assertOk();
    }

    $fresh('json')->assertSessionHas('message.kind', 'stopped');
});

it('writes names safely into the file to read', function (): void {
    person('<script>alert(1)</script>', '1992-03-14', 'self');
    at($this, FAMILY)->withSession(['signed_in_at' => now()->getTimestamp()])->get('/me/privacy/my-data.html')->assertDontSee('<script>', false);
});

it('signs out everywhere else, phones and browsers', function (): void {
    $account = Account::forPhone(Phone::from(FAMILY));
    $account->createToken('Lost phone', ['app'], now()->addDay());
    $first = at($this, FAMILY)->withSession(['session_round' => 1]);
    $first->post('/me/privacy/sign-out-everywhere')->assertSessionHas('session_round', 2);
    expect($account->tokens()->count())->toBe(0);
    $first->get('/me')->assertOk();

    at($this, FAMILY)->withSession(['session_round' => 1])->get('/me')->assertRedirect('/sign-in');
});

it('ends one phone, only an own one', function (): void {
    $mine = Account::forPhone(Phone::from(FAMILY))->createToken('Old phone', ['app'], now()->addDay())->accessToken;
    $other = Account::forPhone(Phone::from('0822222222'))->createToken('Not mine', ['app'], now()->addDay())->accessToken;
    at($this, FAMILY)->delete("/me/privacy/phones/{$other->id}")->assertNotFound();
    at($this, FAMILY)->delete("/me/privacy/phones/{$mine->id}")->assertSessionHas('message.kind', 'done');
    expect(DB::table('personal_access_tokens')->count())->toBe(1);
});
