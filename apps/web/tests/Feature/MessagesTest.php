<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Connections\CentreConnection;
use App\Connections\Connections;
use App\Connections\HqConnection;
use App\Connections\SendFailed;
use App\Connections\Services\Smtp;
use App\Country\Country;
use App\Messages\CentreMessage;
use App\Messages\HqMessage;
use App\Messages\Messenger;
use App\Messages\Templates;
use App\Patients\Patient;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Http\Client\Request as Call;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

const OWN = '0821111111';
const HEAD = '0820000001';

function inMail(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

function connectTo(?Centre $centre, string $kind, string $service, array $keys, bool $shared = false): string
{
    $save = fn (): string => app(Connections::class)->save($kind, $service, $keys)->id;

    if ($centre !== null) {
        return inMail($centre, $save);
    }

    app()->forgetScopedInstances();
    $id = $save();
    HqConnection::query()->whereKey($id)->update(['shared' => $shared]);

    return $id;
}

const WA = ['phone_number_id' => '555', 'token' => 'wa-token', 'app_secret' => 'wa-secret'];
const SMS = ['id' => 'sms-id', 'secret' => 'sms-secret'];

function lastMessage(Centre $centre): array
{
    return inMail($centre, function (): array {
        $m = CentreMessage::query()->latest('id')->firstOrFail();

        return ['state' => $m->state, 'way' => $m->way, 'ways' => $m->ways, 'reason' => $m->reason, 'service_id' => $m->service_id];
    });
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->artisan('demo:centre', ['phone' => OWN]);
    $this->centre = Centre::query()->sole();
    [$this->bill, $this->patient] = inMail($this->centre, fn (): array => [DB::table('bills')->where('number', 1)->value('id'), DB::table('bills')->where('number', 1)->value('patient_id')]);
    $this->send = fn () => at($this, OWN, $this->centre)->post("/centre/bills/{$this->bill}/send");
});

it('keeps a test message in the outbox while no service is connected', function (): void {
    ($this->send)()->assertSessionHas('message.kind', 'done');
    expect(lastMessage($this->centre)['state'])->toBe('test');
    at($this, OWN, $this->centre)->get('/centre/messages')->assertInertia(fn (AssertableInertia $p) => $p->where('messages.0.text', 'Sunrise Medical Centre: bill 1 is R560. Still to pay: R360. Questions? Ask reception.'));
    // Not twice by accident.
    ($this->send)()->assertSessionHas('message.kind', 'stopped');
});

it('sends by the own WhatsApp of the centre, and never says what was done', function (): void {
    connectTo($this->centre, 'whatsapp', 'whatsapp_cloud', WA);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    ($this->send)();
    expect(lastMessage($this->centre))->toBe(['state' => 'sent', 'way' => 'whatsapp', 'ways' => ['sms'], 'reason' => null, 'service_id' => 'wamid.1']);
    Http::assertSent(fn (Call $c): bool => str_contains($c->url(), '/555/messages') && $c->hasHeader('Authorization', 'Bearer wa-token')
        && $c['template']['name'] === 'bill' && $c['template']['components'][0]['parameters'][1]['text'] === '1' && ! str_contains($c->body(), 'visit') && ! str_contains($c->body(), 'Khumalo'));
});

it('goes on by SMS when WhatsApp refuses, and when it fails later', function (): void {
    $hook = connectTo($this->centre, 'whatsapp', 'whatsapp_cloud', WA);
    connectTo($this->centre, 'sms', 'bulksms', SMS);
    Http::fake(['graph.facebook.com/*' => Http::sequence()->push([], 400)->push(['messages' => [['id' => 'wamid.2']]]), 'api.bulksms.com/*' => Http::response([['id' => 'b1']], 201)]);
    ($this->send)();
    expect(lastMessage($this->centre))->toMatchArray(['state' => 'sent', 'way' => 'sms']);

    $this->travel(6)->minutes();
    ($this->send)();
    expect(lastMessage($this->centre))->toMatchArray(['state' => 'sent', 'way' => 'whatsapp']);
    $url = "/api/hooks/whatsapp/{$this->centre->id}/{$hook}";
    $body = json_encode(['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.2', 'status' => 'failed']]]]]]]]);
    $call = function (string $secret) use ($url, $body) {
        app()->forgetScopedInstances();

        return $this->call('POST', $url, [], [], [], ['HTTP_X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, $secret), 'CONTENT_TYPE' => 'application/json'], $body);
    };
    $call('someone else')->assertForbidden();
    expect(lastMessage($this->centre)['way'])->toBe('whatsapp');
    $call('wa-secret')->assertOk();
    expect(lastMessage($this->centre))->toMatchArray(['state' => 'sent', 'way' => 'sms', 'service_id' => 'b1']);
    // Said twice: nothing is sent again.
    $call('wa-secret')->assertOk();
    Http::assertSentCount(4);
});

