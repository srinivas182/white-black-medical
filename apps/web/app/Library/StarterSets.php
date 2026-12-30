<?php

declare(strict_types=1);

namespace App\Library;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** HQ puts things from the shelf together, a second person agrees, and a centre takes them all at once. */
final readonly class StarterSets
{
    public const int MOST = 12;

    /** Never a lesson: it is a story to read, and nothing to switch on. */
    public const array KINDS = ['way', 'list', 'report'];

    public function __construct(private Lessons $lessons, private Library $library, private LibraryKinds $kinds, private ActivityLog $log) {}

    /**
     * @param  list<string>  $packages
     * @param  list<string>  $items
     */
    public function make(string $title, string $about, string $country, array $packages, array $items, HqMember $me): void
    {
        DB::transaction(function () use ($title, $about, $country, $packages, $items, $me): void {
            $there = LibraryItem::query()->whereKey($items)->where('country', $country)->whereIn('kind', self::KINDS)->whereNotNull('out_at')->whereNull('off_at')->count();
            $there === count($items) || throw new Refusal('One of these is not on the shelf of this country any more. Look at the list again.');
            StarterSet::create(['country' => $country, 'title' => $title, 'about' => $about, 'packages' => $packages, 'items' => $items, 'made_id' => $me->id, 'made_by' => $me->name]);
            $this->log->hq($me, 'starter.made', ['title' => $title]);
        });
    }

    public function agree(string $id, HqMember $me): void
    {
        DB::transaction(function () use ($id, $me): void {
            $s = StarterSet::query()->whereNull('yes_at')->whereNull('off_at')->lockForUpdate()->findOrFail($id);
            $s->made_id !== $me->id || throw new Refusal('You have made it. Another person has to agree.');
            $s->update(['yes_id' => $me->id, 'yes_by' => $me->name, 'yes_at' => now()]);
            $this->log->hq($me, 'starter.out', ['title' => $s->title]);
        });
    }

    public function off(string $id, string $why, HqMember $me): void
    {
        DB::transaction(function () use ($id, $why, $me): void {
            $s = StarterSet::query()->whereNull('off_at')->lockForUpdate()->findOrFail($id);
            $s->update(['off_at' => now(), 'off_by' => $me->name, 'off_why' => $why]);
            $this->log->hq($me, 'starter.off', ['title' => $s->title, 'why' => $why]);
        });
    }

    /** @return Collection<int, StarterSet> */
    public function offered(Centre $centre): Collection
    {
        return $this->lessons->on($centre) ? StarterSet::query()->where('country', $centre->country)->whereNotNull('yes_at')->whereNull('off_at')->whereJsonContains('packages', $centre->package)->orderBy('title')->get() : new Collection;
    }

    /**
     * Copies that are not in use. What a person may not take, or what is gone, stays out.
     *
     * @param  list<string>  $ticked
     * @return int How many copies were made
     */
    public function take(string $id, array $ticked, Centre $centre, StaffMember $me): int
    {
        return DB::transaction(function () use ($id, $ticked, $centre, $me): int {
            $set = $this->offered($centre)->find($id) ?? abort(404);
            $items = $this->library->offered($centre)->whereKey(array_values(array_intersect($set->items, $ticked)))->whereIn('kind', $this->kinds->of($centre, $me))->where('from_centre_id', '<>', $centre->id)->orderBy('title')->get();
            $items->isNotEmpty() || throw new Refusal('Tick at least one that you can take.');

            foreach ($items as $i) {
                $this->library->take($i->id, $i->title, $centre, $me);
            }

            DB::table('starter_set_uses')->upsert(['set_id' => $set->id, 'for_centre_id' => $centre->id, 'taken_at' => now()], ['set_id', 'for_centre_id'], ['taken_at']);
            $this->log->centre($me, 'library.starter', ['title' => $set->title, 'copies' => (string) $items->count()]);

            return $items->count();
        });
    }
}
