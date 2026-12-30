<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Refusal;
use App\Watch\Alarm;
use App\Watch\Cell;
use App\Watch\CellTalk;
use App\Watch\DutyWeek;
use App\Watch\MinuteBook;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Call;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const W_BOSS = '0820000001';
const W_HELP = '0820000002';
const W_SECOND = '0820000003';
const W_MONEY = '0820000004';

function clockAt(object $test, string $time): void
{
    $test->travelTo(new DateTimeImmutable($time, new DateTimeZone('Africa/Johannesburg')));
}

beforeEach(function (): void {
    // A Wednesday, in the middle of the night.
    clockAt($this, '2027-01-13 02:00');
    $this->boss = hqMember();
    $this->help = hqMember('hq-support', W_HELP);
    $this->second = hqMember('hq-support', W_SECOND);
    HqMember::query()->whereKey($this->help->id)->update(['name' => 'Naledi Dube']);
    HqMember::query()->whereKey($this->second->id)->update(['name' => 'Sipho Nkosi']);
    $this->plan = fn (?HqMember $a = null, ?HqMember $b = null) => DutyWeek::create(['start' => DutyWeek::current()->toDateString(), 'first_id' => ($a ?? $this->help)->id, 'second_id' => ($b ?? $this->second)->id, 'by' => 'Test']);
    // What does not belong to the test is fine: backups, disk and so on are looked at elsewhere.
    $this->minute = function (int $pages = 100, int $errors = 0, int $times = 1, bool $workers = true): void {
        foreach (range(1, $times) as $_) {
            DB::table('watch_minutes')->upsert([['minute' => now()->startOfMinute(), 'pages' => $pages, 'errors' => $errors]], ['minute'], ['pages', 'errors']);
            $this->travel(1)->minutes();
            Cache::put('beat:timer', now()->getTimestamp(), 3600);
            $workers && Cache::put('beat:workers', now()->getTimestamp(), 3600);
            $this->artisan('watch:look')->assertSuccessful();
        }
    };
    $this->open = fn (string $kind = 'errors'): ?Alarm => Alarm::query()->where('kind', $kind)->whereNull('ended_at')->first();
    $this->called = fn (string $kind = 'errors'): array => DB::table('alarm_calls')->join('alarms as a', 'a.id', '=', 'alarm_calls.alarm_id')->join('hq_members as m', 'm.id', '=', 'hq_member_id')->where('a.kind', $kind)->orderBy('alarm_calls.id')->pluck('m.name')->all();
    $this->page = fn (string $phone = W_HELP): array => at($this, $phone)->get('/hq/on-call')->assertOk()->viewData('page')['props']['page'];
});

it('wakes the first person, then the second, then all super admins, until somebody has it', function (): void {
    ($this->plan)();
    ($this->minute)(100, 20);
    expect(($this->open)())->toBeNull();
    ($this->minute)(100, 20);
    $alarm = ($this->open)();
    expect($alarm)->level->toBe('now')->words->toBe('40 of 200 pages broke')->and(($this->called)())->toBe(['Naledi Dube']);
    $letter = HqMessage::query()->where('template', 'alarm_news')->sole();
    expect($letter->values['news'])->toBe('Pages break.')->and($letter->values['link'])->toEndWith('/hq/on-call');

    ($this->minute)(100, 20, 9);
    expect(($this->called)())->toHaveCount(1);
    ($this->minute)(100, 20, 1);
    expect(($this->called)())->toBe(['Naledi Dube', 'Sipho Nkosi']);
    ($this->minute)(100, 20, 10);
    expect(($this->called)())->toBe(['Naledi Dube', 'Sipho Nkosi', 'Lindiwe Maseko']);
    // Nobody at all: once an hour, not each minute.
    ($this->minute)(100, 20, 59);
    expect(($this->called)())->toHaveCount(3);
    ($this->minute)(100, 20, 2);
    expect(($this->called)())->toHaveCount(4);

    at($this, W_SECOND)->post("/hq/on-call/{$alarm->id}/take")->assertSessionHas('message.title', 'You have it');
    ($this->minute)(100, 20, 70);
    expect(($this->called)())->toHaveCount(4)->and($alarm->refresh()->taken_by)->toBe($this->second->id);
});

