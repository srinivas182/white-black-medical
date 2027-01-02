<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Agents\Agents;
use App\Website\News;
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

    public function show(Request $request, Website $site, News $news, string $page = 'home'): Response
    {
        in_array($page, array_column(Website::book()['pages'], 'key'), true) || abort(404);

        // Only while HQ has agents. Who brought this person is kept until it has signed in.
        $page !== 'agents' || app(Agents::class)->isThere() || abort(404);
        $page === 'agents' && is_string($by = $request->query('by')) && $request->session()->put('agent_brought', mb_substr($by, 0, 12));

        return Inertia::render('Website', [...$this->every($request, $site), 'page' => $page, ...$site->shop(), 'news' => $page === 'home' ? $news->newest(self::NEWEST) : []]);
    }

    public function news(Request $request, Website $site, News $news): Response
    {
        $topic = $request->query('topic');
        $topic = is_string($topic) && in_array($topic, News::book()['topics'], true) ? $topic : null;
        $pages = $news->pages($topic);

        return Inertia::render('News', [...$this->every($request, $site), 'pieces' => $pages->items(), 'topic' => $topic, 'topics' => $news->topics(), 'at' => $pages->currentPage(), 'last' => $pages->lastPage()]);
    }

    public function piece(Request $request, string $slug, Website $site, News $news): Response
    {
        $piece = $news->read($slug);

        return Inertia::render('NewsPiece', [...$this->every($request, $site), 'piece' => $piece, 'others' => array_slice(array_filter($news->newest(self::NEWEST + 1), fn (array $n): bool => $n['slug'] !== $slug), 0, self::NEWEST), 'address' => route('site.news.piece', $slug)]);
    }

    public function picture(string $picture, Website $site): FileResponse
    {
        return response($site->picture($picture), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array<string, mixed> */
    private function every(Request $request, Website $site): array
    {
        return ['content' => $site->live(), 'inside' => $request->user() !== null, 'agents' => app(Agents::class)->isThere()];
    }
}
