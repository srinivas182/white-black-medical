<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Library\LibraryItem;
use App\Patients\Patient;
use App\Quality\CheckList;
use App\Quality\RoundDesk;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Ways\Way;
use App\Ways\WayDesk;
use App\Ways\WayRules;
use App\Ways\WayVersion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const LIB_ONE = '0821990001';
const LIB_TWO = '0821990002';
const LIB_NURSE = '0821990003';
const LIB_HQ = '0820000001';
const LIB_HQ2 = '0820000002';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-06 09:00', new DateTimeZone('Africa/Johannesburg')));

    foreach (['library', 'own-steps', 'quality', 'reports'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->artisan('demo:centre', ['phone' => LIB_ONE, 'name' => 'Sunrise'])->assertSuccessful();
    $this->one = Centre::query()->sole();
    $this->two = openCentre('Hillside', LIB_TWO);
    hqMember('hq-super-admin', LIB_HQ);
    hqMember('hq-support', LIB_HQ2);
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->one)->id, $work);
    };
    ($this->in)(function (): void {
        $me = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
        app(Team::class)->invite(Phone::from(LIB_NURSE), 'Zodwa Sithole', ['nurse'], $me);
        StaffMember::query()->update(['status' => 'active']);
        $this->list = app(RoundDesk::class)->list(null, 'Front desk', 'ticks', ['The printer has paper', 'The screen is on'], 7, true)->id;
        $step = fn (string $key, string $part, array $more = []): array => ['id' => $key, 'key' => $key, 'part' => $part, 'who' => 'any', ...$more];
        $steps = [$step('identity', 'before'), $step('allergies', 'before'), ['id' => 'own-form', 'key' => null, 'title' => 'Ask which form', 'note' => '', 'part' => 'before', 'who' => 'desk', 'must' => true], $step('explain', 'with'), $step('note', 'with'), $step('bill', 'after')];
        $this->way = app(WayDesk::class)->save(null, 'Quick visit', [], $steps, $me)->way_id;
        WayVersion::query()->update(['state' => 'live']);
    });
    $this->as = fn (string $who = LIB_ONE, ?Centre $c = null): object => at($this, $who, $c ?? $this->one)->from('/centre/library');
    $this->before = fn (string $kind, string $id): array => ($this->as)()->get("/centre/library/before/{$kind}/{$id}")->assertOk()->viewData('page')['props']['before'];
    $this->send = fn (string $kind, string $id, array $said = []) => ($this->as)()->post('/centre/library', ['kind' => $kind, 'thing' => $id, 'title' => 'For the desk', 'about' => 'For who opens the desk in the morning.', 'seen' => ($this->before)($kind, $id)['seen'], 'ours' => true, 'nobody' => true, ...$said]);
    $this->hq = fn (string $id, string $what, array $said, string $by = LIB_HQ) => at($this, $by)->from('/hq/library')->post("/hq/library/{$id}/{$what}", $said);
    $this->shelf = fn (string $who = LIB_TWO, ?Centre $c = null): array => ($this->as)($who, $c ?? $this->two)->get('/centre/library')->assertOk()->viewData('page')['props']['page'];
    $this->out = function (string $kind = 'list', ?string $id = null): string {
        ($this->send)($kind, $id ?? $this->list)->assertSessionHas('message.kind', 'done');
        $item = LibraryItem::query()->latest('id')->whereNull('out_at')->sole()->id;
        ($this->hq)($item, 'read', ['medical' => false, 'read' => true])->assertSessionHas('message.kind', 'done');

        return $item;
    };
});

it('shows every word before it goes out, and sends only that', function (): void {
    expect(($this->before)('list', $this->list)['lines'])->toHaveCount(3)->and(LibraryItem::query()->count())->toBe(0);
    ($this->send)('list', $this->list, ['ours' => false])->assertSessionHasErrors('ours');
    ($this->send)('list', $this->list, ['nobody' => false])->assertSessionHasErrors('nobody');
    $seen = ($this->before)('list', $this->list)['seen'];
    ($this->in)(fn () => CheckList::query()->whereKey($this->list)->update(['every' => 30]));
    ($this->send)('list', $this->list, ['seen' => $seen])->assertSessionHas('message.kind', 'stopped');
    ($this->send)('list', $this->list)->assertSessionHas('message.kind', 'done');
    // Nothing of the centre is in what others get.
    expect(LibraryItem::query()->sole()->body)->toBe(['lines' => ['The printer has paper', 'The screen is on'], 'every' => 30]);
    ($this->send)('way', $this->way)->assertSessionHas('message.kind', 'done');
    expect(json_encode(LibraryItem::query()->where('kind', 'way')->sole()->body))->not->toContain('own-form')->not->toContain('services');
    ($this->as)(LIB_NURSE)->get('/centre/library')->assertForbidden();
});

