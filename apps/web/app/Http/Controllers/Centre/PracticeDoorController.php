<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnterCentre;
use App\OwnStart\OwnStartPages;
use App\OwnStart\TryingGate;
use App\Start\Practice;
use App\Start\PracticePerson;
use App\Start\StartRules;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** In and out of practice. Outside a centre on purpose: one request works for one centre only. */
final class PracticeDoorController extends Controller
{
    public function enter(Request $request, CentreContext $context, Updates $updates, Practice $practice): RedirectResponse
    {
        [$real, $me] = $this->who($request, $context, $updates);

        return $this->in($request, $real, $practice->open($real, $me), 'You practise now', 'All patients are made up. Nothing is sent to anybody.');
    }

    public function fresh(Request $request, CentreContext $context, Updates $updates, Practice $practice, StartRules $rules): RedirectResponse
    {
        [$real, $me] = $this->who($request, $context, $updates);

        if ($practice->freshToday($real) >= $rules->freshPerDay) {
            return back()->with('message', ['kind' => 'stopped', 'title' => 'Enough for today', 'text' => "Your team has begun anew {$rules->freshPerDay} times today. Try again tomorrow."]);
        }

        return $this->in($request, $real, $practice->fresh($real, $me), 'Everything is new', 'What was typed before is gone. It was the practice of your whole team.');
    }

    public function leave(Request $request): RedirectResponse
    {
        $real = $request->session()->pull('practice_of');

        if (! is_string($real)) {
            return to_route('start');
        }

        EnterCentre::choose($request, $real);

        $trying = Centre::query()->whereKey($real)->where('status', TryingGate::STATUS)->first();

        if ($trying !== null) {
            app(OwnStartPages::class)->practised($trying, $this->account($request)->id);

            return to_route('centre.begin')->with('message', ['kind' => 'done', 'title' => 'Back at your set-up', 'text' => 'Real patients come after our check.']);
        }

        return to_route('centre.home')->with('message', ['kind' => 'done', 'title' => 'Back at your centre', 'text' => 'From here on everything is real.']);
    }

    private function in(Request $request, Centre $real, Centre $practice, string $title, string $text): RedirectResponse
    {
        $request->session()->put(['practice_of' => $real->id, 'centre_id' => $practice->id]);

        return to_route('centre.practice')->with('message', ['kind' => 'done', 'title' => $title, 'text' => $text]);
    }

    /** @return array{Centre, PracticePerson} The real centre is asked each time: whoever has no access there any more, has none here. */
    private function who(Request $request, CentreContext $context, Updates $updates): array
    {
        $id = $request->session()->get('practice_of') ?? $request->session()->get('centre_id');
        $real = Centre::query()->whereIn('status', ['active', TryingGate::STATUS])->where('cell', config()->string('platform.cell'))->find(is_string($id) ? $id : null) ?? abort(404);
        abort_unless($updates->has(Practice::UPDATE, $real), 404);
        $me = $context->run($real->id, function () use ($request): ?PracticePerson {
            $me = StaffMember::query()->where(['account_id' => $this->account($request)->id, 'status' => 'active'])->first();

            return $me === null ? null : PracticePerson::of($me);
        });
        $me === null && abort(404);

        return [$real, $me];
    }
}
