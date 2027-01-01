<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Website\News;
use App\Website\Website;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ writes news for the website, one for each day if it likes. A second person agrees. */
final class NewsController extends HqController
{
    public function index(Request $request, News $news): Response
    {
        $this->allow($request, HqAbility::WriteWebsite);

        return Inertia::render('hq/News', [...$this->frame($request), ...$news->desk($this->me($request))]);
    }

    public function begin(Request $request, News $news): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $idea = $request->validate(['idea' => ['nullable', 'string', 'max:40']])['idea'] ?? null;

        return to_route('hq.news.one', $news->begin($idea, $this->me($request))->id);
    }

    public function show(Request $request, string $piece, News $news): Response
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $book = News::book();

        return Inertia::render('hq/NewsPiece', [...$this->frame($request), 'piece' => $news->one($piece, $this->me($request)), 'topics' => $book['topics'], 'most' => $book['most'], 'added' => $request->session()->get('website_picture')]);
    }

    public function save(Request $request, string $piece, News $news): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $book = News::book();
        $said = $request->validate([
            'title' => ['required', 'string', "max:{$book['most']['title']}"], 'text' => ['required', 'string', "max:{$book['most']['text']}"], 'body' => ['required', 'string', "max:{$book['most']['body']}"],
            'topic' => ['required', Rule::in($book['topics'])], 'page' => ['required', Rule::in(array_column(Website::book()['pages'], 'key'))], 'day' => ['required', 'date_format:Y-m-d'], 'picture' => ['nullable', 'uuid'],
        ], ['title.*' => "Type a headline of up to {$book['most']['title']} letters.", 'text.*' => "Say in up to {$book['most']['text']} letters what it is about.", 'body.*' => 'Write the piece itself.', 'day.*' => 'Choose the day.']);
        $news->save($piece, ['title' => trim($said['title']), 'text' => trim($said['text']), 'body' => trim($said['body']), 'topic' => $said['topic'], 'page' => $said['page'], 'day' => $said['day'], 'picture' => $said['picture'] ?? null], $this->me($request));

        return $this->one($piece, 'Saved', 'Only HQ sees it. Ask for a second look when it is ready.');
    }

    public function ask(Request $request, string $piece, News $news): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $news->ask($piece, $this->me($request));

        return $this->one($piece, 'A second person can look now', 'They see it in the menu under Website.');
    }

    public function takeBack(Request $request, string $piece, News $news): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $news->takeBack($piece, $this->me($request));

        return $this->one($piece, 'You can change it again', 'Nobody outside sees it now.');
    }

    public function decide(Request $request, string $piece, News $news): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $data = $request->validate(['yes' => ['required', 'boolean'], 'note' => ['required_if:yes,false', 'nullable', 'string', 'max:300']], ['note.*' => 'Say what should change.']);
        $day = $news->decide($piece, (bool) $data['yes'], trim($data['note'] ?? ''), $this->me($request));

        return $day === '' ? $this->one($piece, 'It went back', 'The writer reads what you said.') : $this->one($piece, 'Agreed', 'Everybody sees it from '.Carbon::parse($day)->format('j F').'.');
    }

    public function throwAway(Request $request, string $piece, News $news): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $news->throwAway($piece);

        return to_route('hq.news')->with('message', $this->done('The draft is gone', 'The website stays as it is.'));
    }

    public function picture(Request $request, string $piece, Website $site): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $file = $request->validate(['picture' => ['required', 'file', 'max:8192']], ['picture.*' => 'Choose a picture of up to 8 MB.'])['picture'];
        assert($file instanceof UploadedFile);

        return to_route('hq.news.one', $piece)->with('website_picture', $site->addPicture($file->getContent(), $this->me($request)));
    }

    private function one(string $piece, string $title, string $text): RedirectResponse
    {
        return to_route('hq.news.one', $piece)->with('message', $this->done($title, $text));
    }
}
