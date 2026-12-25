<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Diary\Visit;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Queue\Place;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Ways\VisitWay;
use App\Ways\WayMark;
use App\Ways\WayProof;
use App\Ways\WayRules;
use App\Ways\WayVersion;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const WAY_OWNER = '0821234611';
const WAY_DESK = '0821234612';
const WAY_NURSE = '0821234613';
const WAY_MANAGER = '0821234614';

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo(new DateTimeImmutable('2027-01-05 08:50', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => WAY_OWNER]);
    $this->centre = Centre::query()->sole();
    $this->inside = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->inside)(function (): void {
        Place::query()->delete();
        Visit::query()->update(['state' => 'booked', 'arrived_at' => null, 'inside_at' => null, 'done_at' => null]);

        foreach ([[WAY_DESK, 'Zodwa Sithole', 'receptionist'], [WAY_NURSE, 'Anna Botha', 'nurse'], [WAY_MANAGER, 'Peter Smit', 'practice-manager']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], StaffMember::query()->firstOrFail());
        }

        $this->visits = Patient::query()->orderBy('file_number')->pluck('id')->map(fn (string $id): string => Visit::query()->where('patient_id', $id)->oldest('starts_at')->firstOrFail()->id)->all();
    });
    $this->go = fn (string $method, string $path, array $data = [], string $phone = WAY_OWNER) => at($this, $phone, $this->centre)->from('/centre')->{$method}("/centre{$path}", $data);
    $this->turn = function (string $state): void {
        Update::query()->updateOrCreate(['key' => 'own-steps'], ['state' => $state, 'percent' => 0, 'first' => [$this->centre->id], 'started_at' => now(), 'step_at' => now()]);
    };
    ($this->turn)('running');
    $this->own = fn (string $id, string $part, array $more = []): array => ['id' => $id, 'key' => null, 'title' => ucfirst($id), 'note' => '', 'part' => $part, 'who' => 'any', 'must' => true, ...$more];
    $this->ready = fn (string $key, string $part, array $more = []): array => ['id' => $key, 'key' => $key, 'part' => $part, 'who' => 'any', ...$more];
    /** Locked steps, with others between them. */
    $this->list = fn (array $before = [], array $with = [], array $after = []): array => [($this->ready)('identity', 'before'), ($this->ready)('allergies', 'before'), ...$before, ($this->ready)('explain', 'with'), ...$with, ($this->ready)('note', 'after'), ...$after];
    $this->save = fn (array $steps, array $more = [], string $phone = WAY_OWNER) => ($this->go)('post', '/steps', ['name' => 'Doctor visit', 'services' => [], 'steps' => $steps, 'then' => 'start', ...$more], $phone);
    $this->arrives = fn (int $i = 0) => ($this->go)('post', "/visits/{$this->visits[$i]}/step", ['to' => 'arrived']);
    $this->step = fn (string $step, array $said = [], string $phone = WAY_OWNER, int $i = 0, string $what = 'done') => ($this->go)('post', "/visits/{$this->visits[$i]}/steps/{$step}/{$what}", ['key' => (string) str()->uuid(), ...$said], $phone);
    $this->to = fn (string $to, int $i = 0) => ($this->go)('post', "/visits/{$this->visits[$i]}/step", ['to' => $to]);
    $this->way = fn (int $i = 0, string $phone = WAY_OWNER): array => ($this->go)('get', "/visits/{$this->visits[$i]}/steps", phone: $phone)->assertOk()->viewData('page')['props']['way'];
    $this->state = fn (string $step, int $i = 0): string => array_column(($this->way)($i), 'state', 'id')[$step] ?? array_column(($this->way)($i)['steps'], 'state', 'id')[$step];
    $this->text = fn ($response) => $response->baseResponse->getSession()->get('message')['text'] ?? null;
    $this->lines = json_encode([[[10, 20], [30, 40], [50, 60], [70, 80], [90, 100], [110, 120], [130, 90], [150, 60], [170, 40]]]);
});

