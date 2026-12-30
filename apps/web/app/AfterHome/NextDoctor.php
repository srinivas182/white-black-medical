<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Country\Country;
use App\Look\Looks;
use App\Patients\Deaths;
use App\Patients\Patient;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Wards\Stay;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The page of the next doctor. No account: the link says which report, and a code that came another way opens it.
 * Look only. Each click asks again if the door is still open.
 */
final readonly class NextDoctor
{
    public function __construct(private CentreContext $context, private AfterRules $rules, private AfterDesk $desk) {}

    /** The link leaves the address at once. It opens nothing yet. */
    public function enter(Request $request, string $token): void
    {
        $request->session()->forget(['next', 'next_at']);
        $found = DB::table('next_door_links')->where('fingerprint', NextDesk::linkPrint($token))->where('ends_at', '>', now())->first();
        $found === null || $request->session()->put('next_at', ['centre' => (string) $found->for_centre_id, 'door' => (string) $found->door_id]);
    }

    public function open(Request $request, string $code): void
    {
        $at = $request->session()->get('next_at');
        $fits = is_array($at) ? $this->within($at, fn (NextDoor $door): array => [DB::transaction(function () use ($door, $code): bool {
            $door = NextDoor::query()->lockForUpdate()->findOrFail($door->id);

            if ($door->state !== 'open') {
                return false;
            }

            $fits = hash_equals((string) $door->code_print, NextDesk::codePrint($code));
            $tries = $fits ? 0 : $door->tries + 1;
            $door->update(['tries' => $tries, ...($fits && $door->read_at === null ? ['read_at' => now()] : []), ...($tries >= $this->rules->number('tries') ? ['state' => 'stopped', 'stopped_why' => 'codes'] : [])]);
            $this->line($door, $fits ? 'opened' : 'wrong', null, (string) str()->uuid());

            return $fits;
        })]) : null;
        ($fits[0] ?? false) || throw new Refusal("The code does not fit to this link. After {$this->rules->number('tries')} wrong codes the page closes.");
        // A new session number, so nobody goes on with an old one.
        $request->session()->regenerate();
        $request->session()->put('next', [...$at, 'until' => now()->addMinutes($this->rules->number('openMinutes'))->getTimestamp()]);
    }

    /** @return ?array<string, mixed> Null: nothing is open */
    public function page(Request $request): ?array
    {
        return $this->inside($request, function (NextDoor $door, Centre $centre): array {
            $country = Country::of($centre->country);
            $report = NextReport::query()->findOrFail($door->report_id);
            $stay = Stay::query()->findOrFail($report->stay_id);
            $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($stay->patient_id);
            $look = app(Looks::class)->of($centre);

            return [
                'who' => $door->who, 'until' => $door->until?->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'centre' => $look->name(), 'look' => $look->front(),
                'patient' => ['name' => $patient->name(), 'birthDate' => $patient->birth_date, 'number' => $patient->file_number], 'from' => $stay->in_at?->copy()->setTimezone($country->timezone)->toDateString(), 'gone' => $stay->ended_at?->copy()->setTimezone($country->timezone)->toDateString(),
                'report' => app(NextPages::class)->report($report, $country), 'took' => NextLook::query()->where(['door_id' => $door->id, 'what' => 'took'])->exists(), 'talk' => app(NextPages::class)->talk($door, $country),
            ];
        });
    }

    /** "I have it, and I go on with it." The hospital sees who. */
    public function took(Request $request, string $by, string $key): void
    {
        $this->say($request, 'took', null, $by, $key);
    }

    public function ask(Request $request, string $words, string $key): void
    {
        $this->say($request, 'asked', $words, null, $key);
    }

    private function say(Request $request, string $what, ?string $words, ?string $by, string $key): void
    {
        $done = $this->inside($request, fn (NextDoor $door): array => DB::transaction(function () use ($door, $what, $words, $by, $key): array {
            NextDoor::query()->lockForUpdate()->findOrFail($door->id);
            $old = NextLook::query()->where('door_id', $door->id)->get();

            if ($old->contains('key', $key) || ($what === 'took' && $old->contains('what', 'took'))) {
                return [];
            }

            $what === 'asked' && $old->where('what', 'asked')->count() >= $this->rules->number('looks') && throw new Refusal('That are many questions. Please call the hospital, the number stands here.');
            $this->line($door, $what, $words === null ? null : ['words' => $words], $key, $by);
            app(ActivityLog::class)->centre(null, $what === 'took' ? 'next.took' : 'next.question', [], actor: $by ?? $door->who['name'], patientId: Stay::query()->findOrFail(NextReport::query()->findOrFail($door->report_id)->stay_id)->patient_id);

            return [];
        }));
        $done ?? throw new Refusal('The page is closed now. Type the code again, or call the hospital.');
    }

    /** @param  ?array{words: string}  $words */
    private function line(NextDoor $door, string $what, ?array $words, string $key, ?string $by = null): void
    {
        NextLook::create(['door_id' => $door->id, 'key' => $key, 'what' => $what, 'words' => $words, 'by' => $by ?? $door->who['name']]);
    }

    /**
     * @param  Closure(NextDoor, Centre): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function inside(Request $request, Closure $work): ?array
    {
        $open = $request->session()->get('next');

        return ! is_array($open) || $open['until'] < now()->getTimestamp() ? null : $this->within($open, $work);
    }

    /**
     * @param  array<string, mixed>  $at
     * @param  Closure(NextDoor, Centre): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function within(array $at, Closure $work): ?array
    {
        $centre = Centre::query()->where('status', 'active')->find((string) $at['centre']);

        return $centre === null ? null : $this->context->run($centre->id, function () use ($at, $centre, $work): ?array {
            $door = NextDoor::query()->where('state', 'open')->where('until', '>', now())->find((string) $at['door']);

            if ($door === null || ! $this->desk->on($centre) || Deaths::has(Stay::query()->findOrFail(NextReport::query()->findOrFail($door->report_id)->stay_id)->patient_id)) {
                return null;
            }

            return $work($door, $centre);
        });
    }
}
