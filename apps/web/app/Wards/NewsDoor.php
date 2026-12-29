<?php

declare(strict_types=1);

namespace App\Wards;

use App\Centres\Centre;
use App\Country\Country;
use App\Look\Looks;
use App\Patients\Patient;
use App\Refusal;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The page for one person of the family. No account: a link, and a code that the patient or the ward says. */
final readonly class NewsDoor
{
    private const string WRONG = 'The code does not fit, or this page is closed. After 5 wrong codes it closes. Ask for a new code.';

    public function __construct(private CentreContext $context, private WardRules $rules, private Looks $looks, private VisitBook $visits) {}

    /** The link leaves the address at once. It opens nothing yet, and says nothing. */
    public function enter(Request $request, string $token): void
    {
        $request->session()->forget('family');
        $request->session()->put('family_at', NewsDesk::linkPrint($token));
    }

    public function open(Request $request, string $code): void
    {
        $print = $request->session()->get('family_at');
        $fits = ! is_string($print) ? null : $this->within($print, function (Relative $person) use ($code): array {
            return [DB::transaction(function () use ($person, $code): bool {
                $person = Relative::query()->lockForUpdate()->findOrFail($person->id);

                if ($person->stopped_at !== null) {
                    return false;
                }

                $fits = hash_equals(NewsDesk::codePrint($person->code), NewsDesk::codePrint($code));
                $tries = $fits ? 0 : $person->tries + 1;
                $person->update(['tries' => $tries, 'stopped_at' => $tries >= $this->rules->newsTries ? now() : null]);
                FamilyLook::create(['relative_id' => $person->id, 'fits' => $fits]);

                return $fits;
            })];
        });
        ($fits[0] ?? false) || throw new Refusal(self::WRONG);
        $request->session()->regenerate();
        $request->session()->put('family', ['print' => $print, 'until' => now()->addMinutes($this->rules->newsMinutes)->getTimestamp()]);
    }

    /** @return ?array<string, mixed> Null: nothing is open */
    public function page(Request $request): ?array
    {
        $open = $request->session()->get('family');

        return ! is_array($open) || $open['until'] < now()->getTimestamp() ? null : $this->within((string) $open['print'], function (Relative $person, Centre $centre, FamilyYes $yes): array {
            $country = Country::of($centre->country);
            $stay = $person->stay_id === null ? null : Stay::query()->find($person->stay_id);
            $mayKnow = in_array('here', $yes->topics, true);

            return [
                'centre' => $this->looks->of($centre)->name(), 'look' => $this->looks->of($centre)->front(), 'patient' => Patient::query()->withoutGlobalScope('real')->findOrFail($person->patient_id)->first_name, 'person' => $person->name, 'topics' => $yes->topics,
                // What was taken out of the yes is not shown any more, also when it was told before.
                'news' => array_values(FamilyNews::query()->where('relative_id', $person->id)->orderByDesc('created_at')->orderByDesc('id')->get()->filter(fn (FamilyNews $n): bool => in_array($this->rules->news[$n->kind]['topic'], $yes->topics, true))
                    ->map(fn (FamilyNews $n): array => ['id' => $n->id, 'kind' => $n->kind, 'words' => $n->words, 'at' => $n->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')])->all()),
                'visits' => $mayKnow && $stay !== null && in_array($stay->state, ['asked', 'in'], true) ? $this->visits->of(NewsReport::ward($stay), $centre) : null, 'today' => $country->today()->toDateString(),
            ];
        });
    }

    public function leave(Request $request): void
    {
        $request->session()->forget(['family', 'family_at']);
    }

    /**
     * @param  Closure(Relative, Centre, FamilyYes): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function within(string $print, Closure $work): ?array
    {
        $link = DB::table('family_links')->where('fingerprint', $print)->first();
        $centre = $link === null ? null : Centre::query()->where('status', 'active')->find((string) $link->for_centre_id);

        return $centre === null ? null : $this->context->run($centre->id, function () use ($link, $centre, $work): ?array {
            $person = Relative::query()->find((string) $link->relative_id);
            $yes = $person === null ? null : NewsDesk::last($person->id);

            // The answer of this moment counts, not the one from when the page was opened.
            return $person === null || $yes === null || ! $yes->yes || ! app(NewsDesk::class)->on($centre) || ! $this->lasts($person) ? null : $work($person, $centre, $yes);
        });
    }

    /** Until the stay is over, and a few days longer. After a death at once: nobody reads "is looked after" then. */
    private function lasts(Relative $person): bool
    {
        if ($person->stay_id === null) {
            return StayPlan::query()->whereKey($person->plan_id)->where('state', 'planned')->exists();
        }

        $stay = Stay::query()->findOrFail($person->stay_id);

        return in_array($stay->state, ['asked', 'in'], true) || ($stay->state === 'gone' && $stay->way !== 'died' && $stay->ended_at !== null && $stay->ended_at->gt(now()->subDays($this->rules->newsDaysAfter)));
    }
}
