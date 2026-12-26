<?php

declare(strict_types=1);

use App\Apps\AppRules;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Connections\HqConnection;
use App\Connections\Services\ExpoPush;
use App\Identity\Account;
use App\Identity\AppToken;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Messages\HqMessage;
use App\Messages\Message;
use App\Messages\Messenger;
use App\Messages\Templates;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Push\PushPhone;
use App\Push\PushRules;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

const APPS_ME = '0721311001';
const APPS_OWNER = '0821311002';
const APPS_NURSE = '0821311003';
const APPS_HQ = '0820000001';

beforeEach(function (): void {
    // A Monday, by day.
    $this->travelTo(new DateTimeImmutable('2027-07-05 10:00', new DateTimeZone('Africa/Johannesburg')));
    config(['queue.default' => 'sync']);
    $this->turn = function (string $key, string $state = 'done'): void {
        Update::query()->updateOrCreate(['key' => $key], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)('phone-notices');
    foreach (['push', 'sms'] as $kind) {
        HqConnection::query()->updateOrCreate(['kind' => $kind], ['service' => 'test', 'keys' => ['word' => 'yes'], 'active' => true, 'shared' => $kind === 'sms', 'test_ok' => true]);
    }
    $this->centre = openCentre('Oncology House', APPS_OWNER);
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    $this->patient = ($this->in)(fn (): string => app(PatientBook::class)->register(new PatientDetails('Lerato', 'Khumalo', '1980-04-15', 'female', 'none', null, (string) Phone::from(APPS_ME), 'cash', null, 'yes'), [], 1, StaffMember::query()->firstOrFail())->id);
    $this->person = Account::forPhone(Phone::from(APPS_ME))->people()->create(['first_name' => 'Lerato', 'last_name' => 'Khumalo', 'birth_date' => '1980-04-15', 'relation' => 'self']);
    /** Signs in on a phone and says who it is. */
    $this->phone = function (string $number, string $device = 'an iPhone'): string {
        $token = Account::forPhone(Phone::from($number))->createToken($device, ['app'], now()->addDays(90));
        $token->accessToken->forceFill(['door_open' => true])->save();

        return $token->plainTextToken;
    };
    $this->ask = function (string $method, string $path, string $token, array $data = [], array $headers = []): TestResponse {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        return test()->json($method, "/api/v1{$path}", $data, ['Authorization' => "Bearer {$token}", ...$headers]);
    };
    $this->on = fn (string $token, string $address = 'phone-one-1', array $more = []): TestResponse => ($this->ask)('PUT', '/me/push', $token, ['app' => 'patient', 'address' => "ExponentPushToken[{$address}]", 'off' => [], 'quiet' => true, ...$more]);
    $this->write = function (string $template, array $values = ['centre' => 'Oncology House', 'day' => '6 July', 'time' => '09:00']): Message {
        return ($this->in)(fn (): Message => app(Messenger::class)->toPatient($template, $values, Patient::query()->findOrFail($this->patient)));
    };
    $this->ways = fn (): array => ($this->in)(fn (): array => CentreMessage::query()->orderBy('created_at')->get()->map(fn (Message $m): string => "{$m->way}:{$m->state}")->sort()->values()->all());
});

it('never says on a locked phone who, where, when or what', function (): void {
    $rules = app(PushRules::class);
    $words = [$rules->title, ...array_column($rules->groups, 'words')];

    foreach ($words as $w) {
        expect($w)->not->toMatch('/\{|clinic|doctor|patient(?! waits)|result|test|medicine|prescription|pregnan|vaccin|illness|hospital|laborator/i');
    }

    // Every text exists, and belongs to a group of ours.
    foreach ($rules->texts as $key => $text) {
        expect(app(Templates::class)->get($key)['key'])->toBe($key)->and($rules->groups)->toHaveKey($text['group'])->and($text['open'])->toStartWith('/');
    }

    Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok', 'id' => 'T-1']]])]);
    HqConnection::query()->where('kind', 'push')->update(['service' => 'expo', 'keys' => HqConnection::query()->where('kind', 'push')->sole()->fill(['keys' => ['token' => 'secret-key']])->getAttributes()['keys']]);
    ($this->on)(($this->phone)(APPS_ME))->assertOk();
    ($this->write)('visit_booked');
    Http::assertSent(function (Request $r): bool {
        $body = $r->body();

        return $r->hasHeader('Authorization', 'Bearer secret-key') && ! str_contains($body, 'Oncology') && ! str_contains($body, 'Lerato') && ! str_contains($body, '6 July') && ! str_contains($body, 'visits')
            && $r->data()[0]['channelId'] === 'news' && $r->data()[0]['sound'] === 'default';
    });
});

it('sends a notification in place of an SMS, and an urgent one both ways', function (): void {
    ($this->write)('visit_booked');
    expect(($this->ways)())->toBe(['sms:sent']);
    ($this->on)(($this->phone)(APPS_ME))->assertOk()->assertJsonPath('notices.on', true);
    ($this->write)('visit_moved');
    expect(($this->ways)())->toBe(['push:sent', 'sms:sent']);
    ($this->write)('visit_cancelled');
    expect(($this->ways)())->toBe(['push:sent', 'push:sent', 'sms:sent', 'sms:sent']);
    // A text that never goes to a phone screen.
    ($this->write)('bill', ['centre' => 'Oncology House', 'number' => '1', 'total' => 'R1', 'open' => 'R1']);
    expect(array_count_values(($this->ways)()))->toBe(['push:sent' => 2, 'sms:sent' => 3]);
});

it('goes by SMS as before while the update is off, or the service is', function (): void {
    ($this->on)(($this->phone)(APPS_ME));
    Update::query()->where('key', 'phone-notices')->delete();
    ($this->write)('visit_booked');
    ($this->turn)('phone-notices');
    HqConnection::query()->where('kind', 'push')->update(['active' => false]);
    ($this->write)('visit_moved');
    expect(($this->ways)())->toBe(['sms:sent', 'sms:sent']);
});

it('falls back to SMS when no phone takes it, now or in the receipt', function (): void {
    $token = ($this->phone)(APPS_ME);
    ($this->on)($token, 'gone-phone');
    ($this->write)('visit_booked');
    expect(($this->ways)())->toBe(['sms:sent'])->and(PushPhone::query()->count())->toBe(0);
    ($this->on)($token, 'later-phone');
    ($this->write)('visit_moved');
    expect(($this->ways)())->toBe(['push:sent', 'sms:sent']);
    $this->artisan('push:receipts')->assertSuccessful();
    expect(($this->ways)())->toBe(['push:sent', 'sms:sent']);
    $this->travel(16)->minutes();
    $this->artisan('push:receipts')->assertSuccessful();
    expect(($this->ways)())->toBe(['sms:sent', 'sms:sent'])->and(PushPhone::query()->count())->toBe(0)->and(DB::table('push_tickets')->count())->toBe(0);
    // Next to an SMS, a notification that fails is no failure.
    ($this->on)($token, 'later-phone');
    ($this->write)('visit_cancelled');
    expect(($this->ways)())->toBe(['push:sent', 'sms:sent', 'sms:sent', 'sms:sent']);
    $this->travel(16)->minutes();
    $this->artisan('push:receipts');
    expect(($this->ways)())->toBe(['sms:sent', 'sms:sent', 'sms:sent']);
    // No news for hours: the SMS goes.
    ($this->on)($token, 'good-phone');
    ($this->write)('visit_moved');
    $this->travel(3)->hours();
    $this->artisan('push:receipts');
    expect(($this->ways)())->toBe(['sms:sent', 'sms:sent', 'sms:sent', 'sms:sent']);
    ($this->write)('visit_booked');
    $this->travel(16)->minutes();
    $this->artisan('push:receipts');
    expect(($this->ways)())->toBe(['push:delivered', 'sms:sent', 'sms:sent', 'sms:sent', 'sms:sent']);
});

it('lets the person choose, but not switch off what is urgent', function (): void {
    $token = ($this->phone)(APPS_ME);
    ($this->on)($token, 'phone-one-1', ['off' => ['visits', 'now', 'work']])->assertOk()->assertJsonPath('notices.off', ['visits']);
    ($this->write)('visit_booked');
    expect(($this->ways)())->toBe(['sms:sent']);
    ($this->ask)('PUT', '/me/push', $token, ['app' => 'patient', 'off' => [], 'quiet' => false])->assertOk()->assertJsonPath('notices.quiet', false);
    ($this->write)('visit_moved');
    expect(($this->ways)())->toBe(['push:sent', 'sms:sent']);
    ($this->on)($token, 'x')->assertStatus(422);
    ($this->ask)('PUT', '/me/push', $token, ['app' => 'patient', 'address' => 'https://evil.example', 'off' => [], 'quiet' => true])->assertStatus(422);
});

it('makes no sound at night, unless somebody has to act now', function (): void {
    $sent = [];
    Http::fake(function (Request $r) use (&$sent) {
        $sent = [...$sent, ...$r->data()];

        return Http::response(['data' => array_map(fn (): array => ['status' => 'ok', 'id' => (string) str()->uuid()], $r->data())]);
    });
    $service = new ExpoPush;
    $note = ['to' => 'ExponentPushToken[abcdefgh]', 'title' => 'T', 'words' => 'W', 'note' => 'n', 'quiet' => true, 'urgent' => false];
    $service->send(['token' => 'k'], [$note]);
    expect($sent[0])->toMatchArray(['channelId' => 'quiet', 'interruptionLevel' => 'passive'])->not->toHaveKey('sound');
    HqConnection::query()->where('kind', 'push')->sole()->update(['service' => 'expo', 'keys' => ['token' => 'k']]);
    ($this->on)(($this->phone)(APPS_ME));
    $this->travelTo(new DateTimeImmutable('2027-07-05 23:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->write)('now_missed', ['centre' => 'Oncology House', 'link' => 'https://x.example']);
    ($this->write)('script_ready', ['centre' => 'Oncology House', 'link' => 'https://x.example']);
    expect(array_column(array_slice($sent, 1), 'channelId'))->toBe(['news', 'quiet']);
});

it('belongs to whoever signed in last, and ends with the sign-in', function (): void {
    $mine = ($this->phone)(APPS_ME);
    ($this->on)($mine)->assertOk();
    // The daughter signs in on the same phone.
    $hers = ($this->phone)('0721311009');
    ($this->on)($hers)->assertOk();
    expect(PushPhone::query()->sole()->account_id)->toBe(Account::forPhone(Phone::from('0721311009'))->id);
    ($this->write)('visit_booked');
    expect(($this->ways)())->toBe(['sms:sent']);
    ($this->ask)('DELETE', '/session', $hers)->assertNoContent();
    expect(PushPhone::query()->count())->toBe(0);
    // Signing out everywhere else ends the others too, and a sign-in that is over gets nothing.
    ($this->on)($mine)->assertOk();
    $second = ($this->phone)(APPS_ME, 'an Android phone');
    ($this->on)($second, 'phone-two-2')->assertOk();
    ($this->ask)('POST', '/me/privacy/sign-out-everywhere', $second)->assertOk();
    expect(PushPhone::query()->count())->toBe(1);
    AppToken::query()->update(['expires_at' => now()->subMinute()]);
    ($this->write)('visit_moved');
    expect(($this->ways)())->toBe(['sms:sent', 'sms:sent']);
});

it('tells only the person where a tap goes', function (): void {
    $token = ($this->phone)(APPS_ME);
    ($this->on)($token);
    ($this->write)('script_ready', ['centre' => 'Oncology House', 'link' => 'https://x.example']);
    $note = DB::table('push_notes')->sole()->id;
    ($this->ask)('GET', "/me/push/{$note}", $token)->assertJson(['open' => '/scripts']);
    ($this->ask)('GET', "/me/push/{$note}", ($this->phone)('0721311009'))->assertJson(['open' => '/']);
    ($this->ask)('POST', '/me/push/test', $token)->assertOk();
});

it('keeps the address of a phone locked', function (): void {
    ($this->on)(($this->phone)(APPS_ME));
    expect((string) DB::table('push_phones')->value('address'))->not->toContain('phone-one');
});

it('tells an app that is too old, and lets it sign out', function (): void {
    $token = ($this->phone)(APPS_ME);
    ($this->ask)('GET', '/me/people', $token, headers: ['X-App' => 'patient/1.2.0'])->assertOk();
    expect(AppToken::query()->sole())->app->toBe('patient')->app_version->toBe('1.2.0');
    $hq = fn (array $said, string $app = 'patient') => at($this, APPS_HQ)->post("/hq/apps/{$app}", ['oldest' => '1.10.0', 'ios' => 'https://apps.apple.com/za/app/id1', 'android' => '', 'sure' => true, ...$said]);
    $hq(['ios' => 'https://evil.example/app'])->assertSessionHasErrors('ios');
    $hq(['sure' => false])->assertSessionHasErrors('sure');
    $hq([])->assertSessionHas('message.kind', 'done');
    at($this, APPS_HQ)->get('/hq/apps')->assertInertia(fn ($p) => $p->component('hq/Apps')->where('apps.0.versions.0', ['name' => '1.2.0', 'value' => 1, 'old' => true])->etc());
    ($this->ask)('GET', '/me/people', $token, headers: ['X-App' => 'patient/1.2.0'])->assertStatus(426)->assertJsonPath('code', 'update')->assertJsonPath('store.ios', 'https://apps.apple.com/za/app/id1');
    // Before the sign-in too.
    test()->postJson('/api/v1/sign-in', ['phone' => APPS_ME], ['X-App' => 'patient/1.9.9'])->assertStatus(426);
    ($this->ask)('GET', '/me/people', $token, headers: ['X-App' => 'patient/1.10.0'])->assertOk();
    ($this->ask)('GET', '/me/people', $token, headers: ['X-App' => 'care/1.2.0'])->assertOk();
    ($this->ask)('GET', '/me/people', $token)->assertOk();
    ($this->ask)('DELETE', '/session', $token, headers: ['X-App' => 'patient/1.2.0'])->assertNoContent();
});

it('shows privacy, support and deleting to everybody', function (string $path, string $words): void {
    $this->get($path)->assertOk()->assertInertia(fn ($p) => $p->component('OpenPage')->where('page', $words)->where('emergency.0.number', '10177')->etc());
})->with([['/privacy', 'privacy'], ['/support', 'support'], ['/delete-account', 'delete']]);

it('closes an account at once, and erases it after a week', function (): void {
    $token = ($this->phone)(APPS_ME);
    ($this->on)($token);
    $account = Account::forPhone(Phone::from(APPS_ME));
    ($this->ask)('GET', '/me/account', $token)->assertJsonPath('leave', ['on' => null, 'why' => null, 'born' => true, 'days' => 7]);
    ($this->ask)('POST', '/me/leave', $token, ['born' => '1980-04-15'])->assertStatus(422);
    ($this->ask)('POST', '/me/leave', $token, ['born' => '1980-04-16', 'sure' => true])->assertStatus(409);
    expect($account->refresh()->leave_on)->toBeNull();
    ($this->ask)('POST', '/me/leave', $token, ['born' => '1980-04-15', 'sure' => true])->assertOk()->assertJson(['days' => 7]);
    ($this->ask)('GET', '/me/people', $token)->assertUnauthorized();
    expect(PushPhone::query()->count())->toBe(0)->and(HqMessage::query()->where('template', 'account_leaves')->count())->toBe(1);
    $this->travel(6)->days();
    $this->artisan('accounts:erase');
    expect($account->people()->count())->toBe(1);
    $this->travel(25)->hours();
    // The database looks at its own clock, and that one does not travel with the test.
    expect($account->refresh()->leave_on?->isPast())->toBeTrue();
    $account->forceFill(['leave_on' => '2026-01-01'])->save();
    $this->artisan('accounts:erase');
    expect($account->people()->count())->toBe(0)->and(DB::table('account_events')->where('account_id', $account->id)->count())->toBe(0)
        ->and(DB::table('account_erasures')->sole()->people)->toBe(1)->and(HqMessage::query()->where('template', 'account_gone')->count())->toBe(1);
    expect(HqMessage::query()->where('template', 'account_leaves')->count())->toBe(1);
    $this->travel(91)->days();
    $this->artisan('accounts:erase');
    expect(HqMessage::query()->count())->toBe(0);
    // The number is free for a new start, and the centre still has its file.
    expect(Account::forPhone(Phone::from(APPS_ME))->id)->not->toBe($account->id)
        ->and(($this->in)(fn (): string => Patient::query()->findOrFail($this->patient)->first_name))->toBe('Lerato');
});

it('gives the account back within the week', function (): void {
    $account = Account::forPhone(Phone::from(APPS_ME));
    ($this->ask)('POST', '/me/leave', ($this->phone)(APPS_ME), ['born' => '1980-04-15', 'sure' => true])->assertOk();
    $again = ($this->phone)(APPS_ME);
    ($this->ask)('GET', '/me/people', $again)->assertForbidden()->assertJsonPath('code', 'leaving');
    ($this->ask)('GET', '/me/account', $again)->assertJsonPath('leave.on', '12 July 2027');
    ($this->ask)('DELETE', '/me/leave', $again)->assertJsonPath('leave.on', null);
    ($this->ask)('GET', '/me/people', $again)->assertOk();
    $this->travel(9)->days();
    $this->artisan('accounts:erase');
    expect($account->people()->count())->toBe(1);
});

it('does the same on the website', function (): void {
    at($this, APPS_ME)->get('/me/leave')->assertInertia(fn ($p) => $p->component('me/Leave')->where('why', null)->etc());
    at($this, APPS_ME)->post('/me/leave', ['born' => '1980-04-15', 'sure' => true])->assertRedirect('/delete-account');
    at($this, APPS_ME)->get('/me')->assertRedirect('/me/leave');
    at($this, APPS_ME)->delete('/me/leave')->assertRedirect('/me/privacy');
    at($this, APPS_ME)->get('/me')->assertOk();
});

it('stops the work of somebody who leaves, but leaves no centre without an owner', function (): void {
    ($this->in)(function (): void {
        app(Team::class)->invite(Phone::from(APPS_NURSE), 'Thandi', ['nurse'], StaffMember::query()->oldest()->firstOrFail());
        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
    });
    ($this->ask)('GET', '/me/account?app=care', ($this->phone)(APPS_OWNER))->assertJsonPath('leave.why', 'You are the only owner of a centre. Make somebody else an owner first, or ask us to close the centre: open Help.')
        ->assertJsonPath('notices.groups.0.key', 'work');
    ($this->ask)('POST', '/me/leave', ($this->phone)(APPS_OWNER), ['sure' => true])->assertStatus(409);
    ($this->ask)('POST', '/me/leave', ($this->phone)(APPS_NURSE), ['sure' => true])->assertOk();
    $status = ($this->in)(fn (): string => StaffMember::query()->get()->firstWhere('name', 'Thandi')?->status);
    expect($status)->toBe('stopped')->and(workplaces(APPS_NURSE))->toBe(0);
    ($this->ask)('POST', '/me/leave', ($this->phone)(APPS_HQ), ['sure' => true])->assertStatus(409);
});

it('cannot erase an account that did not ask, whatever the program does', function (): void {
    $id = Account::forPhone(Phone::from(APPS_ME))->id;
    expect(fn () => DB::transaction(fn () => DB::select('select erase_account(?, ?)', [$id, 'x'])))->toThrow(QueryException::class);
    Account::query()->whereKey($id)->update(['leave_on' => now()->addDay()]);
    expect(fn () => DB::transaction(fn () => DB::select('select erase_account(?, ?)', [$id, 'x'])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('account_events')->delete()))->toThrow(QueryException::class);
});

it('has a card for HQ only, and tests the key', function (): void {
    at($this, APPS_HQ)->get('/hq/settings')->assertInertia(fn ($p) => $p->where('connections', fn ($c): bool => collect($c)->contains('kind', 'push'))->etc());
    at($this, APPS_HQ)->put('/hq/settings/connections/push', ['service' => 'test', 'keys' => ['word' => 'wrong']]);
    at($this, APPS_HQ)->post('/hq/settings/connections/push/test')->assertSessionHas('message.kind', 'failed');
    at($this, APPS_HQ)->put('/hq/settings/connections/push', ['service' => 'test', 'keys' => ['word' => 'yes']]);
    at($this, APPS_HQ)->post('/hq/settings/connections/push/test')->assertSessionHas('message.kind', 'done');
    at($this, APPS_HQ)->post('/hq/apps/contact', ['email' => 'help@example.org', 'phone' => '011 555 0100'])->assertSessionHas('message.kind', 'done');
    $this->get('/support')->assertInertia(fn ($p) => $p->where('contact.email', 'help@example.org')->etc());
    at($this, APPS_OWNER, $this->centre)->put('/centre/settings/connections/push', ['service' => 'test', 'keys' => ['word' => 'yes']])->assertNotFound();
});

it('asks each phone only for what its app needs, and has the pictures for the stores', function (string $app): void {
    $config = json_decode((string) file_get_contents(base_path("../{$app}/app.json")), true)['expo'];
    expect($config['android']['blockedPermissions'])->toContain('android.permission.RECORD_AUDIO', 'android.permission.READ_MEDIA_IMAGES', 'android.permission.ACCESS_BACKGROUND_LOCATION')
        ->and($config['android']['allowBackup'])->toBeFalse()->and($config['ios']['config']['usesNonExemptEncryption'])->toBeFalse()
        ->and(AppRules::read("{$app}/{$config['version']}"))->toBe([$app, $config['version']])
        // A key of a service never stands in an app.
        ->and((string) json_encode($config))->not->toMatch('/secret|password|token"/i');
    $icon = imagecreatefrompng(base_path("../{$app}/{$config['icon']}"));
    expect([imagesx($icon), imagesy($icon)])->toBe([1024, 1024])->and((imagecolorat($icon, 0, 0) >> 24) & 127)->toBe(0);
})->with(['patient', 'care', 'delivery']);
