<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Identity\Phone;
use App\Wards\MyFamilyNews;
use App\Wards\WardRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Who may be told while I am in hospital. For the website and for the app. */
final class FamilyNewsController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $page = app(MyFamilyNews::class)->page($this->account($request));

        return $request->is('api/*') ? response()->json($page) : Inertia::render('me/FamilyNews', ['page' => $page]);
    }

    public function add(Request $request): RedirectResponse|JsonResponse
    {
        $for = $request->validate(['for' => ['required', 'uuid']])['for'];
        app(MyFamilyNews::class)->add($this->account($request), $this->named($request, 'link'), $for, self::about($request), self::topics($request));

        return $this->back($request, 'Written down', 'Tell this person the code. Without it nobody can read the news.');
    }

    public function change(Request $request): RedirectResponse|JsonResponse
    {
        app(MyFamilyNews::class)->change($this->account($request), $this->named($request, 'link'), $this->named($request, 'relative'), self::topics($request));

        return $this->back($request, 'Changed', 'It counts from this moment.');
    }

    public function stop(Request $request): RedirectResponse|JsonResponse
    {
        app(MyFamilyNews::class)->change($this->account($request), $this->named($request, 'link'), $this->named($request, 'relative'), []);

        return $this->back($request, 'No more news', 'The page of this person is closed now.');
    }

    public function code(Request $request): RedirectResponse|JsonResponse
    {
        app(MyFamilyNews::class)->freshCode($this->account($request), $this->named($request, 'link'), $this->named($request, 'relative'));

        return $this->back($request, 'There is a new code', 'The old code and the old link do not work any more. The next message brings a new link.');
    }

    /** @return array{name: string, phone: string, who: string} */
    public static function about(Request $request): array
    {
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'phone' => ['required', 'string', 'max:30'], 'who' => ['nullable', 'string', 'max:40']], ['name.*' => 'Write the name of this person.', 'phone.*' => 'Write the phone number of this person.', 'who.*' => 'This is too long.']);

        try {
            $phone = (string) Phone::from($said['phone']);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['phone' => 'Check the number. '.Phone::hint()]);
        }

        return ['name' => str($said['name'])->squish()->toString(), 'phone' => $phone, 'who' => str($said['who'] ?? '')->squish()->toString()];
    }

    /** @return list<string> */
    public static function topics(Request $request): array
    {
        return array_values($request->validate(['topics' => ['required', 'array', 'min:1'], 'topics.*' => [Rule::in(array_keys(app(WardRules::class)->topics))]], ['topics.*' => 'Choose at least one thing that this person may know.'])['topics']);
    }

    private function back(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $request->is('api/*') ? response()->json(app(MyFamilyNews::class)->page($this->account($request))) : to_route('me.family')->with('message', $this->done($title, $text));
    }
}
