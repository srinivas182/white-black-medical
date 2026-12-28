<?php

declare(strict_types=1);

namespace App\Updates;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Messages\Messenger;
use App\Refusal;
use App\ResultWatch\ResultWatch;
use App\Shop\Vendor;
use Illuminate\Support\Facades\DB;

/** HQ gives an update to a few centres, then to more. Forward only a person decides, back also the computer. */
final readonly class UpdateDesk
{
    private const string SELF = 'Black and White Medicals';

    public function __construct(private UpdateRules $rules, private Updates $updates, private ActivityLog $log, private Messenger $messenger, private ResultWatch $results) {}

    /** @param list<string> $centres */
    public function start(string $key, array $centres, bool $lawChecked, HqMember $by): Update
    {
        $news = $this->rules->all[$key] ?? abort(404);
        // Two people may press at the same time.
        DB::statement("select pg_advisory_xact_lock(hashtext('updates'))");
        $row = Update::query()->find($key);

        if ($row !== null && $row->state !== 'back') {
            throw new Refusal('This update is out already.');
        }

        if (Update::query()->whereIn('state', ['running', 'paused'])->count() >= $this->rules->number('atOnce')) {
            throw new Refusal("Not more than {$this->rules->number('atOnce')} updates at the same time. Otherwise nobody knows which one made a problem.");
        }

        if ($news['care'] && ! $lawChecked) {
            throw new Refusal('This one changes how care is given. Check first if '.Country::here()->offices['medicines'].' has to be told, and tick it.');
        }

        if (isset($news['law']) && ! $lawChecked) {
            throw new Refusal('This one waits for a lawyer. Tick it only when you have the answer in writing.');
        }

        $vendors = $this->rules->forVendors($key);
        [$one, $many] = $vendors ? ['vendor', 'vendors'] : ['centre', 'centres'];
        $found = $vendors
            ? Vendor::query()->whereKey($centres)->where('stage', 'active')->where('news_pace', '<>', 'last')->pluck('id')
            : Centre::query()->whereKey($centres)->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->where('news_pace', '<>', 'last')->pluck('id');
        $count = $found->count();

        if ($count !== count(array_unique($centres)) || $count < $this->rules->number('firstLeast') || $count > $this->rules->number('firstMost')) {
            throw new Refusal("Choose {$this->rules->number('firstLeast')} to {$this->rules->number('firstMost')} open {$many}. Not one that wants new things last.");
        }

        $row = Update::query()->updateOrCreate(['key' => $key], ['state' => 'running', 'percent' => 0, 'first' => array_values($found->all()), 'step' => ($row->step ?? 0) + 1, 'why' => null, 'started_at' => now(), 'step_at' => now()]);
        // A new start is judged by new numbers.
        DB::table('update_voices')->where('update_key', $key)->delete();
        $this->write($row, $by, ($count === 1 ? "gave it to 1 {$one} first" : "gave it to {$count} {$many} first").(isset($news['law']) ? ', and says that the lawyer has said yes' : ''));

        return $row;
    }

    public function next(string $key, HqMember $by): Update
    {
        $row = $this->row($key, ['running']);
        $stops = $this->stops($row, $this->health($row));

        if ($stops !== null) {
            throw new Refusal($stops);
        }

        $percent = $this->rules->after($row->percent);
        $many = $this->rules->forVendors($key) ? 'vendors' : 'centres';
        $row->update($percent === null ? ['state' => 'done', 'step_at' => now()] : ['percent' => $percent, 'step' => $row->step + 1, 'step_at' => now()]);
        $this->write($row, $by, match ($percent) {
            null => 'finished it: it belongs to the program now', 100 => "gave it to all {$many}", default => "gave it to {$percent}% of the {$many}"
        });

        return $row;
    }

    /** Why the next wave has to wait, or null. */
    public function stops(Update $row, UpdateHealth $health): ?string
    {
        $until = $row->step_at->copy()->addHours($this->rules->number('restHours'));

        return match (true) {
            $row->state === 'paused' => 'It is paused. Look first, then go on or take it back.',
            $health->verdict !== 'good' => $health->words.'.',
            $until->isFuture() => 'Each step rests a day. The next one is open from '.$until->setTimezone(Country::zone())->format('D j M, H:i').'.',
            // Results of patients have numbers of their own.
            default => $this->results->stops($row->key),
        };
    }

    public function pause(string $key, string $why, HqMember $by): void
    {
        $row = $this->row($key, ['running']);
        $row->update(['state' => 'paused', 'why' => $why]);
        $this->write($row, $by, "paused it: {$why}");
    }

    /** After a look. The step begins again, with new numbers and without the old complaints. */
    public function goOn(string $key, string $why, HqMember $by): void
    {
        $row = $this->row($key, ['paused']);
        $row->update(['state' => 'running', 'why' => null, 'step' => $row->step + 1, 'step_at' => now()]);
        $this->write($row, $by, "looked and lets it go on: {$why}");
    }

    public function back(string $key, string $why, ?HqMember $by): void
    {
        $row = $this->row($key, ['running', 'paused', 'done']);
        $row->update(['state' => 'back', 'why' => $why]);
        $this->write($row, $by, 'took it back from every '.($this->rules->forVendors($key) ? 'vendor' : 'centre').": {$why}");
        $by === null && $this->tell($row, $why, 'went back by itself');
    }

    /**
     * Each minute.
     *
     * @return list<string> What it did
     */
    public function watch(): array
    {
        $did = [];

        foreach (Update::query()->where('state', '<>', 'back')->where('state', '<>', 'done')->pluck('key') as $key) {
            DB::transaction(function () use ($key, &$did): void {
                $row = $this->row($key, ['running', 'paused'], true);

                if ($row === null) {
                    return;
                }

                $health = $this->health($row);

                if ($health->verdict === 'bad') {
                    $this->back($key, $health->words, null);
                    $did[] = "{$key} went back";
                } elseif ($health->verdict === 'ask' && $row->state === 'running') {
                    $row->update(['state' => 'paused', 'why' => $health->words]);
                    $this->write($row, null, "paused it: {$health->words}");
                    $this->tell($row, $health->words, 'is paused and needs you');
                    $did[] = "{$key} is paused";
                } elseif ($row->state === 'running' && ($bad = $this->results->bad($key, $row)) !== null) {
                    // Never back by itself: a result that is gone is worse than a late one.
                    $row->update(['state' => 'paused', 'why' => $bad]);
                    $this->write($row, null, "paused it: {$bad}");
                    $this->tell($row, $bad, 'is paused and needs you');
                    $did[] = "{$key} is paused";
                }
            });
        }

        return $did;
    }

    public function health(Update $row): UpdateHealth
    {
        // With it: this step. Without it: since the start, because at the end nobody is without it.
        $sum = fn (bool $with): array => (array) DB::table('update_counts')->where(['update_key' => $row->key, 'with_it' => $with])->when($with, fn ($q) => $q->where('step', $row->step), fn ($q) => $q->where('hour', '>=', $row->started_at->copy()->startOfHour()))
            ->selectRaw('coalesce(sum(pages), 0)::int as pages, coalesce(sum(errors), 0)::int as errors, coalesce(sum(slow), 0)::int as slow')->first();
        $voices = DB::table('update_voices')->where('update_key', $row->key)->where('updated_at', '>', $row->step_at)->get();
        /** @var array{pages: int, errors: int, slow: int} $with */
        $with = $sum(true);
        /** @var array{pages: int, errors: int, slow: int} $without */
        $without = $sum(false);

        return UpdateHealth::read($this->rules, $with, $without, $voices->where('good', false)->unique('for_centre_id')->count(), $voices->where('good', true)->unique('for_centre_id')->count());
    }

    /**
     * @param  list<string>  $states
     * @return ($quiet is true ? ?Update : Update)
     */
    private function row(string $key, array $states, bool $quiet = false): ?Update
    {
        $row = Update::query()->lockForUpdate()->find($key);

        if ($row !== null && in_array($row->state, $states, true)) {
            return $row;
        }

        return $quiet ? null : throw new Refusal('Somebody was faster. Look again at the page.');
    }

    private function write(Update $row, ?HqMember $by, string $text): void
    {
        DB::table('update_events')->insert(['update_key' => $row->key, 'actor' => $by !== null ? $by->name : self::SELF, 'text' => mb_substr($text, 0, 400), 'created_at' => now()]);
        $by !== null && $this->log->hq($by, 'update.step', ['update' => $this->rules->all[$row->key]['title'], 'text' => $text]);
        $this->updates->forget();
    }

    private function tell(Update $row, string $why, string $what): void
    {
        foreach (HqMember::query()->where('role', 'hq-super-admin')->get() as $member) {
            $phone = Account::query()->find($member->account_id)?->phone;
            $phone === null || $this->messenger->fromHq('update_news', ['news' => ($this->rules->all[$row->key]['title'] ?? $row->key)." {$what}: {$why}.", 'link' => route('hq.update', $row->key)], (string) $phone, "update:{$row->key}");
        }
    }
}
