<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Desk\DeskPack;
use App\Desk\DeskRules;
use App\Desk\DeskSync;
use App\Desk\DeskTap;
use App\Http\Requests\DeskTapRequest;
use App\Identity\QuietSession;
use App\Patients\DoublesFound;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The desk without internet: gets a computer ready, gives it the list of today, and takes what it did. The page itself is /desk. */
final class DeskController extends CentreController
{
    public const string UPDATE = 'desk-offline';

    public function index(Request $request, DeskRules $rules): Response
    {
        $this->open($request);
        $country = Country::of($this->centre($request)->country);
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $here = fn (Carbon $c): string => $c->copy()->setTimezone($country->timezone)->format('j M, H:i');
        $week = DeskTap::query()->where('created_at', '>=', $country->today()->subDays(6))->get(['kind', 'state', 'happened_at', 'created_at']);

        return Inertia::render('centre/Desk', [
            ...$this->frame($request),
            'taps' => array_values(DeskTap::query()->orderByDesc('created_at')->orderByDesc('id')->limit(40)->get()->map(fn (DeskTap $t): array => ['id' => $t->id, 'what' => $rules->title($t->kind), 'words' => $t->words ?? '', 'byHand' => $t->state === 'by_hand', 'at' => $here($t->happened_at), 'came' => $here($t->created_at), 'by' => $names[$t->staff_member_id] ?? '', 'visit' => $t->visit_id, 'bill' => $t->bill_id])->all()),
            'numbers' => ['week' => $week->count(), 'byHand' => $week->where('state', 'by_hand')->count(), 'longest' => (int) $week->max(fn (DeskTap $t): float => $t->happened_at->diffInMinutes($t->created_at))],
            'kinds' => array_values(collect($rules->kinds)->map(fn (string $title, string $kind): array => ['name' => $title, 'value' => $week->where('kind', $kind)->count()])->filter(fn (array $r): bool => $r['value'] > 0)->sortByDesc('value')->all()),
        ]);
    }

    /** The computer asks for this by itself every few minutes. That does not keep anybody signed in. */
    public function pack(Request $request, DeskPack $pack): JsonResponse
    {
        $this->open($request);
        $session = $request->session();
        $session instanceof Store && QuietSession::start($session);

        return response()->json($pack->today($this->centre($request), $this->me($request)))->header('Cache-Control', 'no-store');
    }

    /** Also when the update is off again: nothing that a desk did may be lost. */
    public function take(DeskTapRequest $request, DeskSync $sync): JsonResponse
    {
        $this->allow($request, Ability::RegisterPatients);
        $this->same($request);

        try {
            $tap = $sync->take($request->said(), $this->centre($request), $this->me($request));
        } catch (DoublesFound $e) {
            return response()->json(['state' => 'doubles', 'list' => $e->doubles]);
        } catch (Refusal $e) {
            return response()->json(['state' => 'stopped', 'text' => $e->getMessage()]);
        }

        return response()->json(['state' => 'done', 'text' => $tap->words ?? '', 'visit' => $tap->visit_id, 'now' => now()->utc()->toIso8601ZuluString('millisecond')]);
    }

    public function byHand(Request $request, DeskSync $sync, DeskRules $rules): JsonResponse
    {
        $this->allow($request, Ability::RegisterPatients);
        $this->same($request);
        $said = $request->validate(['key' => ['required', 'uuid'], 'kind' => ['required', Rule::in([...array_keys($rules->kinds), 'lost'])], 'at' => ['required', 'date'], 'why' => ['required', 'string', 'max:200']], ['why.*' => 'Write in a few words how it was solved.']);
        $sync->byHand($said['key'], $said['kind'], $said['at'], str($said['why'])->squish()->toString(), Country::of($this->centre($request)->country), $this->me($request));

        return response()->json(['state' => 'done', 'text' => '', 'visit' => null, 'now' => now()->utc()->toIso8601ZuluString('millisecond')]);
    }

    /** What waits belongs to one person in one centre. Another one who is signed in now must not send it. */
    private function same(Request $request): void
    {
        abort_unless($request->string('person_id')->toString() === $this->me($request)->id, 409, 'Somebody else is signed in on this computer, or another centre is open.');
    }

    private function open(Request $request): void
    {
        app(Updates::class)->has(self::UPDATE, $this->centre($request)) || abort(404);
        $this->allow($request, Ability::RegisterPatients);
    }
}