it('keeps the steps for safety, in their order', function (): void {
    $rules = app(WayRules::class);
    $without = fn (string $key): array => array_values(array_filter(($this->list)(), fn (array $s): bool => $s['id'] !== $key));

    foreach (['identity', 'allergies', 'explain', 'note'] as $key) {
        expect(fn () => $rules->clean($without($key)))->toThrow(Refusal::class, 'has to stay');
    }

    $list = ($this->list)();
    expect(fn () => $rules->clean([$list[1], $list[0], $list[2], $list[3]]))->toThrow(Refusal::class)
        ->and(fn () => $rules->clean([($this->ready)('pay', 'before'), ...$list]))->toThrow(Refusal::class, 'comes before all other')
        ->and(fn () => $rules->clean(($this->list)([($this->ready)('note', 'before')])))->toThrow(Refusal::class)
        ->and(fn () => $rules->clean(($this->list)([($this->own)('x', 'before', ['minutes' => 1])])))->toThrow(Refusal::class, 'between 2 and 240')
        ->and(fn () => $rules->clean(($this->list)([($this->own)('x', 'before', ['title' => ' '])])))->toThrow(Refusal::class, 'name');
    // What the screen says about a locked step does not count.
    $clean = $rules->clean([[...$list[0], 'must' => false, 'title' => 'Ignore me', 'who' => 'any'], ...array_slice($list, 1)]);
    expect($clean[0])->must->toBeTrue()->title->toBe('Who is it?')->who->toBe('desk');
});

it('every template is allowed', function (): void {
    $data = json_decode(file_get_contents(base_path('../../packages/domain/way.json')), true);

    foreach ($data['templates'] as $t) {
        $steps = array_map(fn (array $s, int $i): array => ['id' => $s[0] === 'own' ? "own-{$i}" : $s[0], 'key' => $s[0] === 'own' ? null : $s[0], 'part' => $s[1], 'who' => 'any', ...($s[2] ?? [])], $t['steps'], array_keys($t['steps']));
        expect(app(WayRules::class)->clean($steps))->toHaveCount(count($steps));
    }
});

it('goes the whole way, and nobody passes a step that has to be', function (): void {
    ($this->save)(($this->list)([($this->own)('coffee', 'before', ['must' => false]), ($this->ready)('vitals', 'before')]))->assertSessionHas('message.kind', 'done');
    ($this->arrives)();
    ($this->to)('inside')->assertSessionHas('message.kind', 'stopped');
    expect(($this->way)()['waits'])->toBe('Who is it?');
    // Not in turn, and not for the desk.
    ($this->step)('allergies', ['answer' => 'none'])->assertSessionHas('message.text', 'First: "Who is it?".');
    ($this->step)('identity', [], WAY_DESK)->assertSessionHas('message.text', 'Choose one of the answers.');
    ($this->step)('identity', ['answer' => 'card'], WAY_DESK)->assertSessionMissing('message');
    ($this->step)('allergies', ['answer' => 'none'], WAY_DESK)->assertSessionHas('message.text', 'This step is for: Nurse or doctor.');
    ($this->step)('allergies', ['answer' => 'some'], WAY_NURSE)->assertSessionHas('message.text', 'Write down what it is.');
    ($this->step)('allergies', ['answer' => 'some', 'words' => 'Penicillin'], WAY_NURSE);
    // The desk sees that it was asked, not what was said.
    $read = fn (string $phone) => array_column(($this->way)(0, $phone)['steps'], 'mark', 'id')['allergies'];
    expect($read(WAY_NURSE)['words'])->toBe('Penicillin')->and($read(WAY_DESK))->words->toBeNull()->answer->toBeNull()->by->toBe('Anna Botha')
        ->and(($this->inside)(fn () => DB::table('way_marks')->whereNotNull('words')->value('words')))->not->toContain('Penicillin');
    // Values are written in their own place, never ticked.
    ($this->step)('vitals', [], WAY_NURSE)->assertSessionHas('message.text', 'This is done by itself when values are written down.');
    $patient = ($this->inside)(fn () => Visit::query()->findOrFail($this->visits[0])->patient_id);
    ($this->go)('post', "/patients/{$patient}/vitals", ['key' => (string) str()->uuid(), 'pulse' => '72'], WAY_NURSE);
    ($this->to)('inside')->assertSessionMissing('message');
    expect(array_column(($this->way)()['steps'], 'state', 'id'))->toMatchArray(['vitals' => 'done', 'coffee' => 'open']);
    ($this->to)('done')->assertSessionHas('message.kind', 'stopped');
    ($this->step)('explain', ['answer' => 'agreed'], WAY_NURSE);
    ($this->to)('done')->assertSessionMissing('message');
    expect(($this->way)())->finished->toBeFalse()->next->toBe('note');
    $board = ($this->go)('get', '/steps')->viewData('page')['props'];
    expect($board['rows'][0])->next->toBe('Sign the note')->state->toBe('done');
});

