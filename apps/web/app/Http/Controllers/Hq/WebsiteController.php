<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Website\News;
use App\Website\Website;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/** HQ writes the public website. A second person puts it online. */
final class WebsiteController extends HqController
{
    public function index(Request $request, Website $site, News $news): Response
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $open = $site->open();

        return Inertia::render('hq/Website', [
            ...$this->frame($request), 'site' => [...$site->shop(), 'news' => $news->newest(3)], 'live' => $site->live(), 'added' => $request->session()->get('website_picture'), 'older' => $site->older(),
            'open' => $open === null ? null : ['content' => $open->content, 'state' => $open->state, 'by' => $open->made_name, 'mine' => $open->made_by === $this->me($request)->id, 'note' => $open->note],
        ]);
    }

    public function save(Request $request, Website $site): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $site->save($request->validate([
            'order' => ['present', 'array', 'max:80'], 'off' => ['present', 'array', 'max:80'], 'tones' => ['present', 'array', 'max:80'], 'words' => ['present', 'array', 'max:900'], 'words.*' => ['nullable', 'string', 'max:1000'], 'pictures' => ['present', 'array', 'max:40'],
        ]), $this->me($request));

        return $this->back('Saved', 'Only HQ sees it. Ask for a second look when it is ready.');
    }

    public function ask(Request $request, Website $site): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $site->ask($this->me($request));

        return $this->back('A second person can look now', 'They see it in the menu under Website.');
    }

    public function takeBack(Request $request, Website $site): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $site->takeBack();

        return $this->back('You can change it again', 'The website itself stays as it is.');
    }

    public function decide(Request $request, Website $site): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $data = $request->validate(['yes' => ['required', 'boolean'], 'note' => ['required_if:yes,false', 'nullable', 'string', 'max:300']], ['note.*' => 'Say what should change.']);
        $site->decide((bool) $data['yes'], trim($data['note'] ?? ''), $this->me($request));

        return $data['yes'] ? $this->back('It is on the website', 'Everybody sees it from now on.') : $this->back('It went back', 'The writer reads what you said.');
    }

    public function bringBack(Request $request, string $version, Website $site): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $site->bringBack($version, $this->me($request));

        return $this->back('The older one is your draft now', 'Nothing changed on the website yet.');
    }

    public function throwAway(Request $request, Website $site): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $site->throwAway();

        return $this->back('The draft is gone', 'The website stays as it is.');
    }

    public function picture(Request $request, Website $site): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $file = $request->validate(['picture' => ['required', 'file', 'max:8192']], ['picture.*' => 'Choose a picture of up to 8 MB.'])['picture'];
        assert($file instanceof UploadedFile);

        return to_route('hq.website')->with('website_picture', $site->addPicture($file->getContent(), $this->me($request)));
    }

    private function back(string $title, string $text): RedirectResponse
    {
        return to_route('hq.website')->with('message', $this->done($title, $text));
    }
}