it('finds what points to a person, a place or money', function (string $words, string $found): void {
    ($this->send)('list', $this->list, ['about' => $words])->assertSessionHasErrors('about');
    expect(session('errors')->first('about'))->toContain($found)->and(LibraryItem::query()->count())->toBe(0);
})->with([
    'a phone' => ['Ask at 082 123 4567 when something is wrong.', 'long number'], 'a colleague' => ['Zodwa does this every morning at the desk.', 'from your team'], 'our name' => ['This is how we do it at sunrise each day.', 'name of your centre'],
    'money' => ['A visit costs R 450 with this list in use.', 'money'], 'e-mail' => ['Write to desk@example.com if you need more.', 'e-mail'], 'a page' => ['See www.example.com for the whole list.', 'internet'],
]);

it('finds the name of a patient', function (): void {
    $name = ($this->in)(fn (): string => Patient::query()->firstOrFail()->name());
    ($this->send)('list', $this->list, ['about' => "We made this after {$name} fell here."])->assertSessionHasErrors('about');
});

it('lets nobody see it before a person of HQ has read it', function (): void {
    ($this->send)('list', $this->list);
    $id = LibraryItem::query()->sole()->id;
    expect(($this->shelf)()['items'])->toBe([]);
    ($this->hq)($id, 'read', ['medical' => false, 'read' => false])->assertSessionHasErrors('read');
    ($this->hq)($id, 'read', ['medical' => false, 'read' => true])->assertSessionHas('message.kind', 'done');
    $page = ($this->shelf)();
    expect($page['items'])->toHaveCount(1)->and($page['items'][0]['says'])->toMatchArray(['taken' => null, 'answers' => null])->and(json_encode($page))->not->toContain('Sunrise')->not->toContain($this->one->id);
    $desk = at($this, LIB_HQ)->get('/hq/library')->assertOk()->viewData('page')['props']['page'];
    expect($desk['out'][0]['centre'])->toBe('Sunrise');
    expect(fn () => DB::transaction(fn () => DB::table('library_items')->update(['title' => 'Other'])))->toThrow(QueryException::class);
});