it('ends by itself, tells who was woken, and wants to know what it was', function (): void {
    ($this->plan)();
    ($this->minute)(100, 20, 2);
    $alarm = ($this->open)();
    at($this, W_HELP)->post("/hq/on-call/{$alarm->id}/explain", ['words' => 'The new page was wrong.'])->assertSessionHas('message.text', 'It is not over yet. Write a note for now.');
    at($this, W_HELP)->post("/hq/on-call/{$alarm->id}/note", ['words' => 'I look at the updates.'])->assertSessionHas('message.kind', 'done');
    // The errors leave the five minutes, then five good looks in a row.
    ($this->minute)(100, 0, 8);
    expect(($this->open)())->not->toBeNull();
    ($this->minute)(100, 0, 3);
    expect(($this->open)())->toBeNull()->and(HqMessage::query()->where('template', 'alarm_news')->latest('id')->first()->values['news'])->toBe('it works again (Pages break).');

    $page = ($this->page)();
    expect(array_column($page['open'], 'kind'))->not->toContain('errors')->and($page['toExplain'][0])->title->toBe('Pages break')->and(array_column($page['toExplain'][0]['notes'], 'words'))->toBe(['I look at the updates.', 'sees that it works again']);
    at($this, W_HELP)->from('/hq/on-call')->post("/hq/on-call/{$alarm->id}/explain", ['words' => 'short'])->assertSessionHasErrors('words');
    at($this, W_HELP)->post("/hq/on-call/{$alarm->id}/explain", ['words' => 'A new report broke. We took it back.'])->assertSessionHas('message.kind', 'done');
    at($this, W_SECOND)->post("/hq/on-call/{$alarm->id}/explain", ['words' => 'Something else, says another one.'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->page)())->toExplain->toBe([])->and(($this->page)()['past'][0]['lesson'])->toBe('A new report broke. We took it back.');
    at($this, W_HELP)->post("/hq/on-call/{$alarm->id}/take")->assertSessionHas('message.text', 'It is over already.');
});

it('does not wake anybody for five errors in a thousand, for one bad minute, or for what can wait until the morning', function (): void {
    ($this->plan)();
    ($this->minute)(1000, 5, 3);
    ($this->minute)(100, 0, 6);
    ($this->minute)(20, 4);
    expect(Alarm::query()->where('kind', 'errors')->count())->toBe(0);

    // There is no backup in this test. That is said at 08:00, and not at two at night.
    expect(($this->open)('backup'))->level->toBe('day')->and(($this->called)('backup'))->toBe([]);
    clockAt($this, '2027-01-13 07:58');
    ($this->minute)();
    expect(($this->called)('backup'))->toBe([]);
    ($this->minute)(100, 0, 2);
    expect(($this->called)('backup'))->toBe(['Naledi Dube']);
    clockAt($this, '2027-01-13 12:01');
    ($this->minute)();
    expect(($this->called)('backup'))->toHaveCount(2);
});

it('calls when the workers stand still, without the workers', function (): void {
    ($this->plan)();
    ($this->minute)(100, 0, 1);
    Queue::fake();
    ($this->minute)(100, 0, 6, workers: false);
    expect(($this->open)('workers'))->not->toBeNull()->and(($this->called)('workers'))->toBe(['Naledi Dube'])
        ->and(HqMessage::query()->where('about', 'alarm:'.($this->open)('workers')->id)->sole()->state)->not->toBe('waiting');
    Queue::assertNothingPushed();
});

it('goes on to the next person at once when the message does not go out', function (): void {
    ($this->plan)();
    config(['platform.demo' => false]);
    ($this->minute)(100, 20, 2);
    expect(($this->called)())->toBe(['Naledi Dube']);
    ($this->minute)(100, 20, 2);
    expect(($this->called)())->toBe(['Naledi Dube', 'Sipho Nkosi', 'Lindiwe Maseko'])->and(DB::table('alarm_calls')->where('went_out', true)->count())->toBe(0);
    expect(($this->page)()['open'][0]['calls'][0]['arrived'])->toBeFalse();
});

it('goes to all super admins when nobody is planned, or who was planned has left', function (): void {
    ($this->minute)(100, 20, 2);
    expect(($this->called)())->toBe(['Lindiwe Maseko']);
    Alarm::query()->update(['ended_at' => now()]);
    ($this->plan)();
    $this->help->update(['ended_at' => now()]);
    expect(DutyWeek::people()[0])->toBeNull()->and(($this->page)(W_SECOND)['now'])->first->toBeNull()->second->toBe('Sipho Nkosi');
});

