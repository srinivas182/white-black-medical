<?php

declare(strict_types=1);

use App\Website\News;
use App\Website\NewsPiece;
use App\Website\Website;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->travelTo('2027-06-01 10:00:00');
    $this->writer = hqMember('hq-sales', '0820000011');
    $this->second = hqMember('hq-country-manager', '0820000012');
    $this->said = fn (array $more = []): array => ['title' => 'A first piece', 'text' => 'What it is about.', 'body' => str_repeat('Some useful words. ', 10), 'topic' => 'For owners', 'page' => 'prices', 'day' => '2027-06-01', 'picture' => null, ...$more];
    $this->piece = function (array $more = []): string {
        at($this, '0820000011')->post('/hq/news');
        $id = NewsPiece::query()->latest('id')->firstOrFail()->id;
        at($this, '0820000011')->put("/hq/news/{$id}", ($this->said)($more))->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->agree = function (string $id): void {
        at($this, '0820000011')->post("/hq/news/{$id}/ask")->assertSessionHas('message.kind', 'done');
        at($this, '0820000012')->post("/hq/news/{$id}/decide", ['yes' => true])->assertSessionHas('message.kind', 'done');
    };
});

it('has a page for each kind of reader, and every page opens', function (): void {
    foreach (Website::book()['pages'] as $page) {
        if ($page['key'] === 'agents') {
            // Closed while HQ has no agents. AgentTest opens it with the function on.
            $this->get($page['path'])->assertNotFound();

            continue;
        }

        $this->get($page['path'])->assertOk()->assertSee('name="robots" content="noindex"', false)->assertInertia(fn (AssertableInertia $p) => $page['key'] === 'news' ? $p->component('News')->has('pieces', 0) : $p->component('Website')->where('page', $page['key']));
    }

    $this->get('/for/nobody')->assertNotFound();
});

it('comes online only after a second person, and only on its day', function (): void {
    $id = ($this->piece)(['day' => '2027-06-03']);
    at($this, '0820000011')->post("/hq/news/{$id}/ask");
    at($this, '0820000011')->post("/hq/news/{$id}/decide", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    at($this, '0820000012')->post("/hq/news/{$id}/decide", ['yes' => true])->assertSessionHas('message.kind', 'done');
    $this->get('/news')->assertInertia(fn (AssertableInertia $p) => $p->has('pieces', 0));
    $this->get('/news/a-first-piece')->assertNotFound();
    $this->travelTo('2027-06-02 22:30:00');
    // In South Africa it is the third already.
    $this->get('/news')->assertInertia(fn (AssertableInertia $p) => $p->has('pieces', 1)->where('topics', ['For owners'])->missing('pieces.0.body'));
    $this->get('/')->assertInertia(fn (AssertableInertia $p) => $p->where('news.0.slug', 'a-first-piece'));
    $this->get('/news/a-first-piece')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('piece.page', 'prices')->missing('piece.made_name'));
});

it('is not changed while it is agreed, and keeps its address when it comes back', function (): void {
    $id = ($this->piece)();
    ($this->agree)($id);
    at($this, '0820000011')->put("/hq/news/{$id}", ($this->said)(['title' => 'Quietly another']))->assertSessionHas('message.kind', 'stopped');
    at($this, '0820000011')->post("/hq/news/{$id}/take-back")->assertSessionHas('message.kind', 'done');
    $this->get('/news/a-first-piece')->assertNotFound();
    at($this, '0820000011')->put("/hq/news/{$id}", ($this->said)(['title' => 'A better headline']));
    ($this->agree)($id);
    $this->get('/news/a-first-piece')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('piece.title', 'A better headline'));
});

it('goes back with a reason, and a day that has gone by becomes today', function (): void {
    $id = ($this->piece)();
    at($this, '0820000011')->post("/hq/news/{$id}/ask");
    at($this, '0820000012')->post("/hq/news/{$id}/decide", ['yes' => false])->assertSessionHasErrors('note');
    at($this, '0820000012')->post("/hq/news/{$id}/decide", ['yes' => false, 'note' => 'Say it shorter']);
    expect(NewsPiece::query()->findOrFail($id))->state->toBe('draft')->note->toBe('Say it shorter');
    $this->travelTo('2027-06-09 10:00:00');
    ($this->agree)($id);
    expect(NewsPiece::query()->findOrFail($id)->day?->toDateString())->toBe('2027-06-09');
});

it('begins with a prepared draft once, on the next empty day', function (): void {
    $keys = array_column(News::book()['ideas'], 'key');
    at($this, '0820000011')->post('/hq/news', ['idea' => $keys[0]])->assertRedirect();
    at($this, '0820000011')->post('/hq/news', ['idea' => $keys[0]])->assertSessionHas('message.kind', 'stopped');
    at($this, '0820000011')->post('/hq/news', ['idea' => $keys[1]]);
    at($this, '0820000011')->post('/hq/news', ['idea' => 'nothing'])->assertNotFound();
    expect(NewsPiece::query()->orderBy('day')->get()->map(fn (NewsPiece $n): ?string => $n->day?->toDateString())->all())->toBe(['2027-06-01', '2027-06-02']);
    at($this, '0820000011')->get('/hq/news')->assertInertia(fn (AssertableInertia $p) => $p->has('plan', 14)->has('plan.0.pieces', 1)->has('plan.2.pieces', 0)->has('ideas', count($keys) - 2));
});

it('refuses an empty piece, a foreign topic and other roles', function (): void {
    at($this, '0820000011')->post('/hq/news');
    $id = NewsPiece::query()->sole()->id;
    at($this, '0820000011')->post("/hq/news/{$id}/ask")->assertSessionHas('message.kind', 'stopped');
    at($this, '0820000011')->put("/hq/news/{$id}", ($this->said)(['topic' => 'Gossip', 'page' => 'secret', 'body' => str_repeat('a', 6001)]))->assertSessionHasErrors(['topic', 'page', 'body']);
    at($this, '0820000011')->put("/hq/news/{$id}", ($this->said)(['picture' => '01900000-0000-7000-8000-000000000000']))->assertSessionHas('message.kind', 'stopped');
    hqMember('hq-support', '0820000013');
    at($this, '0820000013')->get('/hq/news')->assertForbidden();
    at($this, '0820000013')->post('/hq/news')->assertForbidden();
});