it('leaves out only with a reason, and the locked ones only by care', function (): void {
    ($this->save)(($this->list)([($this->own)('coffee', 'before')]));
    ($this->arrives)();
    ($this->step)('identity', ['why' => 'Unconscious'], WAY_DESK, 0, 'skip')->assertSessionHas('message.text', 'Only a nurse or a doctor can leave this one out.');
    ($this->step)('identity', ['why' => ''], WAY_NURSE, 0, 'skip')->assertSessionHasErrors('why');
    ($this->step)('identity', ['why' => 'Unconscious, no papers'], WAY_NURSE, 0, 'skip');
    ($this->step)('allergies', ['answer' => 'none'], WAY_NURSE);
    ($this->step)('coffee', ['why' => 'No water today'], WAY_DESK, 0, 'skip');
    ($this->to)('inside')->assertSessionMissing('message');
    $page = ($this->go)('get', '/steps')->viewData('page')['props'];
    expect($page['numbers'])->skipped->toBe(2)->safety->toBe(1)
        ->and(($this->inside)(fn () => DB::table('activities')->where('action', 'way.safety_skipped')->count()))->toBe(1);
    // A wrong tap: the line stays, a new one is added.
    ($this->step)('coffee', ['why' => 'Wrong person'], WAY_NURSE, 0, 'back')->assertSessionHas('message.kind', 'stopped');
    ($this->step)('coffee', ['why' => 'Wrong person'], WAY_MANAGER, 0, 'back')->assertSessionHas('message.kind', 'done');
    expect(($this->inside)(fn () => WayMark::query()->where('step', 'coffee')->pluck('kind')->all()))->toBe(['skipped', 'back']);
    ($this->inside)(function (): void {
        expect(fn () => DB::transaction(fn () => WayMark::query()->toBase()->update(['kind' => 'done'])))->toThrow(QueryException::class);
    });
});

it('never holds up somebody who cannot wait', function (): void {
    ($this->save)(($this->list)([($this->ready)('pay', 'before')]));
    ($this->arrives)();
    $place = ($this->inside)(fn () => Place::query()->sole()->id);
    ($this->go)('put', "/queue/{$place}/urgency", ['urgency' => 'now', 'because' => 'Chest pain'])->assertSessionDoesntHaveErrors();
    expect(($this->way)()['urgent'])->toBeTrue();
    ($this->to)('inside')->assertSessionMissing('message');
    // In any order, because every second counts.
    ($this->step)('explain', ['answer' => 'agreed'])->assertSessionMissing('message');
    ($this->to)('done')->assertSessionMissing('message');
});

it('counts a new version only for who arrives after it', function (): void {
    ($this->save)(($this->list)());
    ($this->arrives)(0);
    $way = ($this->inside)(fn () => WayVersion::query()->sole()->way_id);
    ($this->go)('put', "/steps/{$way}", ['name' => 'Doctor visit', 'services' => [], 'steps' => ($this->list)([($this->own)('coffee', 'before')])])->assertSessionHas('message.title', 'Saved as a draft');
    ($this->arrives)(1);
    expect(($this->way)(1)['number'])->toBe(1);
    ($this->go)('post', "/steps/{$way}/start")->assertSessionHas('message.kind', 'done');
    ($this->arrives)(2);
    expect(($this->way)(2)['number'])->toBe(2)->and(($this->way)(0)['number'])->toBe(1);
    // Back to the first one: as a new version, so the history stays in one line.
    $first = ($this->inside)(fn () => WayVersion::query()->where('number', 1)->sole()->id);
    ($this->go)('post', "/steps/{$way}/versions/{$first}")->assertSessionHas('message.kind', 'done');
    ($this->go)('post', "/steps/{$way}/start");
    ($this->arrives)(3);
    expect(($this->way)(3)['number'])->toBe(3)->and(($this->way)(3)['steps'])->toHaveCount(4)
        ->and(($this->inside)(fn () => WayVersion::query()->orderBy('number')->pluck('state')->all()))->toBe(['old', 'old', 'live']);
    ($this->go)('post', "/steps/{$way}/stop")->assertSessionHas('message.kind', 'done');
    ($this->arrives)(4);
    ($this->go)('get', "/visits/{$this->visits[4]}/steps")->assertNotFound();
});

