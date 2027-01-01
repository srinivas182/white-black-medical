<?php

declare(strict_types=1);

use App\Website\Website;
use App\Website\WebsiteVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->writer = hqMember('hq-sales', '0820000011');
    $this->second = hqMember('hq-country-manager', '0820000012');
    $this->put = fn (array $words = [], array $more = []) => at($this, '0820000011')->put('/hq/website', [...Website::fresh(), 'words' => $words, ...$more]);
    $this->headline = function (): ?string {
        return app(Website::class)->live()['words']['start.headline'] ?? null;
    };
});

it('shows the page to everybody, with the prices of today, and says noindex', function (): void {
    $this->get('/')->assertOk()->assertSee('name="robots" content="noindex"', false)->assertInertia(fn (AssertableInertia $p) => $p->component('Website')->where('inside', false)
        ->where('packages.1.cents', 69_900)->has('packages.1.gets', 4)->where('extras.0.cents', 14_900)->where('extras.4.cents', null)->where('vendor.branch', 29_900)->where('content.off', ['customers']));
});

it('puts a change online only after a second person', function (): void {
    ($this->put)(['start.headline' => 'Ours'])->assertSessionHas('message.kind', 'done');
    expect(($this->headline)())->toBeNull();
    at($this, '0820000011')->post('/hq/website/ask');
    at($this, '0820000011')->post('/hq/website/decide', ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    expect(($this->headline)())->toBeNull();
    at($this, '0820000012')->post('/hq/website/decide', ['yes' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->headline)())->toBe('Ours');
});

it('cannot be changed while somebody looks, and goes back with a reason', function (): void {
    ($this->put)(['start.headline' => 'Ours']);
    at($this, '0820000011')->post('/hq/website/ask');
    ($this->put)(['start.headline' => 'Quickly another one'])->assertSessionHas('message.kind', 'stopped');
    at($this, '0820000012')->post('/hq/website/decide', ['yes' => false])->assertSessionHasErrors('note');
    at($this, '0820000012')->post('/hq/website/decide', ['yes' => false, 'note' => 'Too short']);
    expect(WebsiteVersion::query()->sole())->state->toBe('draft')->note->toBe('Too short');
});

it('brings an older version back as a draft', function (): void {
    foreach (['First', 'Second'] as $words) {
        ($this->put)(['start.headline' => $words]);
        at($this, '0820000011')->post('/hq/website/ask');
        at($this, '0820000012')->post('/hq/website/decide', ['yes' => true]);
    }

    $old = WebsiteVersion::query()->where('state', 'old')->sole();
    at($this, '0820000011')->post("/hq/website/versions/{$old->id}")->assertSessionHas('message.kind', 'done');
    expect(($this->headline)())->toBe('Second')->and(app(Website::class)->open()?->content['words']['start.headline'])->toBe('First');
});

it('keeps only what it knows, and refuses what is too long, empty or invented', function (): void {
    ($this->put)(['start.headline' => 'Fine', 'gone.headline' => 'x', 'start.evil' => 'x'], ['tones' => ['start' => 'green', 'money' => 'glitter'], 'order' => ['money', 'nothing']]);
    expect(app(Website::class)->open()?->content)->toMatchArray(['words' => ['start.headline' => 'Fine'], 'tones' => ['start' => 'green'], 'order' => ['money']]);
    ($this->put)(['start.headline' => str_repeat('a', 91)])->assertSessionHas('message.kind', 'stopped');
    ($this->put)(['start.headline' => ''])->assertSessionHas('message.kind', 'stopped');
    ($this->put)([], ['off' => []])->assertSessionHas('message.kind', 'stopped');
    ($this->put)(['customers.quote1' => 'Great'], ['off' => []])->assertSessionHas('message.kind', 'stopped');
});

it('takes a picture, draws it again, and refuses other files', function (): void {
    Storage::fake(config()->string('platform.shop_disk'));
    at($this, '0820000011')->post('/hq/website/pictures', ['picture' => UploadedFile::fake()->image('a.png', 600, 900)])->assertSessionHas('website_picture');
    $id = (string) session('website_picture');
    ($this->put)([], ['pictures' => ['start' => $id, 'money' => $id, 'places' => 'nonsense']]);
    expect(app(Website::class)->open()?->content['pictures'])->toBe(['start' => $id]);
    $this->get("/website/picture/{$id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    at($this, '0820000011')->post('/hq/website/pictures', ['picture' => UploadedFile::fake()->createWithContent('a.png', '<svg onload="x">')])->assertSessionHas('message.kind', 'stopped');
});

it('is closed for other roles of HQ', function (): void {
    hqMember('hq-support', '0820000013');
    at($this, '0820000013')->get('/hq/website')->assertForbidden();
    at($this, '0820000013')->put('/hq/website', Website::fresh())->assertForbidden();
});

it('lets HQ write what each package gets, and the website shows it', function (): void {
    hqMember();
    at($this, '0820000001')->put('/hq/packages/centre/words', ['for' => 'For busy teams.', 'gets' => "One\n\n  Two  \n"])->assertSessionHas('message.kind', 'done');
    $this->get('/')->assertInertia(fn (AssertableInertia $p) => $p->where('packages.1.for', 'For busy teams.')->where('packages.1.gets', ['One', 'Two']));
    at($this, '0820000001')->put('/hq/packages/centre/words', ['for' => 'x', 'gets' => implode("\n", range(1, 9))])->assertSessionHas('message.kind', 'stopped');
    at($this, '0820000011')->put('/hq/packages/centre/words', ['for' => 'x', 'gets' => 'x'])->assertForbidden();
    at($this, '0820000001')->delete('/hq/packages/centre/words');
    $this->get('/')->assertInertia(fn (AssertableInertia $p) => $p->has('packages.1.gets', 4));
});

it('opens the page to join with the package that was tapped', function (): void {
    $this->get('/join?package=hospital')->assertInertia(fn (AssertableInertia $p) => $p->where('chosen', 'hospital'));
    $this->get('/join?package=nonsense')->assertInertia(fn (AssertableInertia $p) => $p->where('chosen', ''));
});