it('plans weeks from Monday 08:00, with two different people who may do it', function (): void {
    $plan = fn (string $week, ?string $a, ?string $b, string $by = W_BOSS) => at($this, $by)->from('/hq/on-call')->put("/hq/on-call/weeks/{$week}", ['first' => $a, 'second' => $b]);
    $money = hqMember('hq-finance', W_MONEY);
    $plan('2027-01-11', $this->help->id, $this->second->id)->assertSessionHas('message.kind', 'done');
    $plan('2027-01-18', $this->second->id, null)->assertSessionHas('message.kind', 'done');
    $plan('2027-01-18', $this->help->id, $this->help->id)->assertSessionHas('message.kind', 'stopped');
    $plan('2027-01-18', $money->id, null)->assertSessionHas('message.kind', 'stopped');
    $plan('2027-01-19', $this->help->id, null)->assertSessionHas('message.kind', 'stopped');
    $plan('2027-01-04', $this->help->id, null)->assertSessionHas('message.kind', 'stopped');
    $plan('2027-05-03', $this->help->id, null)->assertSessionHas('message.kind', 'stopped');
    $plan('2027-01-25', null, null)->assertSessionHasErrors('first');
    $plan('2027-01-25', $this->help->id, null, W_HELP)->assertForbidden();
    at($this, W_MONEY)->get('/hq/on-call')->assertForbidden();
    expect(array_column(array_slice(($this->page)()['weeks'], 0, 3), 'first'))->toBe(['Naledi Dube', 'Sipho Nkosi', null]);

    clockAt($this, '2027-01-18 07:59');
    expect(DutyWeek::people()[0]->name)->toBe('Naledi Dube');
    clockAt($this, '2027-01-18 08:00');
    expect(DutyWeek::people()[0]->name)->toBe('Sipho Nkosi')->and(DutyWeek::people()[1])->toBeNull();
});

it('sends a test alarm that is over when somebody takes it, and the launch list knows', function (): void {
    ($this->plan)();
    at($this, W_BOSS)->post('/hq/on-call/test')->assertSessionHas('message.kind', 'done');
    at($this, W_BOSS)->post('/hq/on-call/test')->assertSessionHas('message.kind', 'stopped');
    $test = ($this->open)('test');
    expect(($this->called)('test'))->toBe(['Naledi Dube'])->and(HqMessage::query()->where('about', "alarm:{$test->id}")->sole()->values['news'])->toBe('Test alarm. Nothing is broken.');
    $launch = fn (): bool => collect(at($this, W_BOSS)->get('/hq/launch')->viewData('page')['props']['page']['checks'] ?? data_get(at($this, W_BOSS)->get('/hq/launch')->viewData('page')['props'], 'checks'))->firstWhere('key', 'oncall')['done'];
    expect($launch())->toBeFalse();
    $this->travel(4)->minutes();
    at($this, W_HELP)->post("/hq/on-call/{$test->id}/take")->assertSessionHas('message.title', 'We can reach you');
    expect(($this->open)('test'))->toBeNull()->and($launch())->toBeTrue()->and(($this->page)())->toExplain->toBe([])->answered->toBe(4)->perWeek->toBe(0);
});

it('counts pages of everybody but not of machines, and never rounds up', function (): void {
    $book = app(MinuteBook::class);
    Route::get('/breaks', fn () => throw new RuntimeException('broken'));
    $this->get('/sign-in');
    $this->get('/breaks')->assertStatus(500);
    $this->get('/up');
    $this->get('/pulse');
    $this->travel(1)->minutes();
    $book->keep();
    expect($book->sum(3))->toMatchArray(['pages' => 2, 'errors' => 1]);
    // Twice changes nothing.
    $book->keep();
    expect($book->sum(3)['pages'])->toBe(2);

    // Ten minutes since the first one: one was bad, and in some nobody looked.
    $this->travel(9)->minutes();
    $good = ($this->page)()['good'];
    expect($good)->minutes->toBe(10)->bad->toBe(1)->missing->toBe(9)->and($good['share'])->toEqual(0);
});

