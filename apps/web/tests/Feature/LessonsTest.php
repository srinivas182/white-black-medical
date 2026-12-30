<?php

declare(strict_types=1);

use App\Booking\BookingSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Library\LibraryItem;
use App\Library\StarterSet;
use App\Quality\CheckList;
use App\Quality\RoundDesk;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\Updates;
use App\Ways\Way;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const LES_ONE = '0821980001';
const LES_TWO = '0821980002';
const LES_WARD = '0821980003';
const LES_NURSE = '0821980004';
const LES_HQ = '0820000001';
const LES_HQ2 = '0820000002';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->switch = function (string $key, bool $on): void {
        Update::query()->updateOrCreate(['key' => $key], ['state' => $on ? 'done' : 'back', 'percent' => $on ? 100 : 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app(Updates::class)->forget();
    };
    array_map(fn (string $k) => ($this->switch)($k, true), ['library', 'lessons', 'own-steps', 'quality', 'reports', 'online-booking']);
    $this->artisan('demo:centre', ['phone' => LES_ONE, 'name' => 'Sunrise'])->assertSuccessful();
    $this->one = Centre::query()->sole();
    $this->two = openCentre('Hillside', LES_TWO);
    hqMember('hq-super-admin', LES_HQ);
    hqMember('hq-support', LES_HQ2);
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->one)->id, $work);
    };
    ($this->in)(function (): void {
        $me = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
        app(Team::class)->invite(Phone::from(LES_NURSE), 'Zodwa Sithole', ['nurse'], $me);
        StaffMember::query()->update(['status' => 'active']);
        $this->lists = array_map(fn (string $n): string => app(RoundDesk::class)->list(null, $n, 'ticks', ['The printer has paper', 'The screen is on'], 7, true)->id, ['Front desk', 'Back room']);
    });
    $this->as = fn (string $who = LES_ONE, ?Centre $c = null): object => at($this, $who, $c ?? $this->one)->from('/centre/library');
    $this->tell = fn (array $said = [], string $who = LES_ONE) => ($this->as)($who)->post('/centre/library/lesson', ['title' => 'Quiet hour', 'topic' => 'waiting', 'about' => 'The room was full every day at noon.', 'did' => 'We keep two times before lunch free.', 'after' => 'The afternoon begins on time.', 'known' => 'counted', 'weeks' => 8, 'ours' => true, 'nobody' => true, ...$said]);
    $this->hq = fn (string $path, array $said = [], string $by = LES_HQ) => at($this, $by)->from('/hq/lessons')->post("/hq/{$path}", $said);
    $this->shelf = fn (string $who = LES_TWO, ?Centre $c = null): array => ($this->as)($who, $c ?? $this->two)->get('/centre/library')->assertOk()->viewData('page')['props']['page'];
    $this->desk = fn (): array => at($this, LES_HQ)->get('/hq/lessons')->assertOk()->viewData('page')['props']['page'];
    $this->lend = function (string $list): string {
        $seen = ($this->as)()->get("/centre/library/before/list/{$list}")->viewData('page')['props']['before']['seen'];
        ($this->as)()->post('/centre/library', ['kind' => 'list', 'thing' => $list, 'title' => 'For the desk', 'about' => 'For who opens the desk in the morning.', 'seen' => $seen, 'ours' => true, 'nobody' => true])->assertSessionHas('message.kind', 'done');
        $id = LibraryItem::query()->whereNull('out_at')->sole()->id;
        ($this->hq)("library/{$id}/read", ['medical' => false, 'read' => true])->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->set = fn (array $items, array $said = [], string $by = LES_HQ) => ($this->hq)('lessons', ['title' => 'First month', 'about' => 'For a small clinic that begins now.', 'country' => 'ZA', 'packages' => ['centre', 'solo-gp', 'hospital', 'diagnostics'], 'items' => $items, ...$said], $by);
});

