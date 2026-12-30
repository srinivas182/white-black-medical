<?php

declare(strict_types=1);

namespace App\LastDays;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\HourChart\CareSheet;
use App\Refusal;
use App\Specialists\SpecialistBook;
use App\Wards\Admission;
use App\Wards\Stay;
use App\Wards\StayValuable;
use App\Wards\ValuableMove;
use App\Wards\WardBook;
use App\Wards\WardGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * After somebody has died: the steps and papers of the hospital, one after the other, with a name and a time.
 * Nobody is counted here, and nothing goes to the family by itself.
 */
final readonly class StepDesk
{
    public function __construct(private WardBook $book, private ActivityLog $log, private SpecialistBook $people, private WardGate $gate) {}

    /** The time, and which doctor said it. With it the sheet of this day is fixed. */
    public function time(string $stayId, string $at, string $doctor, string $words, string $key, StaffMember $me): void
    {
        $this->add($stayId, 'time', ['at' => $at, 'doctor' => $doctor, 'words' => $words], $key, 'last.time', $me);
    }

    /** @param  'done'|'skip'|'undo'  $kind */
    public function step(string $stayId, string $step, string $kind, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $step, $kind, $words, $key, $me): void {
            $sheet = $this->sheet($stayId) ?? throw new Refusal('Your hospital has not signed its steps yet.');
            in_array($step, array_column($sheet->last()['steps'], 'key'), true) || abort(404);
            $now = self::states($this->lines($stayId))[$step] ?? null;

            if (LastStep::query()->where('key', $key)->exists()) {
                return;
            }

            ($now === null) === ($kind === 'undo') && throw new Refusal($kind === 'undo' ? 'This step is open.' : 'Somebody has written this step already.');
            $this->add($stayId, $kind, ['step' => $step, 'words' => $words], $key, 'last.step', $me);
        });
    }

    public function note(string $stayId, string $words, string $key, StaffMember $me): void
    {
        $this->add($stayId, 'note', ['words' => $words], $key, 'last.step', $me);
    }

    /** Two people of the hospital read name and band before anybody is given away. */
    public function hand(string $stayId, string $to, string $company, string $second, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $to, $company, $second, $words, $key, $me): void {
            $other = StaffMember::query()->where('status', 'active')->findOrFail($second);
            $other->id !== $me->id || throw new Refusal('The second person has to be somebody else.');

            if (! LastStep::query()->where('key', $key)->exists()) {
                $this->lines($stayId)->contains('kind', 'hand') && throw new Refusal('It is written down already.');
                $this->add($stayId, 'hand', ['to' => $to, 'company' => $company, 'second' => $other->id, 'words' => $words], $key, 'last.hand', $me);
            }
        });
    }

    /**
     * Where something is still open. No number stands above it, and nobody is compared.
     *
     * @return array<string, mixed>
     */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where(['state' => 'gone', 'way' => 'died'])->where('ended_at', '>', now()->subDays(60))->orderByDesc('ended_at')->orderBy('id')->get()->toBase()->filter(fn (Stay $s): bool => $this->gate->shows($centre, $me, $s->ward_id));
        $all = LastStep::query()->whereIn('stay_id', $stays->pluck('id'))->orderBy('id')->get()->toBase()->groupBy('stay_id');
        $rows = [];

        foreach ($stays as $s) {
            $lines = $all->get($s->id) ?? new Collection;
            $steps = $this->sheet($s->id, $lines)?->last()['steps'] ?? [];
            $states = self::states($lines);
            $open = array_values(array_filter($steps, fn (array $x): bool => ! isset($states[$x['key']])));
            $hand = $lines->contains('kind', 'hand');
            $rows[] = ['id' => $s->id, 'name' => $s->patient->name(), 'number' => $s->patient->file_number, 'day' => $this->clock($s->ended_at ?? now(), $country), 'time' => $lines->contains('kind', 'time'), 'next' => $open[0]['words'] ?? null, 'open' => count($open), 'hand' => $hand, 'ready' => $steps !== [] && $open === [] && $hand];
        }

        return ['rows' => $rows, 'signed' => CareSheet::query()->where('kind', 'last')->whereNotNull('signed_at')->whereNull('off_at')->exists()];
    }

    /** @return array<string, mixed> */
    public function page(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        abort_unless($stay->way === 'died', 404);
        $this->people->read('last', $stay->patient, $me);
        $names = StaffMember::query()->get()->toBase()->pluck('name', 'id');
        $lines = $this->lines($stay->id);
        $states = self::states($lines);
        $stamp = fn (?LastStep $l): ?array => $l === null ? null : ['by' => (string) $names->get($l->staff_id), 'on' => $this->clock($l->created_at, $country), 'words' => (string) ($l->body['words'] ?? '')];
        [$time, $hand] = [$lines->where('kind', 'time')->last(), $lines->firstWhere('kind', 'hand')];
        $wishes = CareWord::query()->where(['stay_id' => $stay->id, 'kind' => 'wish'])->orderBy('id')->get()->toBase()->keyBy(fn (CareWord $w): string => (string) $w->body['topic']);

        return [
            'id' => $stay->id, 'patient' => $this->people->who($stay->patient), 'ended' => $this->clock($stay->ended_at ?? now(), $country), 'now' => $this->clock(now(), $country),
            'time' => $time === null ? null : [...(array) $stamp($time), 'at' => (string) $time->body['at'], 'doctor' => (string) $time->body['doctor']],
            'steps' => array_map(fn (array $s): array => [...$s, 'state' => isset($states[$s['key']]) ? $states[$s['key']]->kind : 'open', 'stamp' => $stamp($states[$s['key']] ?? null)], $this->sheet($stay->id, $lines)?->last()['steps'] ?? []),
            'notes' => array_values($lines->where('kind', 'note')->map($stamp)->all()), 'hand' => $hand === null ? null : [...(array) $stamp($hand), 'to' => (string) $hand->body['to'], 'company' => (string) $hand->body['company'], 'second' => (string) $names->get((string) $hand->body['second'])],
            'wishes' => (object) $wishes->map(fn (CareWord $w): string => (string) $w->body['words'])->all(), 'things' => StayValuable::query()->where('stay_id', $stay->id)->whereNotIn('id', ValuableMove::query()->where('kind', 'back')->select('valuable_id'))->count(), 'admission' => Admission::query()->where('stay_id', $stay->id)->value('id'),
            'team' => array_values(StaffMember::query()->where('status', 'active')->where('id', '<>', $me->id)->get()->sortBy('name')->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()),
        ];
    }

    /**
     * What counts for each step now.
     *
     * @param  Collection<int, LastStep>  $lines
     * @return array<string, LastStep>
     */
    private static function states(Collection $lines): array
    {
        $out = [];

        foreach ($lines->whereIn('kind', ['done', 'skip', 'undo']) as $l) {
            if ($l->kind === 'undo') {
                unset($out[(string) $l->body['step']]);
            } else {
                $out[(string) $l->body['step']] = $l;
            }
        }

        return $out;
    }

    /** @param  ?Collection<int, LastStep>  $lines */
    private function sheet(string $stayId, ?Collection $lines = null): ?CareSheet
    {
        // The sheet with which it began. A new one of the hospital does not change what runs.
        $began = ($lines ?? $this->lines($stayId))->first(fn (LastStep $l): bool => $l->sheet_id !== null)?->sheet_id;

        return $began !== null ? CareSheet::query()->findOrFail($began) : CareSheet::query()->where('kind', 'last')->whereNotNull('signed_at')->whereNull('off_at')->first();
    }

    /** @return Collection<int, LastStep> */
    private function lines(string $stayId): Collection
    {
        return LastStep::query()->where('stay_id', $stayId)->orderBy('id')->get()->toBase();
    }

    /**
     * @param  'time'|'done'|'skip'|'undo'|'note'|'hand'  $kind
     * @param  array<string, mixed>  $body
     */
    private function add(string $stayId, string $kind, array $body, string $key, string $log, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $kind, $body, $key, $log, $me): void {
            $stay = Stay::query()->findOrFail($stayId);
            $stay->way === 'died' || throw new Refusal('This page is only for somebody who has died in this stay.');

            if (! LastStep::query()->where('key', $key)->exists()) {
                LastStep::create(['stay_id' => $stay->id, 'sheet_id' => $this->sheet($stay->id)?->id, 'key' => $key, 'kind' => $kind, 'body' => $body, 'staff_id' => $me->id]);
                $this->log->centre($me, $log, [], patientId: $stay->patient_id);
            }
        });
    }

    private function clock(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