it('answers Meta only with the right word', function (): void {
    $hook = connectTo($this->centre, 'whatsapp', 'whatsapp_cloud', WA);
    app()->forgetScopedInstances();
    $this->get("/api/hooks/whatsapp/{$this->centre->id}/{$hook}?hub.mode=subscribe&hub.verify_token={$hook}&hub.challenge=42")->assertOk()->assertSee('42');
    app()->forgetScopedInstances();
    $this->get("/api/hooks/whatsapp/{$this->centre->id}/{$hook}?hub.mode=subscribe&hub.verify_token=no&hub.challenge=42")->assertForbidden();
});

it('stops all messages when somebody writes STOP', function (): void {
    $hook = connectTo($this->centre, 'whatsapp', 'whatsapp_cloud', WA);
    $body = json_encode(['entry' => [['changes' => [['value' => ['messages' => [['from' => '27725550100', 'text' => ['body' => ' Stop. ']]]]]]]]]);
    app()->forgetScopedInstances();
    $this->call('POST', "/api/hooks/whatsapp/{$this->centre->id}/{$hook}", [], [], [], ['HTTP_X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, 'wa-secret'), 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
    expect(inMail($this->centre, fn () => Patient::query()->findOrFail($this->patient)->messages))->toBe('stop');
    ($this->send)()->assertSessionHas('message.text', 'Sipho asked us to send no messages.');
});

it('tries again when the service is down, and gives up after three times', function (): void {
    connectTo($this->centre, 'sms', 'bulksms', SMS);
    Http::fake(['api.bulksms.com/*' => Http::response([], 503)]);
    ($this->send)();
    expect(lastMessage($this->centre))->toMatchArray(['state' => 'failed', 'reason' => 'The service is too busy or down.']);
    Http::assertSentCount(3);
});

it('uses the service of HQ only when HQ shares it, and the own one first', function (): void {
    Http::fake(['api.bulksms.com/*' => Http::response([['id' => 'x']], 201), 'platform.clickatell.com/*' => Http::response(['messages' => [['accepted' => true, 'apiMessageId' => 'c1']]], 202)]);
    connectTo(null, 'sms', 'bulksms', SMS);
    ($this->send)();
    expect(lastMessage($this->centre)['state'])->toBe('test');
    HqConnection::query()->update(['shared' => true]);
    $this->travel(6)->minutes();
    ($this->send)();
    expect(lastMessage($this->centre))->toMatchArray(['state' => 'sent', 'service_id' => 'x']);
    connectTo($this->centre, 'sms', 'clickatell', ['api_key' => 'own']);
    $this->travel(6)->minutes();
    ($this->send)();
    expect(lastMessage($this->centre)['service_id'])->toBe('c1');
});

it('sends sign-in codes by SMS, and keeps no code', function (): void {
    connectTo(null, 'sms', 'bulksms', SMS);
    $body = '';
    Http::fake(['api.bulksms.com/*' => function (Call $c) use (&$body) {
        $body = $c['body'];

        return Http::response([['id' => 'x']], 201);
    }]);
    auth()->forgetGuards();
    $this->post('/sign-in', ['phone' => '0829990000'])->assertRedirect('/sign-in');
    expect(session('test_code'))->toBeNull();
    $code = substr($body, 0, 6);
    expect($code)->toMatch('/^\d{6}$/')->and(json_encode(DB::table('hq_messages')->get()))->not->toContain($code)->and(HqMessage::query()->latest('id')->firstOrFail()->values)->toBeNull();
    $this->post('/sign-in/code', ['code' => $code])->assertRedirect('/start');
});

it('says so when a sign-in code cannot be sent', function (): void {
    connectTo(null, 'sms', 'bulksms', SMS);
    Http::fake(['api.bulksms.com/*' => Http::response([], 401)]);
    auth()->forgetGuards();
    $this->post('/sign-in', ['phone' => '0829990000'])->assertSessionHas('message.text', 'We could not send the code now. Try again in a few minutes.');
});

it('locks keys, never shows a secret again, and keeps it when the field stays empty', function (): void {
    $put = fn (array $keys) => at($this, OWN, $this->centre)->put('/centre/settings/connections/sms', ['service' => 'bulksms', 'keys' => $keys]);
    $put(['id' => 'my-id', 'secret' => ''])->assertSessionHas('message.kind', 'stopped');
    $put(['id' => 'my-id', 'secret' => 'top-secret'])->assertSessionHas('message.kind', 'done');
    $put(['id' => 'new-id', 'secret' => ''])->assertSessionHas('message.kind', 'done');
    expect(inMail($this->centre, fn () => CentreConnection::query()->sole()->keys))->toBe(['id' => 'new-id', 'secret' => 'top-secret'])
        ->and(json_encode(inMail($this->centre, fn () => DB::table('connections')->get())))->not->toContain('top-secret')->not->toContain('new-id');
    $page = at($this, OWN, $this->centre)->get('/centre/settings')->assertOk();
    expect($page->getContent())->toContain('new-id')->not->toContain('top-secret');
    // Another service starts with empty fields.
    at($this, OWN, $this->centre)->put('/centre/settings/connections/sms', ['service' => 'clickatell', 'keys' => []])->assertSessionHas('message.kind', 'stopped');
});

it('tests a connection and says in words what is wrong', function (): void {
    connectTo($this->centre, 'sms', 'bulksms', SMS);
    Http::fake(['api.bulksms.com/*' => Http::sequence()->push(['detail' => 'sms-secret is wrong'], 401)->push([['id' => 'x']], 201)]);
    at($this, OWN, $this->centre)->post('/centre/settings/connections/sms/test')->assertSessionHas('message.text', 'The service does not accept the keys. Check them.');
    at($this, OWN, $this->centre)->post('/centre/settings/connections/sms/test')->assertSessionHas('message.kind', 'done');
    at($this, OWN, $this->centre)->post('/centre/settings/connections/sms/turn', ['active' => false]);
    ($this->send)();
    expect(lastMessage($this->centre)['state'])->toBe('test');
});

it('lets only the owner and the super admin touch connections', function (): void {
    hqMember('hq-sales', '0820000009');
    at($this, '0820000009')->get('/hq/settings')->assertForbidden();
    at($this, '0820000009')->put('/hq/settings/connections/sms', ['service' => 'bulksms', 'keys' => SMS])->assertForbidden();
    at($this, OWN)->get('/hq/settings')->assertNotFound();
});

it('keeps the list before going live, with names', function (): void {
    hqMember('hq-super-admin', HEAD);
    at($this, HEAD)->post('/hq/launch/checks/accountant', ['done' => true, 'note' => ''])->assertSessionHasErrors('note');
    at($this, HEAD)->post('/hq/launch/checks/accountant', ['done' => true, 'note' => 'Mr Botha, 5 January'])->assertSessionHas('message.kind', 'done');
    at($this, HEAD)->post('/hq/launch/checks/sms', ['done' => true, 'note' => 'I say so'])->assertNotFound();
    $checks = array_column(at($this, HEAD)->get('/hq/launch')->viewData('page')['props']['page']['checks'], null, 'key');
    expect($checks['sms']['done'])->toBeFalse()->and($checks['accountant'])->toMatchArray(['done' => true, 'note' => 'Mr Botha, 5 January']);
    at($this, HEAD)->get('/hq/settings')->assertInertia(fn (AssertableInertia $p) => $p->where('doors.1.done', 1));
});

it('sends no reminder without a yes', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'texts');
    file_put_contents($file, json_encode([['key' => 'r', 'title' => 'R', 'kind' => 'reminder', 'ways' => ['sms'], 'text' => 'Visit at {centre}']]));
    app()->instance(Templates::class, new Templates($file));
    $try = fn (?string $answer) => inMail($this->centre, function () use ($answer) {
        $p = Patient::query()->findOrFail($this->patient);
        $p->update(['messages' => $answer]);

        return app(Messenger::class)->toPatient('r', ['centre' => 'Sunrise'], $p)->state;
    });
    expect($try('yes'))->toBe('test');
    expect(fn () => $try(null))->toThrow(Refusal::class)->and(fn () => $try('no'))->toThrow(Refusal::class)->and(fn () => $try('stop'))->toThrow(Refusal::class);
});