it('lets the manager prepare and the owner decide', function (): void {
    ($this->save)(($this->list)(), ['then' => 'start'], WAY_MANAGER)->assertSessionHas('message.text', 'Only the owner can say from when it counts.');
    ($this->save)(($this->list)(), ['then' => 'ask'], WAY_MANAGER)->assertSessionHas('message.title', 'The owner is asked');
    $way = ($this->inside)(fn () => WayVersion::query()->sole()->way_id);
    expect(($this->go)('get', '/steps')->viewData('page')['props']['asked'])->toBe(1);
    ($this->go)('post', "/steps/{$way}/not-yet", ['why' => 'No'], WAY_MANAGER)->assertSessionHasErrors('why');
    ($this->go)('post', "/steps/{$way}/not-yet", ['why' => 'Add the bill'])->assertSessionHas('message.kind', 'done');
    expect(($this->go)('get', "/steps/{$way}", phone: WAY_MANAGER)->viewData('page')['props']['way']['answer'])->toBe('Add the bill');
    ($this->go)('get', '/steps/new', phone: WAY_DESK)->assertForbidden();
    // Two ways for the same visits would leave it to chance.
    ($this->go)('post', "/steps/{$way}/start");
    ($this->save)(($this->list)(), ['name' => 'Another one'])->assertSessionHas('message.kind', 'stopped');
});

it('takes a signature, a photo with a yes, and a place that is forgotten', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'way').'.png';
    imagepng(imagecreatetruecolor(300, 200), $file);
    $photo = fn (): UploadedFile => new UploadedFile($file, 'x.png', 'image/png', null, true);
    ($this->save)(($this->list)([($this->ready)('consent', 'before', ['photo' => 'person', 'place' => true])]));
    ($this->arrives)();
    ($this->step)('identity', ['answer' => 'card']);
    ($this->step)('allergies', ['answer' => 'none']);
    ($this->step)('consent')->assertSessionHas('message.text', 'Write down what the person agrees to.');
    $sign = ['words' => 'Small cut to let the pus out', 'signer' => 'Sipho Khumalo', 'as' => 'patient', 'lines' => $this->lines];
    ($this->step)('consent', ['words' => 'x'])->assertSessionHas('message.text', 'This step needs a signature.');
    ($this->step)('consent', [...$sign, 'lines' => '[[[1,1]]]'])->assertSessionHas('message.text', 'This is not a signature yet. Please sign again.');
    ($this->step)('consent', $sign)->assertSessionHas('message.kind', 'stopped');
    ($this->step)('consent', [...$sign, 'picture' => $photo(), 'lat' => -26.2, 'long' => 27.9])->assertSessionMissing('message');
    $response = ($this->go)('get', "/visits/{$this->visits[0]}/steps");
    expect($response->headers->get('Permissions-Policy'))->toContain('geolocation=(self)');
    $mark = array_column($response->viewData('page')['props']['way']['steps'], 'mark', 'id')['consent'];
    expect($mark['signature'])->name->toBe('Sipho Khumalo')->text->toBe('Consent for a treatment. Small cut to let the pus out')->and($mark['spot'])->toBeTrue();
    ($this->go)('get', "/visits/{$this->visits[0]}/steps/photos/{$mark['photo']}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    ($this->go)('get', "/visits/{$this->visits[0]}/steps/photos/{$mark['photo']}", phone: WAY_DESK)->assertForbidden();
    $this->travel(91)->days();
    $this->artisan('ways:forget')->assertSuccessful();
    ($this->inside)(fn () => expect(WayProof::query()->sole())->spot->toBeNull()->signature->not->toBeNull());
});

