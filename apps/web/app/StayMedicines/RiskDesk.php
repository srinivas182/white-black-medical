<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Refusal;
use App\Scripts\ScriptWarnings;
use App\Wards\WardBook;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who has to be looked at first. The hospital writes the points, a second person signs. We deliver none, and no word of a medicine.
 *
 * @phpstan-type Facts array{medicines: Collection<int, StayMedicine>, allergies: list<string>, age: int, list: bool}
 */
final readonly class RiskDesk
{
    /** These need a number, and this one needs words. */
    private const array NUMBER = ['many', 'older', 'younger'];

    public function __construct(private WardBook $book, private ActivityLog $log) {}

    /** @param  array{replaces: ?string, name: string, source: string, parts: list<array{kind: string, points: int, from: ?int, words: string}>, first: int}  $said */
    public function save(array $said, StaffMember $me): void
    {
        $this->book->alone(function () use ($said, $me): void {
            $old = $said['replaces'] === null ? null : MedicineRiskRule::query()->whereNull('off_at')->findOrFail($said['replaces']);
            $parts = [];

            foreach ($said['parts'] as $i => $p) {
                $words = $p['kind'] === 'words' ? array_values(array_unique(array_filter(array_map(fn (string $w): string => str($w)->squish()->lower()->toString(), preg_split('/[,;\n]+/', $p['words']) ?: []), fn (string $w): bool => mb_strlen($w) >= 3))) : [];
                $p['kind'] === 'words' && $words === [] && throw ValidationException::withMessages(["parts.{$i}.words" => 'Write at least one word, with 3 letters or more.']);
                in_array($p['kind'], self::NUMBER, true) && $p['from'] === null && throw ValidationException::withMessages(["parts.{$i}.from" => 'Write a number.']);
                $parts[] = ['kind' => $p['kind'], 'points' => $p['points'], 'from' => in_array($p['kind'], self::NUMBER, true) ? $p['from'] : null, 'words' => $words];
            }

            // There is one list for the hospital: two drafts would only confuse.
            MedicineRiskRule::query()->whereNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            MedicineRiskRule::create(['replaces_id' => $old === null || $old->signed_at !== null ? $old?->id : $old->replaces_id, 'name' => $said['name'], 'source' => $said['source'], 'parts' => $parts, 'first_from' => $said['first'], 'made_by' => $me->id]);
            $this->log->centre($me, 'medicine.risk_written', ['what' => $said['name']]);
        });
    }

    public function sign(string $id, string $as, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $as, $me): void {
            $rule = MedicineRiskRule::query()->whereNull('off_at')->findOrFail($id);
            $rule->signed_at === null || throw new Refusal('These points are signed already.');
            $rule->made_by !== $me->id || throw new Refusal('Another person has to read and sign what you wrote.');
            $me->may(Ability::CheckStayMedicines) || $me->may(Ability::OrderStayMedicines) || throw new Refusal('A pharmacist or a doctor signs this.');
            MedicineRiskRule::query()->whereNotNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $rule->update(['signed_by' => $me->id, 'signed_as' => $as, 'signed_at' => now()]);
            $this->log->centre($me, 'medicine.risk_signed', ['what' => $rule->name]);
        });
    }

    public function off(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $rule = MedicineRiskRule::query()->whereNull('off_at')->findOrFail($id);
            $rule->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'medicine.risk_off', ['what' => $rule->name]);
        });
    }

    public static function signed(): ?MedicineRiskRule
    {
        return MedicineRiskRule::query()->whereNotNull('signed_at')->whereNull('off_at')->first();
    }

    /**
     * Each reason with its points, in the words of a person. Nobody sees a number without the reasons.
     *
     * @param  Facts  $facts
     * @return array{points: int, why: list<array{words: string, points: int}>}
     */
    public function points(MedicineRiskRule $rule, array $facts): array
    {
        $why = [];

        foreach ($rule->parts as $p) {
            $found = $this->found($p, $facts);
            $found === null || $why[] = ['words' => $found, 'points' => $p['points']];
        }

        return ['points' => array_sum(array_column($why, 'points')), 'why' => $why];
    }

    /**
     * Words that stand in a medicine and in the allergies. This one never waits for a rule.
     *
     * @param  list<string>  $allergies
     * @return list<string>
     */
    public static function same(StayMedicine $m, array $allergies): array
    {
        return array_values(array_intersect(ScriptWarnings::words($m->details['name']), ScriptWarnings::words(implode(' ', $allergies))));
    }

    /**
     * @param  array{kind: string, points: int, from: ?int, words: list<string>}  $p
     * @param  Facts  $facts
     */
    private function found(array $p, array $facts): ?string
    {
        $now = $facts['medicines'];
        $from = (int) $p['from'];
        $names = fn (Collection $of): string => $of->map(fn (StayMedicine $m): string => $m->details['name'])->unique()->implode(', ');

        switch ($p['kind']) {
            case 'allergy':
                $hit = $now->filter(fn (StayMedicine $m): bool => self::same($m, $facts['allergies']) !== []);

                return $hit->isEmpty() ? null : "Allergy: {$names($hit)}";
            case 'words':
                $hit = $now->filter(fn (StayMedicine $m): bool => array_any($p['words'], fn (string $w): bool => str_contains(mb_strtolower($m->details['name']), $w)));

                return $hit->isEmpty() ? null : "On your list: {$names($hit)}";
            case 'twice':
                $all = $now->flatMap(fn (StayMedicine $m): array => ScriptWarnings::words($m->details['name']))->countBy()->filter(fn (int $n): bool => $n > 1)->keys();

                return $all->isEmpty() ? null : "Twice: {$all->implode(', ')}";
            case 'unknown': return $facts['allergies'] === [] ? 'Nobody wrote down anything about allergies' : null;
            case 'many': return $now->count() >= $from ? "{$now->count()} medicines" : null;
            case 'older': return $facts['age'] >= $from ? "{$facts['age']} years old" : null;
            case 'younger': return $facts['age'] < $from ? "{$facts['age']} years old" : null;
            default: return $facts['list'] ? 'The list from home is not compared yet' : null;
        }
    }
}
