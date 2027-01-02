<?php

declare(strict_types=1);

namespace App\Website;

use App\Country\Country;
use App\Prices\Money;

/**
 * What stands in the page itself, before any script runs: title, words and picture for a chat or a network that shows our link,
 * and the same words as the page for search engines and assistants. Nothing is said here that the page does not say.
 *
 * @phpstan-import-type Section from Website
 *
 * @phpstan-type Card array{title: string, about: string, head: string, text: string, picture: string, address: string, index: bool, data: list<array<string, mixed>>, words: list<array{head: string, lines: list<string>}>, links: array<string, string>, kind?: string}
 */
final readonly class PageCards
{
    private const string NAME = 'Black and White Medicals';

    public function __construct(private Website $site) {}

    /** Only the live system, and only when somebody has switched it on there. A test system never is. */
    public static function open(): bool
    {
        return app()->isProduction() && config()->boolean('platform.open_to_search');
    }

    /** @return Card */
    public function page(string $key): array
    {
        $book = Website::book();
        $page = array_find($book['pages'], fn (array $p): bool => $p['key'] === $key) ?? $book['pages'][0];
        $live = $this->site->live();
        $parts = array_values(array_filter($book['sections'], fn (array $s): bool => in_array($s['key'], $page['parts'], true) && ! in_array($s['key'], $live['off'], true)));
        usort($parts, fn (array $a, array $b): int => array_search($a['key'], $page['parts'], true) <=> array_search($b['key'], $page['parts'], true));
        $said = fn (array $s, string $word): string => trim($live['words']["{$s['key']}.{$word}"] ?? array_column($s['words'], 'text', 'key')[$word] ?? '');
        $words = [];
        $asked = [];

        foreach ($parts as $s) {
            $lines = [];

            foreach ($s['words'] as $w) {
                in_array($w['key'], ['headline', 'button', 'second'], true) || $said($s, $w['key']) === '' || $lines[] = $said($s, $w['key']);
                $n = str_replace('question', '', $w['key']);

                if ($s['key'] === 'questions' && $n !== $w['key'] && $said($s, $w['key']) !== '' && $said($s, "answer{$n}") !== '') {
                    $asked[] = ['@type' => 'Question', 'name' => $said($s, $w['key']), 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $said($s, "answer{$n}")]];
                }
            }

            $s['key'] === 'packages' && $lines = [...$lines, ...array_map(fn (array $p): string => "{$p['title']}: {$this->money($p['cents'])} per {$p['per']}, each month. ".implode(', ', $p['gets']).'.', $this->packages())];
            $words[] = ['head' => $said($s, 'headline'), 'lines' => $lines];
        }

        $data = [$key === 'home' ? $this->house() : $this->way($page['name'], $page['path'])];
        in_array('packages', $page['parts'], true) && $data[] = $this->program();
        $asked === [] || $data[] = ['@type' => 'FAQPage', 'mainEntity' => $asked];

        return $this->card($page['search'], $page['about'], $page['card'], $key, $page['path'], $data, $words);
    }

    /** @return Card */
    public function join(): array
    {
        $join = Website::book()['join'];

        return $this->card($join['search'], $join['about'], $join['card'], 'join', $join['path'], [$this->way($join['title'], $join['path'])], []);
    }

    /**
     * @param  array{slug: string, title: string, text: string, day: string, picture: ?string, body: string}  $piece
     * @return Card
     */
    public function piece(array $piece): array
    {
        $path = "/news/{$piece['slug']}";
        $card = $this->card($piece['title'], $piece['text'], ['title' => $piece['title'], 'text' => $piece['text']], 'news', $path, [], [['head' => $piece['title'], 'lines' => array_values(array_filter(array_map(trim(...), explode("\n", $piece['body'])), fn (string $l): bool => $l !== ''))]]);
        $card['picture'] = $piece['picture'] === null ? $card['picture'] : url("/website/picture/{$piece['picture']}");
        $card['data'] = $this->graph([$this->way($piece['title'], $path), ['@type' => 'Article', 'headline' => $piece['title'], 'description' => $piece['text'], 'datePublished' => $piece['day'], 'image' => $card['picture'], 'mainEntityOfPage' => $card['address'], 'author' => ['@type' => 'Organization', 'name' => self::NAME], 'publisher' => ['@type' => 'Organization', 'name' => self::NAME]]]);

        return [...$card, 'kind' => 'article'];
    }

    /**
     * For every other page, such as the door. It tells nothing about what is behind it, and no search engine keeps it.
     *
     * @return array{title: string, about: string, head: string, text: string, picture: string, index: bool}
     */
    public static function plain(): array
    {
        $home = Website::book()['pages'][0];

        return ['title' => self::NAME, 'about' => $home['about'], 'head' => self::NAME, 'text' => $home['card']['text'], 'picture' => asset('site/cards/home.jpg'), 'index' => false];
    }

    /** @return list<array{address: string, day: ?string}> */
    public function all(News $news, bool $agents): array
    {
        $pages = array_filter(array_column(Website::book()['pages'], 'path'), fn (string $p): bool => $agents || $p !== '/agents');

        return [...array_map(fn (string $p): array => ['address' => url($p), 'day' => null], [...$pages, '/join', '/privacy']), ...array_map(fn (array $n): array => ['address' => route('site.news.piece', $n['slug']), 'day' => $n['day']], $news->newest(1000))];
    }

    /**
     * @param  array{title: string, text: string}  $card
     * @param  list<array<string, mixed>>  $data
     * @param  list<array{head: string, lines: list<string>}>  $words
     * @return Card
     */
    private function card(string $title, string $about, array $card, string $picture, string $path, array $data, array $words): array
    {
        $links = collect(Website::book()['pages'])->mapWithKeys(fn (array $p): array => [$p['path'] => $p['name']])->except('/agents')->all();

        return ['title' => "{$title} | ".self::NAME, 'about' => $about, 'head' => $card['title'], 'text' => $card['text'], 'picture' => asset("site/cards/{$picture}.jpg"), 'address' => url($path), 'index' => self::open(), 'data' => $this->graph($data), 'words' => $words, 'links' => $links];
    }

    /**
     * @param  list<array<string, mixed>>  $of
     * @return list<array<string, mixed>>
     */
    private function graph(array $of): array
    {
        return array_map(fn (array $d): array => ['@context' => 'https://schema.org', ...$d], $of);
    }

    /** @return array<string, mixed> */
    private function house(): array
    {
        return ['@type' => 'Organization', 'name' => self::NAME, 'url' => url('/'), 'logo' => asset('icon-512.png'), 'areaServed' => config()->string('platform.country'), 'description' => Website::book()['pages'][0]['about']];
    }

    /** @return array<string, mixed> */
    private function way(string $name, string $path): array
    {
        return ['@type' => 'BreadcrumbList', 'itemListElement' => [['@type' => 'ListItem', 'position' => 1, 'name' => self::NAME, 'item' => url('/')], ['@type' => 'ListItem', 'position' => 2, 'name' => $name, 'item' => url($path)]]];
    }

    /** @return array<string, mixed> The prices of today, as on the page */
    private function program(): array
    {
        return ['@type' => 'SoftwareApplication', 'name' => self::NAME, 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'url' => url('/'),
            'offers' => array_map(fn (array $p): array => ['@type' => 'Offer', 'name' => $p['title'], 'price' => number_format($p['cents'] / 100, 2, '.', ''), 'priceCurrency' => Country::of(config()->string('platform.country'))->currency, 'description' => "Per {$p['per']}, each month", 'url' => url('/prices')], $this->packages())];
    }

    /** @return list<array{title: string, cents: int, per: string, gets: list<string>}> */
    private function packages(): array
    {
        /** @var list<array{title: string, cents: int, per: string, gets: list<string>}> */
        return $this->site->shop()['packages'];
    }

    private function money(int $cents): string
    {
        return Money::text($cents, Country::of(config()->string('platform.country'))->sign);
    }
}