it('says to a service outside only yes or no', function (): void {
    $this->get('/pulse')->assertStatus(503)->assertExactJson(['works' => false]);
    Cache::put('beat:timer', now()->getTimestamp(), 3600);
    Cache::put('beat:workers', now()->getTimestamp(), 3600);
    $this->get('/pulse')->assertOk()->assertExactJson(['works' => true])->assertCookieMissing('laravel_session');
    $this->travel(6)->minutes();
    $this->get('/pulse')->assertStatus(503);
});

describe('other cells', function (): void {
    beforeEach(function (): void {
        $this->cell = Cell::create(['name' => 'za-2', 'title' => 'Cape Town 2', 'address' => 'https://za2.test', 'secret' => str_repeat('ab', 32)]);
        $this->said = [...app(CellTalk::class)->own(), 'used' => 40, 'at' => now()->getTimestamp()];
        $this->send = function (array $what, string $path = '/api/cells/beat', ?string $secret = null, ?int $time = null, string $from = 'za-2') {
            $body = json_encode($what, JSON_THROW_ON_ERROR);
            $time = (string) ($time ?? now()->getTimestamp());

            return $this->call('POST', $path, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_CELL' => $from, 'HTTP_X_TIME' => $time, 'HTTP_X_SIGN' => CellTalk::sign($secret ?? str_repeat('ab', 32), $from, $path, $time, $body)], content: $body);
        };
    });

    it('hears only a cell that has the secret, now, and not an old letter again', function (): void {
        ($this->send)($this->said, secret: str_repeat('cd', 32))->assertForbidden();
        ($this->send)($this->said, from: 'za-9')->assertForbidden();
        ($this->send)($this->said, time: now()->getTimestamp() - 200)->assertForbidden();
        $this->postJson('/api/cells/beat', $this->said)->assertForbidden();
        ($this->send)([...$this->said, 'used' => 'many'])->assertUnprocessable();
        expect($this->cell->refresh()->seen_at)->toBeNull();
        ($this->send)($this->said)->assertOk();
        expect($this->cell->refresh()->report['used'])->toBe(40);
        ($this->send)([...$this->said, 'used' => 1, 'at' => $this->said['at'] - 30])->assertOk();
        expect($this->cell->refresh()->report['used'])->toBe(40);
    });

    it('raises an alarm when it is silent, and tells the others each minute how it goes', function (): void {
        Http::fake(['*' => Http::response(['heard' => true])]);
        ($this->plan)();
        ($this->send)($this->said);
        ($this->minute)(100, 0, 4);
        expect(($this->open)('cell'))->toBeNull();
        ($this->minute)(100, 0, 2);
        expect(($this->open)('cell'))->about->toBe('za-2')->words->toBe('Cape Town 2 is silent')->and(($this->called)('cell'))->toBe(['Naledi Dube']);
        Http::assertSent(fn (Call $c): bool => $c->url() === 'https://za2.test/api/cells/beat' && $c->hasHeader('X-Cell', 'za-1')
            && $c->header('X-Sign')[0] === CellTalk::sign(str_repeat('ab', 32), 'za-1', '/api/cells/beat', $c->header('X-Time')[0], $c->body()) && ! str_contains($c->body(), 'Naledi'));
        expect(($this->page)()['cells'][1])->state->toBe('silent');
        // Taken off the list: there is nothing to wait for.
        at($this, W_BOSS)->post('/hq/cells/za-2/remove', ['why' => 'It moved to another place'])->assertSessionHas('message.kind', 'done');
        ($this->minute)();
        expect(($this->open)('cell'))->toBeNull();
    });

    it('goes on when no other cell can be reached', function (): void {
        Http::fake(fn () => throw new ConnectionException('nobody there'));
        ($this->minute)();
        expect(app(CellTalk::class)->speak())->toBe(0);
    });

    it('shows people the way to the cell where they work, and says only yes or no', function (): void {
        $centre = openCentre('Sunrise', '0821234567');
        $index = Phone::from('0821234567')->index();
        ($this->send)(['phone' => $index], '/api/cells/works')->assertOk()->assertExactJson(['works' => true]);
        ($this->send)(['phone' => Phone::from('0829999999')->index()], '/api/cells/works')->assertExactJson(['works' => false]);
        ($this->send)(['phone' => $index], '/api/cells/works', secret: str_repeat('cd', 32))->assertForbidden();

        Http::fake(['*/api/cells/works' => Http::response(['works' => true, 'address' => 'https://evil.example'])]);
        // It has never been heard, so it is not asked.
        at($this, '0829999999')->get('/start')->assertRedirect('/me');
        Http::assertNothingSent();
        ($this->send)($this->said);
        at($this, '0829999999')->get('/start')->assertOk()->assertInertia(fn ($p) => $p->component('Places')->where('elsewhere', [['title' => 'Cape Town 2', 'address' => 'https://za2.test']]));
        at($this, '0829999999')->get('/start');
        Http::assertSentCount(1);
    });

    it('lets no centre in when it is full, and says where there is room', function (): void {
        config(['platform.cell_room' => 1]);
        openCentre('One', '0821234567');
        Centre::query()->sole()->replicate(['locked_key'])->fill(['name' => 'Practice', 'practice_of' => Centre::query()->sole()->id, 'locked_key' => 'x']);
        expect(fn () => openCentre('Two', '0821234568'))->toThrow(Refusal::class, 'This cell is full. Prepare the next one first, page Cells.');
        ($this->send)($this->said);
        ($this->send)([...$this->said, 'test' => true, 'at' => $this->said['at'] + 1]);
        expect(fn () => openCentre('Two', '0821234568'))->toThrow(Refusal::class, 'Prepare the next one first');
        ($this->send)([...$this->said, 'room' => 1000, 'at' => $this->said['at'] + 2]);
        expect(fn () => openCentre('Two', '0821234568'))->toThrow(Refusal::class, 'Open the centre in Cape Town 2, at https://za2.test.');
    });

    it('is added with a secret that is shown once, by a super admin only', function (): void {
        $add = fn (array $more = [], string $by = W_BOSS) => at($this, $by)->from('/hq/cells')->post('/hq/cells', ['name' => 'za-3', 'title' => 'Durban', 'address' => 'https://za3.example', ...$more]);
        $add(by: W_HELP)->assertForbidden();
        $add(['address' => 'https://za3.example/page'])->assertSessionHasErrors('address');
        $add(['address' => 'file:///etc/passwd'])->assertSessionHasErrors('address');
        $add(['name' => 'ZA 3'])->assertSessionHasErrors('name');
        $add(['secret' => 'short'])->assertSessionHasErrors('secret');
        $add(['name' => 'za-1'])->assertSessionHas('message.kind', 'stopped');
        $word = $add()->assertSessionHas('message.kind', 'done')->getSession()->get('cell_secret')['word'];
        expect($word)->toHaveLength(64)->and(Cell::query()->find('za-3')->secret)->toBe($word)->and(DB::table('cells')->where('name', 'za-3')->value('secret'))->not->toContain($word);
        expect(json_encode(at($this, W_BOSS)->get('/hq/cells')->assertOk()->viewData('page')['props']['cells']))->not->toContain($word);
        $add(['name' => 'za-4', 'secret' => $word])->assertSessionMissing('cell_secret');
        // Outside of tests the framework asks for the mark of a form.
        $this->withoutMiddleware(PreventRequestForgery::class);
        app()->detectEnvironment(fn () => 'production');
        $add(['name' => 'za-5', 'address' => 'http://za5.example'])->assertSessionHasErrors('address');
    });

    it('gives the update tool a list with the test cell, and leaves out who is silent', function (): void {
        ($this->send)([...$this->said, 'test' => true, 'version' => '2027.2']);
        Artisan::call('cells:list');
        expect(json_decode(Artisan::output(), true))->toBe([['name' => 'za-1', 'version' => 'development', 'country' => 'ZA', 'zone' => 'Africa/Johannesburg'], ['name' => 'za-2', 'version' => '2027.2', 'test' => true, 'country' => 'ZA', 'zone' => 'Africa/Johannesburg']]);
        $this->travel(10)->minutes();
        Artisan::call('cells:list');
        expect(json_decode(Artisan::output(), true))->toHaveCount(1);
    });
});

it('has a made-up day for test systems', function (): void {
    $this->artisan('demo:watch', ['phone' => W_HELP, 'second' => W_SECOND])->assertSuccessful();
    $this->artisan('demo:watch', ['phone' => W_HELP, 'second' => W_SECOND])->assertSuccessful();
    $page = ($this->page)();
    expect($page['open'])->toHaveCount(1)->and($page['cells'])->toHaveCount(5)->and($page['good']['share'])->toBeGreaterThan(99.0)->and($page['kinds'])->not->toBe([]);
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('demo:watch', ['phone' => W_HELP, 'second' => W_SECOND])->assertFailed();
});