it('lets a centre tell what it has learned, and others try it and answer', function (): void {
    ($this->tell)()->assertSessionHas('message.kind', 'done');
    $id = LibraryItem::query()->sole()->id;
    expect(($this->shelf)()['items'])->toBe([]);
    ($this->hq)("library/{$id}/read", ['medical' => false, 'read' => true])->assertSessionHas('message.kind', 'done');
    $i = ($this->shelf)()['items'][0];
    expect($i['kind'])->toBe('lesson')->and($i['lines'][0]['note'])->toBe('We keep two times before lunch free.')->and($i['lines'][2]['note'])->toBe('We counted it. Tried for 8 weeks')->and(json_encode($i))->not->toContain('Sunrise');
    ($this->as)(LES_TWO, $this->two)->post("/centre/library/{$id}/take", ['name' => 'Quiet hour'])->assertRedirect('/centre/library');
    ($this->as)(LES_TWO, $this->two)->post("/centre/library/{$id}/say", ['says' => 'no'])->assertSessionHas('message.kind', 'done');
    // Nothing was made in the other centre.
    expect(($this->in)(fn (): int => Way::query()->count() + CheckList::query()->count(), $this->two))->toBe(0)->and(($this->shelf)()['items'][0]['said'])->toBe('no');
});

it('asks for a doctor when the topic is care', function (string $topic): void {
    ($this->tell)(['topic' => $topic])->assertSessionHas('message.kind', 'done');
    $id = LibraryItem::query()->sole()->id;
    ($this->hq)("library/{$id}/read", ['medical' => false, 'read' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)("library/{$id}/read", ['medical' => true, 'read' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->shelf)()['items'])->toBe([]);
})->with(['handover', 'medicine', 'ward', 'home', 'lab']);

it('stops a name, a phone number and money, and wants every box', function (): void {
    ($this->tell)(['did' => 'Zodwa keeps two times before lunch free.'])->assertSessionHasErrors('about');
    ($this->tell)(['after' => 'Call 082 123 4567 to ask.'])->assertSessionHasErrors('about');
    ($this->tell)(['after' => 'We save R500 each day.'])->assertSessionHasErrors('about');
    ($this->tell)(['topic' => 'x', 'did' => '', 'known' => '', 'weeks' => 3, 'ours' => false])->assertSessionHasErrors(['topic', 'did', 'known', 'weeks', 'ours']);
    expect(LibraryItem::query()->count())->toBe(0);
});

it('needs two people of HQ for a starter set, also in the database', function (): void {
    $items = array_map($this->lend, $this->lists);
    ($this->set)([$items[0]])->assertSessionHasErrors('items');
    ($this->set)([$items[0], (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');
    ($this->set)($items)->assertSessionHas('message.kind', 'done');
    $id = StarterSet::query()->sole()->id;
    expect(($this->shelf)()['more']['sets'])->toBe([]);
    ($this->hq)("lessons/{$id}/agree")->assertSessionHas('message.kind', 'stopped');
    expect(fn () => DB::transaction(fn () => DB::table('starter_sets')->where('id', $id)->update(['yes_id' => DB::raw('made_id'), 'yes_at' => now()])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('starter_sets')->where('id', $id)->update(['title' => 'Other'])))->toThrow(QueryException::class);
    ($this->hq)("lessons/{$id}/agree", [], LES_HQ2)->assertSessionHas('message.kind', 'done');
    expect(($this->shelf)()['more']['sets'])->toHaveCount(1);
});

it('gives all copies of a set at once, and none of them is in use', function (): void {
    $items = array_map($this->lend, $this->lists);
    ($this->set)($items);
    $id = StarterSet::query()->sole()->id;
    ($this->hq)("lessons/{$id}/agree", [], LES_HQ2);
    $take = fn (array $ticked) => ($this->as)(LES_TWO, $this->two)->post("/centre/library/sets/{$id}", ['items' => $ticked]);
    $take([])->assertSessionHasErrors('items');
    $take([(string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');
    // What was taken off the shelf in between stays out.
    ($this->hq)("library/{$items[1]}/off", ['why' => 'It was not clear']);
    $take($items)->assertSessionHas('message.title', 'You have 1 copy more');
    expect(($this->in)(fn (): array => CheckList::query()->pluck('active')->all(), $this->two))->toBe([false])->and(($this->desk)()['sets'][0]['taken'])->toBe(1)->and(array_column(($this->desk)()['sets'][0]['items'], 'there'))->toContain(false);
    // The centre that lent them all does not take its own things.
    ($this->as)()->post("/centre/library/sets/{$id}", ['items' => $items])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)("lessons/{$id}/off", ['why' => 'A better one comes']);
    $take($items)->assertNotFound();
});

it('counts how centres are set, and never shows fewer than five', function (): void {
    $many = collect(range(1, 6))->map(fn (int $i): Centre => openCentre("Many {$i}", '08219811'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)))->push($this->two);
    $many->each(fn (Centre $c, int $i) => ($this->in)(fn () => (new BookingSettings)->fill(['open' => true, 'days_ahead' => $i < 5 ? 60 : 14])->save(), $c));
    $this->artisan('choices:count')->assertSuccessful();
    $rows = DB::table('choice_sums')->where(['choice' => 'ahead', 'package' => $this->two->package])->get();
    expect($rows->pluck('centres', 'value')->all())->toBe(['60' => 5, 'rest' => null])->and(fn () => DB::transaction(fn () => DB::table('choice_sums')->insert(['country' => 'ZA', 'package' => 'x', 'choice' => 'ahead', 'value' => '1', 'centres' => 4, 'counted_at' => now()])))->toThrow(QueryException::class);
    $ahead = collect(($this->as)(LES_TWO, $this->two)->get('/centre/library/choices')->assertOk()->viewData('page')['props']['choices'])->firstWhere('key', 'ahead');
    expect($ahead)->toMatchArray(['own' => 14, 'values' => [['value' => 60, 'centres' => 5]], 'rest' => true]);
    // Who does not book online has chosen no days.
    expect(collect(($this->as)()->get('/centre/library/choices')->viewData('page')['props']['choices'])->firstWhere('key', 'online')['own'])->toBeInt();
    // One centre less, and the group is too small.
    $many[0]->update(['status' => 'retired']);
    $this->artisan('choices:count');
    expect(DB::table('choice_sums')->where('choice', 'ahead')->count())->toBe(0);
});

it('says the same first value as the program really has', function (): void {
    $all = json_decode((string) file_get_contents(base_path('../../packages/domain/lessons.json')), true)['choices'];
    $b = new BookingSettings;
    expect([$all['online']['first'], $all['lead']['first'], $all['ahead']['first'], $all['change']['first']])->toBe([(int) $b->open, $b->lead_hours, $b->days_ahead, $b->change_hours]);
});

it('shows HQ topics and sums, and no centre', function (): void {
    ($this->tell)();
    $id = LibraryItem::query()->sole()->id;
    ($this->hq)("library/{$id}/read", ['medical' => false, 'read' => true]);
    ($this->as)(LES_TWO, $this->two)->post("/centre/library/{$id}/take", ['name' => 'Quiet hour']);
    $p = ($this->desk)();
    expect($p['topics'][0])->toMatchArray(['key' => 'waiting', 'out' => 1, 'counted' => 1, 'tried' => null, 'answers' => null])->and(array_sum($p['months']['tried']))->toBe(1)->and(json_encode($p))->not->toContain('Sunrise')->not->toContain('Hillside');
});

it('opens the library for the ward manager only with lessons, and never for a nurse', function (): void {
    ($this->in)(fn () => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'Zodwa Sithole')->forceFill(['roles' => ['ward-manager']])->save());
    $p = ($this->shelf)(LES_NURSE, $this->one);
    expect($p['kinds'])->toBe(['lesson'])->and($p['mine'])->toBe([]);
    ($this->tell)([], LES_NURSE)->assertSessionHas('message.kind', 'done');
    ($this->as)(LES_NURSE)->post('/centre/library', ['kind' => 'list', 'thing' => $this->lists[0], 'title' => 'For the desk', 'about' => 'For who opens the desk in the morning.', 'seen' => str_repeat('a', 64), 'ours' => true, 'nobody' => true])->assertForbidden();
    ($this->switch)('lessons', false);
    ($this->as)(LES_NURSE)->get('/centre/library')->assertForbidden();
    ($this->in)(fn () => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'Zodwa Sithole')->forceFill(['roles' => ['nurse']])->save());
    ($this->switch)('lessons', true);
    ($this->as)(LES_NURSE)->get('/centre/library')->assertForbidden();
    at($this, LES_ONE)->get('/hq/lessons')->assertNotFound();
});

it('changes nothing when it is switched off', function (): void {
    ($this->switch)('lessons', false);
    $p = ($this->shelf)();
    expect($p['more'])->toBeNull()->and($p['kinds'])->not->toContain('lesson');
    ($this->tell)()->assertNotFound();
    ($this->as)()->get('/centre/library/choices')->assertNotFound();
    at($this, LES_HQ)->get('/hq/lessons')->assertNotFound();
    $this->artisan('choices:count')->assertSuccessful();
    expect(DB::table('choice_sums')->count())->toBe(0);
});