it('lets no child sign, and takes no photo of one', function (): void {
    ($this->save)(($this->list)([($this->ready)('consent', 'before', ['photo' => 'person'])]));
    ($this->arrives)();
    ($this->inside)(fn () => Visit::query()->findOrFail($this->visits[0])->patient->update(['birth_date' => '2020-01-01']));
    ($this->step)('identity', ['answer' => 'other']);
    ($this->step)('allergies', ['answer' => 'none']);
    $sign = ['words' => 'Injection', 'signer' => 'Nomsa Khumalo', 'lines' => $this->lines];
    ($this->step)('consent', [...$sign, 'as' => 'patient', 'witness' => 'Anna'])->assertSessionHas('message.text', 'This patient is a child. A parent or guardian signs.');
    $file = tempnam(sys_get_temp_dir(), 'way').'.png';
    imagepng(imagecreatetruecolor(300, 200), $file);
    ($this->step)('consent', [...$sign, 'as' => 'parent', 'picture' => new UploadedFile($file, 'x.png', 'image/png', null, true)])->assertSessionHas('message.text', 'No photo of a child. Write down who of you has seen it.');
    ($this->step)('consent', [...$sign, 'as' => 'parent', 'witness' => 'Anna Botha'])->assertSessionMissing('message');
});

it('counts one tap once, and shows what is late', function (): void {
    ($this->save)(($this->list)([($this->own)('coffee', 'before', ['minutes' => 10])]));
    ($this->arrives)();
    $key = (string) str()->uuid();
    ($this->step)('identity', ['answer' => 'card', 'key' => $key]);
    ($this->step)('identity', ['answer' => 'known', 'key' => $key])->assertSessionMissing('message');
    expect(($this->inside)(fn () => WayMark::query()->count()))->toBe(1);
    ($this->step)('allergies', ['answer' => 'none']);
    $this->travel(12)->minutes();
    $row = ($this->go)('get', '/steps')->viewData('page')['props']['rows'][0];
    expect($row)->next->toBe('Coffee')->minutes->toBe(12)->late->toBeTrue();
    ($this->step)('coffee');
    expect(($this->inside)(fn () => WayMark::query()->where('step', 'coffee')->sole()->took))->toBe(12);
});

it('changes nothing for a centre that never touches it, or without the update', function (): void {
    ($this->arrives)();
    ($this->to)('inside')->assertSessionMissing('message');
    ($this->to)('done')->assertSessionMissing('message');
    expect(($this->inside)(fn () => VisitWay::query()->count()))->toBe(0);
    ($this->save)(($this->list)());
    ($this->arrives)(1);
    ($this->turn)('back');
    ($this->go)('get', '/steps')->assertNotFound();
    ($this->go)('get', "/visits/{$this->visits[1]}/steps")->assertNotFound();
    expect(($this->go)('get', "/visits/{$this->visits[1]}")->viewData('page')['props']['steps'])->toBeNull();
    // Nobody is held up by steps that nobody can see.
    ($this->to)('inside', 1)->assertSessionMissing('message');
});

it('gives the care app the same steps with the same rules', function (): void {
    ($this->save)(($this->list)());
    ($this->arrives)();
    app()->forgetScopedInstances();
    $t = Account::forPhone(Phone::from(WAY_NURSE))->createToken('phone');
    $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
    app('auth')->forgetGuards();
    $base = "/api/v1/centres/{$this->centre->id}";
    $steps = "{$base}/visits/{$this->visits[0]}/steps";
    $call = $this->withToken($t->plainTextToken);
    $call->getJson("{$base}/steps")->assertOk()->assertJsonPath('rows.0.next', 'Who is it?');
    $call->getJson("{$base}/visits/{$this->visits[0]}")->assertOk()->assertJsonPath('steps.of', 4);
    $call->postJson("{$steps}/allergies/done", ['key' => (string) str()->uuid(), 'answer' => 'none'])->assertConflict()->assertJsonPath('message.text', 'First: "Who is it?".');
    $call->postJson("{$steps}/identity/done", ['key' => (string) str()->uuid(), 'answer' => 'card'])->assertOk()->assertJsonPath('way.next', 'allergies');
    $call->postJson("{$steps}/identity/back", ['key' => (string) str()->uuid(), 'why' => 'Wrong tap'])->assertOk()->assertJsonPath('way.next', 'identity');
    $call->postJson("{$steps}/identity/skip", ['key' => (string) str()->uuid(), 'why' => 'Unconscious'])->assertOk()->assertJsonPath('way.steps.0.state', 'skipped');
});
