<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Agents\Agents;
use App\Website\News;
use App\Website\PageCards;
use App\Website\Website;
use Illuminate\Http\Request;
use Illuminate\Http\Response as FileResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The public website. Everybody can read it. Until we go live each page tells search engines to stay away. */
final class PublicSiteController extends Controller
{
    /** How many pieces of news stand on the first page. */
    private const int NEWEST = 3;

    public function show(Request $request, Website $site, News $news, PageCards $cards, string $page = 'home'): Response
    {
        in_array($page, array_column(Website::book()['pages'], 'key'), true) || abort(404);

        // Only while HQ has agents. Who brought this person is kept until it has signed in.
        $page !== 'agents' || app(Agents::class)->isThere() || abort(404);
        $page === 'agents' && is_string($by = $request->query('by')) && $request->session()->put('agent_brought', mb_substr($by, 0, 12));

        return Inertia::render('Website', [...$this->every($request, $site), 'page' => $page, ...$site->shop(), 'news' => $page === 'home' ? $news->newest(self::NEWEST) : []])->withViewData('card', $cards->page($page));
    }

    public function news(Request $request, Website $site, News $news, PageCards $cards): Response
    {
        $topic = $request->query('topic');
        $topic = is_string($topic) && in_array($topic, News::book()['topics'], true) ? $topic : null;
        $pages = $news->pages($topic);

        return Inertia::render('News', [...$this->every($request, $site), 'pieces' => $pages->items(), 'topic' => $topic, 'topics' => $news->topics(), 'at' => $pages->currentPage(), 'last' => $pages->lastPage()])->withViewData('card', $cards->page('news'));
    }

    public function piece(Request $request, string $slug, Website $site, News $news, PageCards $cards): Response
    {
        $piece = $news->read($slug);

        return Inertia::render('NewsPiece', [...$this->every($request, $site), 'piece' => $piece, 'others' => array_slice(array_filter($news->newest(self::NEWEST + 1), fn (array $n): bool => $n['slug'] !== $slug), 0, self::NEWEST), 'address' => route('site.news.piece', $slug)])->withViewData('card', $cards->piece($piece));
    }

    public function picture(string $picture, Website $site): FileResponse
    {
        return response($site->picture($picture), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Where search engines and assistants may look. Closed until the live system is opened for them. */
    public function robots(): FileResponse
    {
        // A closed page has to be read once to see its noindex. So nothing is forbidden here.
        $lines = PageCards::open() ? ['User-agent: *', 'Disallow: /a/', 'Disallow: /ask/', '', 'Sitemap: '.url('/sitemap.xml')] : ['User-agent: *', 'Disallow:'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function sitemap(PageCards $cards, News $news): FileResponse
    {
        PageCards::open() || abort(404);
        $lines = array_map(fn (array $p): string => '<url><loc>'.e($p['address']).'</loc>'.($p['day'] === null ? '' : "<lastmod>{$p['day']}</lastmod>").'</url>', $cards->all($news, app(Agents::class)->isThere()));

        return response('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.implode('', $lines).'</urlset>', 200, ['Content-Type' => 'application/xml; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** A short map in plain words for assistants: https://llmstxt.org */
    public function forAssistants(): FileResponse
    {
        PageCards::open() || abort(404);
        $pages = Website::book()['pages'];
        $lines = ['# Black and White Medicals', '', "> {$pages[0]['about']}", '', '## Pages', ...array_map(fn (array $p): string => "- [{$p['name']}](".url($p['path'])."): {$p['about']}", array_filter($pages, fn (array $p): bool => $p['key'] !== 'agents' || app(Agents::class)->isThere()))];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** @return array<string, mixed> */
    private function every(Request $request, Website $site): array
    {
        return ['content' => $site->live(), 'inside' => $request->user() !== null, 'agents' => app(Agents::class)->isThere()];
    }
}
