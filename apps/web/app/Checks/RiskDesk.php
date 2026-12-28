<?php

declare(strict_types=1);

namespace App\Checks;

use App\Centres\StaffMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** Risks: how likely and how bad, in the judgement of a person. The program multiplies, it decides nothing. */
final readonly class RiskDesk
{
    /** @param  array{title: string, plan: string, likely: int, bad: int, for: string, look: string, key: string}  $said */
    public function add(array $said, string $centreId, StaffMember $me): Risk
    {
        Names::none("{$said['title']} {$said['plan']}");
        $person = $this->person($said['for']);

        return DB::transaction(function () use ($said, $centreId, $me, $person): Risk {
            // Two at the same moment do not get the same number.
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["risks:{$centreId}"]);
            $first = Risk::query()->where('key', $said['key'])->first();

            if ($first !== null) {
                return $first;
            }

            $risk = Risk::create(['number' => (int) Risk::query()->max('number') + 1, 'title' => $said['title'], 'plan' => $said['plan'], 'likely' => $said['likely'], 'bad' => $said['bad'], 'first' => $said['likely'] * $said['bad'], 'for_id' => $person->id, 'look_on' => $said['look'], 'state' => 'open', 'made_by' => $me->id, 'key' => $said['key']]);
            $this->line($risk, "Written down. What we do: {$said['plan']}", $me);

            return $risk;
        });
    }

    /**
     * Somebody has looked again. What was thought before stays in the lines.
     *
     * @param  array{plan: string, likely: int, bad: int, for: string, look: string, words: string, over: bool}  $said
     */
    public function look(string $id, array $said, StaffMember $me): Risk
    {
        Names::none("{$said['words']} {$said['plan']}");
        $person = $this->person($said['for']);

        return DB::transaction(function () use ($id, $said, $me, $person): Risk {
            $risk = Risk::query()->lockForUpdate()->findOrFail($id);
            $risk->state === 'open' || throw new Refusal('This one is over. Write it down as a new one if it comes back.');
            $new = $said['plan'] !== $risk->plan;
            $risk->update(['plan' => $said['plan'], 'likely' => $said['likely'], 'bad' => $said['bad'], 'for_id' => $person->id, 'look_on' => $said['look'], 'state' => $said['over'] ? 'closed' : 'open']);
            $this->line($risk, ($said['over'] ? 'Over: ' : '').$said['words'].($new ? ". What we do now: {$said['plan']}" : ''), $me);

            return $risk;
        });
    }

    /**
     * @param  list<string>  $likely
     * @param  list<string>  $bad
     */
    public function words(array $likely, array $bad): void
    {
        (Scale::query()->first() ?? new Scale)->fill(['likely' => $likely, 'bad' => $bad])->save();
    }

    private function person(string $id): StaffMember
    {
        return StaffMember::query()->where('status', 'active')->find($id) ?? throw new Refusal('Choose somebody who works here now.');
    }

    private function line(Risk $risk, string $words, StaffMember $me): void
    {
        RiskLine::create(['risk_id' => $risk->id, 'likely' => $risk->likely, 'bad' => $risk->bad, 'words' => $words, 'by_id' => $me->id]);
    }
}
