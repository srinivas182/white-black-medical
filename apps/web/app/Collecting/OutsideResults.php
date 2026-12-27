<?php

declare(strict_types=1);

namespace App\Collecting;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabBench;
use App\Lab\LabResultLine;
use App\Lab\LabSample;
use App\Lab\LabWork;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Results of another laboratory. One person types them from the paper, another compares and releases: the way of LabBench. */
final readonly class OutsideResults
{
    public function __construct(private PickupDesk $visits, private Updates $updates) {}

    public function on(Centre $centre): bool
    {
        return $this->visits->on($centre) && $this->updates->has(LabBench::UPDATE, $centre);
    }

    /** @param  array{number: string, signed: string, day: string}  $paper */
    public function paper(LabWork $work, array $paper, Centre $centre): void
    {
        $country = Country::of($centre->country);
        $taken = LabSample::query()->findOrFail($work->sample_id)->taken_at?->copy()->setTimezone($country->timezone)->toDateString();
        ($paper['day'] > $country->today()->toDateString() || ($taken !== null && $paper['day'] < $taken)) && throw ValidationException::withMessages(['day' => 'The report cannot be of a day before the sample, or after today. Is it the right paper?']);
        ResultPaper::create(['result_id' => (string) LabWork::query()->findOrFail($work->id)->result_id, ...$paper]);
    }

    /** Nobody types it: a person has read the paper and put it into the file. */
    public function onPaper(string $workId, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($workId, $words, $me): void {
            $w = LabWork::query()->lockForUpdate()->findOrFail($workId);
            $w->outside && $w->state === 'todo' && $w->released_id === null || throw new Refusal('Somebody has typed this already. Look at the list again.');
            $w->update(['state' => 'off', 'first_out_at' => now(), 'seen_at' => now(), 'seen_by' => $me->id]);
            LabResultLine::create(['work_id' => $w->id, 'words' => "Came on paper, and was read. {$words}", 'actor' => $me->name]);
        });
    }

    /** @return ?array{number: string, signed: string, day: string} */
    public function of(?string $resultId): ?array
    {
        $p = $resultId === null ? null : ResultPaper::query()->where('result_id', $resultId)->first();

        return $p === null ? null : ['number' => $p->number, 'signed' => $p->signed, 'day' => Carbon::parse($p->day)->toDateString()];
    }
}
