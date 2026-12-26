<?php

declare(strict_types=1);

namespace App\Start;

use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Connections\Connections;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Diary\WorkHours;
use App\Patients\Patient;
use App\Prices\ServicePrice;
use App\Refusal;
use Illuminate\Support\Carbon;

/** From the first sign-in to the first patient. The platform looks what is there, nobody ticks a box. */
final readonly class StartGuide
{
    public const string UPDATE = 'start-guide';

    public function __construct(private StartRules $rules, private Connections $connections) {}

    /**
     * Called inside the centre. What HQ may know is written down on the way.
     *
     * @return array{steps: list<array<string, mixed>>, done: int, of: int, next: ?array<string, mixed>, ready: bool, opened: string, days: int, hours: ?int}
     */
    public function of(Centre $centre): array
    {
        $row = $this->look($centre);
        $steps = array_map(fn (array $s): array => [...$s, 'done' => in_array($s['key'], $row->done, true), 'skipped' => in_array($s['key'], $row->skipped, true)], $this->rules->steps);
        $open = array_values(array_filter($steps, fn (array $s): bool => ! $s['done'] && ! $s['skipped']));
        $zone = Country::of($centre->country)->timezone;

        return [
            'steps' => $steps, 'done' => count($steps) - count($open), 'of' => count($steps), 'next' => $open[0] ?? null, 'ready' => $open === [], 'opened' => $centre->created_at->copy()->setTimezone($zone)->toDateString(),
            'days' => (int) $centre->created_at->diffInDays(now()), 'hours' => $row->seen_at === null ? null : max(1, (int) round($centre->created_at->diffInHours($row->seen_at))),
        ];
    }

    /** Ready stays ready: a centre that stops a price later does not fall back. */
    public function isReady(Centre $centre): bool
    {
        return CentreStart::query()->whereKey($centre->id)->whereNotNull('ready_at')->exists();
    }

    public function look(Centre $centre): CentreStart
    {
        $row = CentreStart::query()->find($centre->id) ?? new CentreStart(['for_centre_id' => $centre->id, 'moved_at' => $centre->created_at]);

        if ($row->ready_at !== null) {
            return $row;
        }

        $patients = Patient::query()->count();
        $seen = Visit::query()->where('state', VisitState::Done)->min('done_at');
        $facts = [
            'team' => StaffMember::query()->whereIn('status', ['active', 'invited'])->count() > 1, 'prices' => ServicePrice::query()->exists(), 'address' => (string) BillSettings::current()->address !== '', 'hours' => WorkHours::query()->exists(),
            'messages' => $this->connections->ready('sms') !== null || $this->connections->ready('whatsapp') !== null, 'practice' => Centre::query()->where('practice_of', $centre->id)->exists(),
            'patients' => $patients > 0, 'visit' => Visit::query()->exists(), 'seen' => $seen !== null,
        ];
        // What was done once stays done.
        $done = array_values(array_intersect(array_column($this->rules->steps, 'key'), array_unique([...$row->done, ...array_keys(array_filter($facts))])));
        $row->fill(['patients' => $patients, 'seen_at' => $row->seen_at ?? ($seen === null ? null : Carbon::parse($seen))]);
        count($done) > count($row->done) && $row->fill(['done' => $done, 'moved_at' => now()]);
        array_diff(array_column($this->rules->steps, 'key'), $done, $row->skipped) === [] && $row->fill(['ready_at' => now()]);
        $row->isDirty() && $row->save();

        return $row;
    }

    /** "Not for us now". Only for steps without which a visit still works. */
    public function skip(Centre $centre, string $step, bool $skip): void
    {
        $about = array_values(array_filter($this->rules->steps, fn (array $s): bool => $s['key'] === $step))[0] ?? abort(404);
        $about['skip'] || throw new Refusal('A visit does not work without this step.');
        $row = $this->look($centre);
        $row->update(['skipped' => $skip ? array_values(array_unique([...$row->skipped, $step])) : array_values(array_diff($row->skipped, [$step]))]);
        $this->look($centre);
    }
}
