<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Calls\Call;
use App\Calls\CallLine;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Connections\CentreConnection;
use App\Connections\Services\LiveKit;
use App\Diary\Visit;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Queue\Place;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

const HOLDER = '0821111111';
const CALLER = '0834444444';
const DESK_ONLINE = '0823333333';
const AGREED = ['version' => 1, 'agree' => true, 'want' => 'video', 'place' => '12 Vilakazi Street, Soweto', 'reach' => ''];

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 12:00', new DateTimeZone('Africa/Johannesburg')));
    Storage::fake('local');
    $this->artisan('demo:centre', ['phone' => HOLDER, 'name' => 'Sun Practice', '--call' => CALLER]);
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->visit = ($this->in)(fn (): Visit => Visit::query()->whereNotNull('link_id')->sole());
    $this->mine = "/me/visits/{$this->visit->link_id}/{$this->visit->id}/online";
    $this->room = "/centre/visits/{$this->visit->id}/online";
    $this->patient = fn () => at($this, CALLER);
    $this->doctor = fn (string $phone = HOLDER) => at($this, $phone, $this->centre);
    $this->agree = fn (array $change = []) => ($this->patient)()->postJson("{$this->mine}/agree", [...AGREED, ...$change]);
    $this->say = fn (string $words, array $more = []): array => ['words' => $words, 'key' => (string) str()->uuid(), ...$more];
    $this->call = fn (): Call => ($this->in)(fn (): Call => Call::query()->sole());
    $this->open = function (array $change = []): void {
        ($this->agree)($change)->assertOk();
        ($this->doctor)()->postJson("{$this->room}/admit")->assertOk()->assertJsonPath('room.state', 'open');
    };
});

it('asks for a yes first, and keeps which words were read', function (): void {
    ($this->patient)()->getJson("{$this->mine}/now")->assertOk()->assertJsonPath('room.state', 'ask')->assertJsonPath('room.mayWrite', false);
    $this->postJson("{$this->mine}/lines", ($this->say)('Hello'))->assertStatus(409);
    ($this->agree)(['agree' => false])->assertJsonValidationErrors('agree');
    ($this->agree)(['place' => ''])->assertJsonValidationErrors('place');
    ($this->agree)(['version' => 99])->assertStatus(409);
    ($this->agree)()->assertOk()->assertJsonPath('room.state', 'waits')->assertJsonPath('room.agreed.version', 1);
    $call = ($this->call)();
    expect(($this->in)(fn () => Call::query()->sole()->place))->toBe(AGREED['place'])->and((string) ($this->in)(fn () => DB::table('calls')->value('place')))->not->toContain('Vilakazi');
    expect(($this->in)(fn () => Visit::query()->findOrFail($this->visit->id)->state->value))->toBe('arrived');
    // Nobody at home gets a number of the waiting room.
    expect(($this->in)(fn () => Place::query()->where('visit_id', $this->visit->id)->exists()))->toBeFalse();
});

it('opens the door only from the inside, and ends with who, how and what', function (): void {
    ($this->doctor)()->postJson("{$this->room}/admit")->assertStatus(409);
    ($this->agree)();
    ($this->patient)()->postJson("{$this->mine}/ticket")->assertStatus(409);
    ($this->doctor)()->getJson("{$this->room}/now")->assertJsonPath('room.state', 'waits')->assertJsonPath('room.there', true)->assertJsonPath('room.place', AGREED['place']);
    ($this->patient)()->getJson("{$this->mine}/now")->assertJsonPath('room.doctor', 'Dr Amina Khan');
    ($this->doctor)()->postJson("{$this->room}/admit")->assertOk();
    // The patient reads who is really there, not who was booked.
    ($this->patient)()->getJson("{$this->mine}/now")->assertJsonPath('room.doctor', 'Dr Naledi Mokoena');
    $theirs = ($this->patient)()->postJson("{$this->mine}/ticket")->assertOk()->json();
    $ours = ($this->doctor)()->postJson("{$this->room}/ticket")->assertOk()->json();
    expect($theirs)->toMatchArray(['kind' => 'test', 'side' => 'patient', 'video' => true])->and($ours['token'])->toBe($theirs['token'])->and($ours['key'])->toBe($theirs['key'])->and($ours['token'])->not->toContain(($this->call)()->id);
    $this->postJson("{$this->room}/dropped")->assertNoContent();

    $this->postJson("{$this->room}/finish", ['ended' => 'enough'])->assertJsonValidationErrors('known');
    $this->postJson("{$this->room}/finish", ['ended' => 'come', 'known' => 'id'])->assertOk()->assertJsonPath('message.kind', 'done')->assertJsonPath('room.state', 'over');
    $call = ($this->call)();
    expect([$call->ended, $call->known, $call->used, $call->drops])->toBe(['come', 'id', 'video', 1]);
    expect(($this->in)(fn () => Visit::query()->findOrFail($this->visit->id)->state->value))->toBe('done');
    $this->postJson("{$this->room}/finish", ['ended' => 'enough', 'known' => 'id'])->assertStatus(409);
    $this->postJson("{$this->room}/ticket")->assertStatus(409);
    ($this->patient)()->getJson("{$this->mine}/now")->assertJsonPath('room.state', 'over')->assertJsonPath('room.ended', 'come');
    $this->postJson("{$this->mine}/lines", ($this->say)('One more thing'))->assertStatus(409);
});

