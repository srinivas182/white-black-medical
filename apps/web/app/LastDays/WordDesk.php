<?php

declare(strict_types=1);

namespace App\LastDays;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Deaths;
use App\Refusal;
use App\Specialists\SpecialistBook;
use App\Updates\Updates;
use App\Wards\ShiftPages;
use App\Wards\Stay;
use App\Wards\WardBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Wishes of the patient, and decisions of doctors. The program writes them down, and never decides.
 * Where nothing stands, nothing was said: the program gives it no meaning.
 *
 * @phpstan-type Decision array{id: int, words: string, talked: string, until: string, by: string, byId: string, at: string, second: ?array{by: string, at: string}, state: string, off: ?array{by: string, at: string, why: string}}
 */
final readonly class WordDesk
{
    public const string UPDATE = 'last-days';

    public function __construct(private WardBook $book, private Updates $updates, private ActivityLog $log, private SpecialistBook $people) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    public function wish(string $stayId, string $topic, string $words, string $by, string $key, StaffMember $me): void
    {
        $this->add($stayId, 'wish', ['topic' => $topic, 'words' => $words, 'by' => $by], 'words.wish', $key, $me);
    }

    /** It counts only when a second doctor agrees. */
    public function decide(string $stayId, string $words, string $talked, string $until, string $key, StaffMember $me): void
    {
        $this->add($stayId, 'decision', ['words' => $words, 'talked' => $talked, 'until' => $until], 'words.decision', $key, $me);
    }

    public function agree(string $stayId, int $id, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $id, $key, $me): void {
            $of = $this->decision($stayId, $id);
            $of->staff_id !== $me->id || throw new Refusal('Another doctor has to read it and agree.');
            $this->after($stayId, $id)->isEmpty() || throw new Refusal('Somebody has answered this already.');
            $this->add($stayId, 'agree', ['of' => $id], 'words.agree', $key, $me);
        });
    }

    /** Everybody at the bed can take a decision away, at once: when the patient has changed the mind, nobody waits for a signature. */
    public function off(string $stayId, int $id, string $why, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $id, $why, $key, $me): void {
            $this->decision($stayId, $id);
            $this->after($stayId, $id)->contains('kind', 'off') && throw new Refusal('It does not count any more already.');
            $this->add($stayId, 'off', ['of' => $id, 'why' => $why], 'words.off', $key, $me);
        });
    }

    /** @return array<string, mixed> */
    public function page(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->people->read('words', $stay->patient, $me);
        $names = $this->names();
        $wishes = CareWord::query()->where(['stay_id' => $stay->id, 'kind' => 'wish'])->orderByDesc('id')->get()->toBase()->groupBy(fn (CareWord $w): string => (string) $w->body['topic']);

        return [
            'id' => $stay->id, 'patient' => $this->people->who($stay->patient), 'open' => $stay->state === 'in', 'died' => $stay->way === 'died' || Deaths::has($stay->patient_id), 'place' => app(ShiftPages::class)->here($centre, $me, true)['stays']->first(fn (array $s): bool => $s['stay']->id === $stay->id)['place'] ?? null,
            'me' => $me->id, 'today' => $country->today()->toDateString(), 'can' => ['round' => $me->may(Ability::RoundWards)],
            'wishes' => (object) $wishes->map(fn (Collection $of): array => array_values($of->map(fn (CareWord $w): array => ['words' => (string) $w->body['words'], 'said' => (string) $w->body['by'], 'by' => (string) $names->get($w->staff_id), 'at' => $this->clock($w->created_at, $country)])->all()))->all(),
            'decisions' => $this->decisions($stay->id, $country),
        ];
    }

    /**
     * For the top of other pages.
     *
     * @return ?array{state: string, words: string, until: string}
     */
    public function short(string $stayId, Country $country): ?array
    {
        $d = array_find($this->decisions($stayId, $country), fn (array $d): bool => $d['state'] !== 'off');

        return $d === null ? null : ['state' => $d['state'], 'words' => $d['words'], 'until' => $d['until']];
    }

    /**
     * @param  list<string>  $stays
     * @return int Decisions that wait for a second doctor
     */
    public function waiting(array $stays): int
    {
        $all = CareWord::query()->whereIn('stay_id', $stays)->whereIn('kind', ['decision', 'agree', 'off'])->get();
        $done = $all->whereIn('kind', ['agree', 'off'])->map(fn (CareWord $w): int => (int) $w->body['of'])->flip();

        return $all->where('kind', 'decision')->reject(fn (CareWord $w): bool => $done->has($w->id))->count();
    }

    /** @return list<Decision> The newest first */
    public function decisions(string $stayId, Country $country): array
    {
        $all = CareWord::query()->where('stay_id', $stayId)->whereIn('kind', ['decision', 'agree', 'off'])->orderByDesc('id')->get()->toBase();
        $names = $this->names();
        $of = fn (string $kind, int $id): ?CareWord => $all->first(fn (CareWord $w): bool => $w->kind === $kind && (int) $w->body['of'] === $id);

        return array_values($all->where('kind', 'decision')->map(function (CareWord $d) use ($of, $names, $country): array {
            [$agree, $off] = [$of('agree', $d->id), $of('off', $d->id)];

            /** @var Decision $row */
            $row = ['id' => $d->id, 'words' => (string) $d->body['words'], 'talked' => (string) $d->body['talked'], 'until' => (string) $d->body['until'], 'by' => (string) $names->get($d->staff_id), 'byId' => $d->staff_id, 'at' => $this->clock($d->created_at, $country),
                'second' => $agree === null ? null : ['by' => (string) $names->get($agree->staff_id), 'at' => $this->clock($agree->created_at, $country)],
                'state' => $off !== null ? 'off' : ($agree === null ? 'waits' : ($d->body['until'] < $country->today()->toDateString() ? 'over' : 'counts')),
                'off' => $off === null ? null : ['by' => (string) $names->get($off->staff_id), 'at' => $this->clock($off->created_at, $country), 'why' => (string) $off->body['why']]];

            return $row;
        })->all());
    }

    private function decision(string $stayId, int $id): CareWord
    {
        return CareWord::query()->where(['stay_id' => $stayId, 'kind' => 'decision'])->findOrFail($id);
    }

    /** @return Collection<int, CareWord> */
    private function after(string $stayId, int $id): Collection
    {
        return CareWord::query()->where('stay_id', $stayId)->whereIn('kind', ['agree', 'off'])->get()->toBase()->filter(fn (CareWord $w): bool => (int) $w->body['of'] === $id);
    }

    /**
     * @param  'wish'|'decision'|'agree'|'off'  $kind
     * @param  array<string, mixed>  $body
     */
    private function add(string $stayId, string $kind, array $body, string $log, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $kind, $body, $log, $key, $me): void {
            $stay = Stay::query()->findOrFail($stayId);
            $stay->state === 'in' || throw new Refusal('This stay is over.');

            if (! CareWord::query()->where('key', $key)->exists()) {
                CareWord::create(['stay_id' => $stay->id, 'key' => $key, 'kind' => $kind, 'body' => $body, 'staff_id' => $me->id]);
                $this->log->centre($me, $log, [], patientId: $stay->patient_id);
            }
        });
    }

    /** @return Collection<array-key, string> */
    private function names(): Collection
    {
        return StaffMember::query()->get()->toBase()->pluck('name', 'id');
    }

    private function clock(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