it('lets reminders wait until the morning, and nothing else', function (string $kind, string $now, ?string $then): void {
    $at = Messenger::after($kind, Carbon::parse($now, 'Africa/Johannesburg'), Country::of('ZA'));
    expect($at?->format('Y-m-d H:i'))->toBe($then);
})->with([['reminder', '2027-01-05 21:30', '2027-01-06 07:00'], ['reminder', '2027-01-06 05:00', '2027-01-06 07:00'], ['reminder', '2027-01-06 12:00', null], ['reminder', '2027-01-06 07:00', null], ['asked', '2027-01-05 23:00', null]]);

it('never lets a mailbox lead into our own network', function (string $host): void {
    Smtp::mustBeOutside($host);
})->with(['127.0.0.1', '10.0.0.5', '169.254.169.254', 'localhost', '192.168.1.1', '::1'])->throws(SendFailed::class);

it('names no illness, service or person of a patient in any text', function (): void {
    foreach (json_decode((string) file_get_contents(base_path('../../packages/domain/messages.json')), true) as $t) {
        preg_match_all('/\{(\w+)\}/', $t['text'], $blanks);
        // News is a fixed sentence of App\Buying\News. Count and days are only numbers of claims_last.
        expect(array_diff($blanks[1], ['code', 'name', 'centre', 'link', 'number', 'total', 'open', 'day', 'time', 'news', 'count', 'days']))->toBe([])->and(mb_strlen($t['text']))->toBeLessThan(200);
    }
});
