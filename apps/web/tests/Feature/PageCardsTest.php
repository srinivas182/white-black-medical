<?php

declare(strict_types=1);

use App\Website\PageCards;
use App\Website\Website;

beforeEach(function (): void {
    /** What a program reads that runs no script. */
    $this->read = function (string $path): array {
        $html = $this->get($path)->assertOk()->getContent();
        preg_match('~<title data-inertia>(.*?)</title>~', $html, $title);
        preg_match('~name="description" content="(.*?)"~', $html, $about);
        preg_match('~property="og:image" content="(.*?)"~', $html, $picture);
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $data);

        return ['html' => $html, 'title' => html_entity_decode($title[1]), 'about' => html_entity_decode($about[1]), 'picture' => $picture[1], 'data' => array_map(fn (string $d): array => json_decode($d, true, flags: JSON_THROW_ON_ERROR), $data[1])];
    };
});

it('gives each public page an own title, own words and an own picture', function (): void {
    $seen = [];

    foreach ([...array_filter(Website::book()['pages'], fn (array $p): bool => $p['key'] !== 'agents'), Website::book()['join']] as $page) {
        $read = ($this->read)($page['path']);
        expect(mb_strlen($read['title']))->toBeLessThanOrEqual(70, $page['path'])->and(mb_strlen($read['about']))->toBeBetween(70, 160, $page['path'])
            ->and(is_file(public_path(parse_url($read['picture'], PHP_URL_PATH))))->toBeTrue($page['path'])
            ->and($read['html'])->toContain('<link rel="canonical" href="'.url($page['path']).'">', 'name="robots" content="noindex"');
        array_push($seen, $read['title'], $read['about'], $read['picture']);
    }

    expect(array_unique($seen))->toHaveCount(count($seen));
});

it('says the same as the page to a reader without scripts, with the prices of today', function (): void {
    $read = ($this->read)('/');
    expect($read['html'])->toContain('<noscript>', 'Do I have to buy new computers?')->and(array_column($read['data'], '@type'))->toBe(['Organization', 'SoftwareApplication', 'FAQPage']);
    $offers = collect($read['data'])->firstWhere('@type', 'SoftwareApplication')['offers'];
    expect(array_column($offers, 'price'))->toContain('699.00')->and(array_unique(array_column($offers, 'priceCurrency')))->toBe(['ZAR'])
        ->and(json_encode($read['data']))->not->toContain('Rating', 'Review');
});

it('tells nothing on a page behind a door, and no page is open for search engines', function (): void {
    $read = ($this->read)('/sign-in');
    expect($read['title'])->toBe('Black and White Medicals')->and($read['data'])->toBe([])->and($read['html'])->toContain('content="noindex"', '/site/cards/home.jpg')->not->toContain('canonical', '<noscript>');
    $this->get('/sitemap.xml')->assertNotFound();
    $this->get('/llms.txt')->assertNotFound();
    $this->get('/robots.txt')->assertOk()->assertDontSee('Sitemap');
    // A switch alone does not open a test system.
    config(['platform.open_to_search' => true]);
    expect(PageCards::open())->toBeFalse();
});

it('opens only on the live system, and only with the switch', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    expect(PageCards::open())->toBeFalse();
    config(['platform.open_to_search' => true]);
    expect(($this->read)('/prices')['html'])->toContain('content="index, follow')->and(($this->read)('/sign-in')['html'])->toContain('content="noindex"');
    $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.url('/for/doctors').'</loc>', false)->assertDontSee('/sign-in')->assertDontSee('/agents');
    $this->get('/robots.txt')->assertSee('Sitemap: '.url('/sitemap.xml'));
    $this->get('/llms.txt')->assertSee('Prices');
});