it('needs a registered doctor and a second person for what is about care', function (): void {
    ($this->in)(function (): void {
        $v = WayVersion::query()->sole();
        $v->update(['steps' => array_map(fn (array $s): array => $s['key'] === null ? [...$s, 'who' => 'care'] : $s, $v->steps)]);
    });
    expect(($this->before)('way', $this->way)['care'])->toBeTrue();
    ($this->send)('way', $this->way);
    $id = LibraryItem::query()->sole()->id;
    // HQ cannot wave it through.
    ($this->hq)($id, 'read', ['medical' => false, 'read' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)($id, 'read', ['medical' => true, 'read' => true])->assertSessionHas('message.kind', 'done');
    $doctor = ['name' => 'Dr Made-up Person', 'number' => 'MP 0123456', 'on' => '2027-10-05'];
    expect(($this->shelf)()['items'])->toBe([]);
    ($this->hq)($id, 'doctor', $doctor)->assertSessionHas('message.kind', 'stopped');
    ($this->hq)($id, 'doctor', ['number' => 'none'] + $doctor, LIB_HQ2)->assertSessionHasErrors('number');
    ($this->hq)($id, 'doctor', $doctor, LIB_HQ2)->assertSessionHas('message.kind', 'done');
    expect(($this->shelf)()['items'][0]['doctor'])->toBe(['name' => 'Dr Made-up Person', 'on' => '2027-10-05']);
});

it('makes a copy that is never in use by itself', function (): void {
    $list = ($this->out)();
    $way = ($this->out)('way', $this->way);
    ($this->as)(LIB_TWO, $this->two)->post("/centre/library/{$list}/take", ['name' => ''])->assertSessionHasErrors('name');
    ($this->as)(LIB_TWO, $this->two)->post("/centre/library/{$list}/take", ['name' => 'Our desk'])->assertSessionHas('message.kind', 'done');
    ($this->as)(LIB_TWO, $this->two)->post("/centre/library/{$way}/take", ['name' => 'Quick'])->assertSessionHas('message.kind', 'done');
    ($this->in)(function (): void {
        expect(CheckList::query()->sole())->active->toBeFalse()->name->toBe('Our desk');
        $v = WayVersion::query()->sole();
        expect($v->state)->toBe('draft')->and(count($v->steps))->toBe(6)->and(app(WayRules::class)->clean($v->steps))->toHaveCount(6);
    }, $this->two);
    // The same name twice is said, and nothing is counted.
    ($this->as)(LIB_TWO, $this->two)->post("/centre/library/{$list}/take", ['name' => 'our desk'])->assertSessionHasErrors('name');
    expect(($this->in)(fn (): int => Way::query()->count()))->toBe(1)->and(DB::table('library_uses')->count())->toBe(2);
});

it('takes one answer from each centre that has a copy, and hides small numbers', function (): void {
    $id = ($this->out)();
    $say = fn (string $says) => ($this->as)(LIB_TWO, $this->two)->post("/centre/library/{$id}/say", ['says' => $says]);
    $say('yes')->assertSessionHas('message.kind', 'stopped');
    ($this->as)()->post("/centre/library/{$id}/take", ['name' => 'Ours again'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(LIB_TWO, $this->two)->post("/centre/library/{$id}/take", ['name' => 'Our desk']);
    $say('no')->assertSessionHas('message.kind', 'done');
    $say('yes')->assertSessionHas('message.kind', 'done');
    expect(($this->shelf)()['items'][0])->toMatchArray(['said' => 'yes', 'taken' => '2027-10-06'])->and(($this->shelf)()['items'][0]['says']['answers'])->toBeNull();

    foreach (range(1, 4) as $i) {
        DB::table('library_uses')->insert(['item_id' => $id, 'for_centre_id' => openCentre("More {$i}", "082199001{$i}")->id, 'taken_at' => now(), 'says' => $i === 1 ? 'no' : 'yes', 'said_at' => now()]);
    }

    expect(($this->shelf)()['items'][0]['says'])->toBe(['taken' => 5, 'answers' => 5, 'yes' => 4, 'partly' => 0, 'no' => 1]);
});

it('takes something out, and tells who has a copy', function (): void {
    $id = ($this->out)();
    ($this->as)(LIB_TWO, $this->two)->post("/centre/library/{$id}/take", ['name' => 'Our desk']);
    ($this->as)(LIB_TWO, $this->two)->post("/centre/library/{$id}/back")->assertNotFound();
    ($this->hq)($id, 'off', ['why' => ''])->assertSessionHasErrors('why');
    ($this->hq)($id, 'off', ['why' => 'One line was wrong.'])->assertSessionHas('message.kind', 'done');
    expect(($this->shelf)())->toMatchArray(['items' => []])->and(($this->shelf)()['gone'][0]['why'])->toBe('One line was wrong.');
    // The copy is theirs.
    expect(($this->in)(fn (): int => CheckList::query()->count(), $this->two))->toBe(1);
    ($this->as)(LIB_TWO, $this->two)->post("/centre/library/{$id}/take", ['name' => 'Again'])->assertNotFound();
    $mine = ($this->out)('way', $this->way);
    ($this->as)()->post("/centre/library/{$mine}/back")->assertSessionHas('message.kind', 'done');
    expect(($this->shelf)()['items'])->toBe([]);
});

it('is not there without the switch, and not for everybody at HQ', function (): void {
    hqMember('hq-finance', '0820000003');
    at($this, '0820000003')->get('/hq/library')->assertForbidden();
    Update::query()->where('key', 'library')->delete();
    app()->forgetScopedInstances();
    ($this->as)()->get('/centre/library')->assertNotFound();
    at($this, LIB_HQ)->get('/hq/library')->assertNotFound();
});