it('keeps the chat and the photos in the file, locked and never changed', function (): void {
    ($this->agree)(['want' => 'chat']);
    $photo = UploadedFile::fake()->image('rash.jpg', 400, 300);
    $line = ($this->say)('My arm itches');
    ($this->patient)()->postJson("{$this->mine}/lines", $line)->assertOk()->assertJsonPath('room.lines.0.mine', true);
    $this->postJson("{$this->mine}/lines", $line)->assertOk()->assertJsonCount(1, 'room.lines');
    $id = $this->post("{$this->mine}/lines", ($this->say)('', ['picture' => $photo]), ['Accept' => 'application/json'])->assertOk()->json('room.lines.1.id');
    $this->postJson("{$this->mine}/lines", ($this->say)('  '))->assertStatus(409);

    ($this->doctor)()->postJson("{$this->room}/lines", ($this->say)('Since when?'))->assertOk()->assertJsonPath('room.lines.0.mine', false)->assertJsonPath('room.lines.2.by', 'Dr Naledi Mokoena');
    $this->get("{$this->room}/lines/{$id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->postJson("{$this->room}/admit")->assertOk();
    $this->postJson("{$this->room}/ticket")->assertStatus(409);
    $file = Storage::disk('local')->allFiles('calls');
    expect($file)->toHaveCount(1)->and(@getimagesizefromstring((string) Storage::disk('local')->get($file[0])))->toBeFalse();
    expect((string) ($this->in)(fn () => DB::table('call_lines')->orderBy('created_at')->value('words')))->not->toContain('itches');
    expect(fn () => ($this->in)(fn () => CallLine::query()->firstOrFail()->update(['words' => 'x'])))->toThrow(QueryException::class);
    // The log says that, not what.
    expect((string) json_encode(($this->in)(fn () => Activity::query()->where('action', 'like', 'online.%')->get(['action', 'details'])->toArray())))->toContain('online.admitted')->not->toContain('itches')->not->toContain('Vilakazi');
    // And it is in the download of the patient.
    expect(($this->patient)()->withSession(['signed_in_at' => now()->getTimestamp()])->get('/me/privacy/my-data.json')->getContent() ?: '')->toContain('My arm itches');
});

it('is closed for everybody else', function (): void {
    ($this->agree)();
    ($this->doctor)()->post('/centre/team', ['name' => 'Busi Desk', 'phone' => DESK_ONLINE, 'roles' => ['receptionist']])->assertSessionHas('message.kind', 'done');
    at($this, DESK_ONLINE, $this->centre)->get('/centre/online')->assertOk();
    $this->getJson("{$this->room}/now")->assertForbidden();
    $this->postJson("{$this->room}/admit")->assertForbidden();
    $this->postJson("{$this->room}/invite")->assertOk();

    at($this, '0835555555')->getJson("{$this->mine}/now")->assertNotFound();
    $this->postJson("{$this->mine}/ticket")->assertNotFound();
    $other = openCentre('Moonlight', '0824444444');
    app(CentreContext::class)->run($other->id, fn () => StaffMember::query()->sole()->update(['roles' => ['doctor-and-solo-gp']]));
    at($this, '0824444444', $other)->getJson("{$this->room}/now")->assertNotFound();
    // A visit in the rooms of the centre has no online room.
    $normal = ($this->in)(fn () => Visit::query()->whereNull('link_id')->firstOrFail()->id);
    ($this->doctor)()->getJson("/centre/visits/{$normal}/online/now")->assertNotFound();
});

it('opens half an hour before and closes by itself', function (): void {
    ($this->in)(fn () => Visit::query()->whereKey($this->visit->id)->update(['starts_at' => now()->addMinutes(31), 'ends_at' => now()->addMinutes(51)]));
    ($this->patient)()->getJson("{$this->mine}/now")->assertJsonPath('room.state', 'early')->assertJsonPath('room.opens', '12:01');
    ($this->agree)()->assertStatus(409);
    $this->travel(2)->minutes();
    ($this->agree)()->assertOk();
    $this->travel(4)->hours();
    ($this->patient)()->getJson("{$this->mine}/now")->assertJsonPath('room.state', 'closed');
    $this->postJson("{$this->mine}/lines", ($this->say)('Hello?'))->assertStatus(409);
});

it('works without a call service, by chat and phone', function (): void {
    ($this->in)(fn () => CentreConnection::query()->where('kind', 'call')->update(['test_ok' => false]));
    ($this->open)();
    ($this->patient)()->getJson("{$this->mine}/now")->assertJsonPath('room.calls', false);
    $this->postJson("{$this->mine}/ticket")->assertStatus(409);
    ($this->doctor)()->postJson("{$this->room}/finish", ['ended' => 'enough', 'known' => 'known'])->assertOk();
    expect(($this->call)()->used)->toBe('phone');
});

it('sends the link once, half an hour before', function (): void {
    ($this->in)(fn () => Visit::query()->whereKey($this->visit->id)->update(['starts_at' => now()->addMinutes(20), 'ends_at' => now()->addMinutes(40)]));
    $this->artisan('online:remind')->assertSuccessful();
    $this->artisan('online:remind')->assertSuccessful();
    $sent = ($this->in)(fn () => CentreMessage::query()->where('template', 'online_ready')->get());
    expect($sent)->toHaveCount(1);
    ($this->doctor)()->postJson("{$this->room}/invite")->assertStatus(409);
});

it('lets the doctor check a new patient with the ID in the camera', function (): void {
    ($this->in)(fn () => Patient::query()->whereKey($this->visit->patient_id)->update(['unchecked' => true]));
    ($this->open)();
    ($this->doctor)()->postJson("{$this->room}/finish", ['ended' => 'enough', 'known' => 'id'])->assertOk();
    expect(($this->in)(fn () => Patient::query()->findOrFail($this->visit->patient_id)->unchecked))->toBeFalse();
});

it('gives the app a link that works once and opens one call only', function (): void {
    ($this->agree)();
    ($this->patient)()->postJson("{$this->mine}/door")->assertStatus(409);
    ($this->doctor)()->postJson("{$this->room}/admit");
    $link = ($this->patient)()->postJson("{$this->mine}/door")->assertOk()->json('link');
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->get('/call')->assertOk()->assertInertia(fn ($p) => $p->component('Call')->where('open', false));
    $this->postJson('/call/ticket')->assertNotFound();
    $this->get($link)->assertRedirect('/call');
    $this->get('/call')->assertInertia(fn ($p) => $p->where('open', true)->where('side', 'patient')->where('other', 'Dr Naledi Mokoena'));
    $this->postJson('/call/ticket')->assertOk()->assertJsonPath('side', 'patient');
    $this->get('/me')->assertRedirect('/sign-in');
    $this->flushSession();
    $this->get($link);
    $this->postJson('/call/ticket')->assertNotFound();
});

it('opens camera and microphone only on the pages with a call', function (): void {
    expect((string) ($this->patient)()->get($this->mine)->assertOk()->headers->get('Permissions-Policy'))->toContain('camera=(self)');
    expect((string) $this->get('/me/visits')->headers->get('Permissions-Policy'))->toContain('camera=()');
    // A step inside the website becomes a real load, so the browser reads the rule.
    $this->get($this->mine, ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location');
});

it('makes tickets for LiveKit that tell nothing about the patient', function (): void {
    $keys = ['url' => 'wss://calls.example.org', 'api_key' => 'key1', 'api_secret' => 'a-secret-of-many-letters'];
    $ticket = app(LiveKit::class)->ticket($keys, 'v123', 'patient');
    [$head, $body, $seal] = explode('.', $ticket['token']);
    $read = fn (string $part): array => json_decode((string) base64_decode(strtr($part, '-_', '+/'), true), true);
    expect($seal)->toBe(rtrim(strtr(base64_encode(hash_hmac('sha256', "{$head}.{$body}", $keys['api_secret'], true)), '+/', '-_'), '='));
    expect($read($head))->toBe(['alg' => 'HS256', 'typ' => 'JWT'])->and($read($body))->toMatchArray(['iss' => 'key1', 'sub' => 'patient', 'video' => ['roomJoin' => true, 'room' => 'v123', 'canPublish' => true, 'canSubscribe' => true, 'canPublishData' => false, 'canPublishSources' => ['camera', 'microphone']]]);

    // Saved, tested, and only then in use.
    Http::fake(['https://calls.example.org/twirp/livekit.RoomService/ListRooms' => Http::sequence()->push([], 401)->push(['rooms' => []])]);
    ($this->doctor)()->put('/centre/settings/connections/call', ['service' => 'livekit', 'keys' => $keys])->assertSessionHas('message.kind', 'done');
    $this->post('/centre/settings/connections/call/test')->assertSessionHas('message.kind', 'failed');
    ($this->agree)();
    ($this->doctor)()->postJson("{$this->room}/admit")->assertJsonPath('room.calls', false);
    $this->post('/centre/settings/connections/call/test')->assertSessionHas('message.kind', 'done');
    $this->postJson("{$this->room}/ticket")->assertOk()->assertJsonPath('kind', 'livekit')->assertJsonPath('url', $keys['url']);
    $this->put('/centre/settings/connections/call', ['service' => 'livekit', 'keys' => [...$keys, 'url' => 'http://calls.example.org']]);
    $this->post('/centre/settings/connections/call/test')->assertSessionHas('message.kind', 'failed');
});

it('passes the notes of the test service to the other side only', function (): void {
    ($this->open)();
    $at = ($this->patient)()->postJson("{$this->mine}/notes", ['after' => -1])->assertOk()->json('at');
    ($this->doctor)()->postJson("{$this->room}/notes", ['after' => $at, 'note' => ['kind' => 'hello', 'from' => 'a']])->assertJsonPath('notes', []);
    ($this->patient)()->postJson("{$this->mine}/notes", ['after' => $at])->assertJsonPath('notes.0.kind', 'hello');
    ($this->in)(fn () => CentreConnection::query()->where('kind', 'call')->update(['service' => 'livekit']));
    $this->postJson("{$this->mine}/notes", ['after' => $at])->assertNotFound();
});

it('serves the same room to the phone apps', function (): void {
    $token = function (string $phone): string {
        $t = Account::forPhone(Phone::from($phone))->createToken('phone');
        $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();

        return $t->plainTextToken;
    };
    ($this->patient)()->get('/me')->assertOk();
    ($this->doctor)()->get('/centre')->assertOk();
    $api = function (string $token) {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        return $this->flushHeaders()->withToken($token);
    };
    [$patient, $doctor] = [$token(CALLER), $token(HOLDER)];
    $centre = "/api/v1/centres/{$this->centre->id}";
    $api($patient)->postJson("/api/v1{$this->mine}/agree", AGREED)->assertOk()->assertJsonPath('room.state', 'waits');
    $api($doctor)->getJson("{$centre}/online")->assertOk()->assertJsonPath('numbers.waiting', 1);
    $api($doctor)->postJson("{$centre}/visits/{$this->visit->id}/online/admit")->assertOk()->assertJsonPath('room.state', 'open');
    $api($doctor)->postJson("{$centre}/visits/{$this->visit->id}/online/door")->assertOk();
    $api($doctor)->postJson("{$centre}/visits/{$this->visit->id}/online/finish", ['ended' => 'enough', 'known' => 'known'])->assertOk()->assertJsonPath('room.state', 'over');
});

it('shows numbers of the month', function (): void {
    ($this->open)();
    $this->travel(8)->minutes();
    ($this->doctor)()->postJson("{$this->room}/finish", ['ended' => 'enough', 'known' => 'known']);
    $page = ($this->doctor)()->get('/centre/online')->assertOk()->viewData('page')['props'];
    expect($page['numbers'])->toBe(['waiting' => 0, 'today' => 1, 'wait' => 0, 'enough' => 100])->and($page['today'][0]['state'])->toBe('done')->and(end($page['weeks']['online']))->toBe(1)->and($page['ends'][0]['name'])->toBe('Online was enough');
});
