<?php

declare(strict_types=1);

namespace App\Quality;

use App\Centres\StaffMember;
use App\Checks\Marks;
use App\Checks\Names;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Lists of a centre, and rounds with them. */
final readonly class RoundDesk
{
    private const int KEPT_DAYS = 14;

    public function __construct(private QualityRules $rules, private Marks $marks) {}

    /** @param  list<string>  $lines */
    public function list(?CheckList $old, string $name, string $kind, array $lines, int $every, bool $active): CheckList
    {
        CheckList::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($old !== null, fn ($q) => $q->whereKeyNot($old?->id))->exists() && throw ValidationException::withMessages(['name' => 'There is a list with this name already.']);
        $old !== null && $old->kind !== $kind && throw new Refusal('Another way to count needs a new list.');
        $lines = array_values(array_unique(array_filter(array_map(fn (string $l): string => Str::squish($l), $lines), fn (string $l): bool => $l !== '')));
        $kind === 'ticks' && $lines === [] && throw ValidationException::withMessages(['lines' => 'Write at least one line.']);
        // A line that stays keeps its key, so its numbers go on.
        $keys = array_column($old->lines ?? [], 'key', 'text');
        $rows = $kind === 'hands' ? $this->rules->hands() : array_map(fn (string $l): array => ['key' => $keys[$l] ?? Str::lower(Str::random(8)), 'text' => $l], $lines);
        $list = $old ?? new CheckList;
        $list->fill(['name' => $name, 'kind' => $kind, 'lines' => $rows, 'every' => $every, 'active' => $active])->save();

        return $list;
    }

    /**
     * @param  array<string, string>  $ticks  yes, no or none for each line
     * @param  array<string, array{seen: int, good: int}>  $counts
     * @param  array<string, array{words: string, file: ?string}>  $points  Words and a photo for a line that is not fine
     */
    public function round(CheckList $list, string $place, array $ticks, array $counts, string $words, string $key, StaffMember $me, array $points = [], ?Carbon $at = null): CheckRound
    {
        $first = CheckRound::query()->where('key', $key)->first();

        if ($first !== null) {
            return $first;
        }

        $list->active || throw new Refusal('This list is not used any more.');
        $answers = [];
        $good = $seen = 0;

        foreach ($list->lines as $line) {
            if ($list->kind === 'hands') {
                $c = $counts[$line['key']] ?? ['seen' => 0, 'good' => 0];
                $c['good'] > $c['seen'] && throw ValidationException::withMessages(["counts.{$line['key']}" => 'More clean hands than moments. Count again.']);
                $answers[] = [...$line, 'seen' => $c['seen'], 'good' => $c['good']];
                $seen += $c['seen'];
                $good += $c['good'];

                continue;
            }

            $said = $ticks[$line['key']] ?? null;
            $said === null && throw ValidationException::withMessages(["ticks.{$line['key']}" => 'Say yes, no or not here.']);
            $answers[] = [...$line, 'answer' => $said];
            $seen += (int) ($said !== 'none');
            $good += (int) ($said === 'yes');
        }

        $seen === 0 && throw ValidationException::withMessages(['place' => 'Nothing was looked at. Then there is nothing to save.']);

        $points = array_intersect_key($points, array_flip(array_column(array_filter($answers, fn (array $a): bool => ($a['answer'] ?? '') === 'no'), 'key')));
        $points === [] || Names::none(implode(' ', array_column($points, 'words')));
        $photos = array_map(fn (array $p): ?string => $p['file'] === null ? null : $this->marks->draw($p['file']), $points);

        // Walked without internet, sent later. A clock that is far off does not count.
        $kept = $at !== null && $at->between(now()->subDays(self::KEPT_DAYS), now()->subMinutes(2));

        return DB::transaction(function () use ($kept, $at, $list, $place, $answers, $words, $good, $seen, $me, $key, $points, $photos): CheckRound {
            $round = CheckRound::create(['list_id' => $list->id, 'place' => $place, 'answers' => $answers, 'words' => $words === '' ? null : $words, 'good' => $good, 'seen' => $seen, 'done_by' => $me->id, 'key' => $key, 'created_at' => $kept ? $at : now(), 'sent_at' => $kept ? now() : null]);

            foreach ($points as $line => $p) {
                $this->marks->keep(['round_id' => $round->id, 'line' => (string) $line], $p['words'], $photos[$line], $me);
            }

            return $round;
        });
    }
}
