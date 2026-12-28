<?php

declare(strict_types=1);

namespace App\Lab;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Safety\WorkPaper;
use App\Updates\Updates;

/** Who may sign a test, why a result has to be looked at alone, and the signature itself. */
final readonly class Signatures
{
    public const string UPDATE = 'signing';

    public function __construct(private Updates $updates) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** The number stands under the signature. When none is written down the page says so: nobody is locked out by a computer. */
    public function write(LabWork $work, string $result, string $kind, string $words, ?string $group, StaffMember $me): LabSign
    {
        $paper = WorkPaper::query()->where(['staff_member_id' => $me->id, 'kind' => 'hpcsa', 'gone' => false])->where('ends_on', '>=', now(Country::zone())->toDateString())->first();

        return LabSign::create(['work_id' => $work->id, 'result_id' => $result, 'kind' => $kind, 'group_id' => $group, 'words' => $words === '' ? null : $words, 'signed_by' => $me->id, 'name' => $me->name, 'paper' => $paper?->number, 'pathologist' => $me->may(Ability::SignResults)]);
    }

    /**
     * Why this one cannot be signed together with others. Empty: it can.
     *
     * @param  ?LabResult  $before  The last one of the same test and person
     * @return list<string> Keys of lab.json
     */
    public function why(LabResult $result, LabTest $test, ?LabResult $before, bool $machine, StaffMember $me): array
    {
        $parts = array_column($test->parts ?? [], null, 'key');
        $old = array_column($before->values ?? [], 'value', 'key');
        $why = [];

        foreach ($result->values as $v) {
            $part = $parts[$v['key']] ?? null;
            $v['flag'] === 'none' && $why[] = 'none';
            ! in_array($v['flag'], ['', 'none'], true) && $why[] = 'odd';
            $v['kind'] === 'words' && $why[] = 'free';
            // The laboratory has changed what a result looks like since it was typed.
            $part === null && $why[] = 'changed';

            if ($part !== null && $v['kind'] === 'number') {
                $now = ValueReader::number($v['value']);
                $now !== null && (($part['least'] !== '' && $now < (float) $part['least']) || ($part['most'] !== '' && $now > (float) $part['most'])) && $why[] = 'far';
                self::jumps($part['jump'] ?? '', $v['value'], $old[$v['key']] ?? '') && $why[] = 'jump';
            }
        }

        $test->grouped || $why[] = 'alone';
        $test->careful && $why[] = 'careful';
        $result->words !== null && $why[] = 'words';
        $result->version > 1 && $why[] = 'again';
        $result->typed_by === $me->id && $why[] = 'mine';
        $machine || $why[] = 'machine';

        return array_values(array_unique($why));
    }

    /** Further away from the last one than the laboratory finds normal, in percent. Without a number of the laboratory we do not judge. */
    public static function jumps(string $percent, string $now, string $before): bool
    {
        [$n, $b] = [ValueReader::number($now), ValueReader::number($before)];

        if ($percent === '' || $n === null || $b === null) {
            return false;
        }

        return $b === 0.0 ? $n !== 0.0 : round(abs($n - $b) / abs($b) * 100, 6) > (float) $percent;
    }
}
