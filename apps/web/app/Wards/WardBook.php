<?php

declare(strict_types=1);

namespace App\Wards;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Facades\DB;

/** The hospital writes down its wards, beds and shifts, and says when a bed can be used. */
final readonly class WardBook
{
    public const string UPDATE = 'wards';

    public function __construct(private WardRules $rules, private ActivityLog $log, private Updates $updates, private CentreContext $context) {}

    /** Only for hospitals: that stands with the update, in updates.json. */
    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * One after the other in this hospital: two people may give the last bed at the same time.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function alone(Closure $work): mixed
    {
        return DB::transaction(function () use ($work): mixed {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['beds:'.$this->context->requireCentreId()]);

            return $work();
        });
    }

    public function ward(?string $id, string $name, string $kind, bool $active, StaffMember $me): Ward
    {
        return $this->alone(function () use ($id, $name, $kind, $active, $me): Ward {
            $ward = $id === null ? new Ward : Ward::query()->findOrFail($id);
            Ward::query()->whereRaw('lower(name) = lower(?)', [$name])->when($id !== null, fn ($q) => $q->whereKeyNot($id))->exists() && throw new Refusal('There is a ward with this name already.');
            $active || $this->taken(Bed::query()->where('ward_id', $id)->pluck('id')->all()) === [] || throw new Refusal('Somebody still lies in this ward. Move everybody first.');
            $ward->fill(['name' => $name, 'kind' => $kind, 'active' => $active])->save();
            $this->log->centre($me, 'ward.saved', ['what' => $active ? $name : "{$name}, closed"]);

            return $ward;
        });
    }

    /** @param  list<string>  $names */
    public function addBeds(string $ward, array $names, StaffMember $me): void
    {
        $this->alone(function () use ($ward, $names, $me): void {
            $of = Ward::query()->findOrFail($ward);
            $of->active || throw new Refusal('This ward is closed. Open it first.');
            $here = Bed::query()->where(['ward_id' => $of->id, 'active' => true])->pluck('name')->map(fn (mixed $n): string => mb_strtolower((string) $n))->all();
            $twice = array_filter($names, fn (string $n): bool => in_array(mb_strtolower($n), $here, true));
            $twice === [] || throw new Refusal('In this ward already: '.implode(', ', $twice).'.');
            count($here) + count($names) <= $this->rules->mostBeds || throw new Refusal("A ward has at most {$this->rules->mostBeds} beds here. Make a second ward.");
            array_map(fn (string $n): Bed => Bed::create(['ward_id' => $of->id, 'name' => $n]), $names);
            $this->log->centre($me, 'ward.beds', ['what' => $of->name, 'many' => (string) count($names)]);
        });
    }

    /** Clean, broken, closed, or free again. A bed with somebody in it changes only when the person moves. */
    public function state(string $bed, string $state, string $words, StaffMember $me): Bed
    {
        return $this->alone(function () use ($bed, $state, $words, $me): Bed {
            $of = Bed::query()->where('active', true)->findOrFail($bed);
            $this->taken([$of->id]) === [] || throw new Refusal('Somebody lies in this bed.');

            if ($of->state !== $state) {
                $of->state === 'cleaning' && $this->cleaned($of, $state === 'open', $me);
                $of->update(['state' => $state, 'words' => $words, ...($state === 'cleaning' ? [] : ['clean_first' => false, 'clean_words' => '']), 'state_by' => $me->name, 'state_at' => now()]);
                $this->log->centre($me, 'bed.state', ['what' => $this->name($of), 'state' => mb_strtolower($this->rules->states[$state]['title']), 'why' => $words]);
            }

            return $of;
        });
    }

    /** How long it took, also when nobody said that it began. */
    private function cleaned(Bed $bed, bool $clean, StaffMember $me): void
    {
        $row = BedCleaning::query()->where('bed_id', $bed->id)->whereNull('done_at')->first() ?? new BedCleaning(['bed_id' => $bed->id, 'dirty_at' => $bed->state_at ?? now()]);
        $row->fill(['done_at' => now(), 'done_by' => $me->id, 'clean' => $clean])->save();
    }

    /** The bed goes for good. What it held stays written down. */
    public function out(string $bed, StaffMember $me): void
    {
        $this->alone(function () use ($bed, $me): void {
            $of = Bed::query()->where('active', true)->findOrFail($bed);
            $this->taken([$of->id]) === [] || throw new Refusal('Somebody lies in this bed.');
            $of->update(['active' => false]);
            $this->log->centre($me, 'bed.out', ['what' => $this->name($of)]);
        });
    }

    public function name(Bed $bed): string
    {
        return Ward::query()->findOrFail($bed->ward_id)->name.", bed {$bed->name}";
    }

    /**
     * @param  array<array-key, mixed>  $beds
     * @return list<string> Beds with somebody in them
     */
    public function taken(array $beds): array
    {
        return array_values(BedTime::query()->whereIn('bed_id', $beds)->whereNull('until_at')->pluck('bed_id')->map(fn (mixed $b): string => (string) $b)->all());
    }
}
