<?php

declare(strict_types=1);

namespace App\Booking;

use App\Centres\Centre;
use App\Look\Looks;
use App\Packages\Modules;
use App\Refusal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Centres where patients can book themselves. Everybody may see their names and towns. */
final readonly class BookingPlaces
{
    public function __construct(private Modules $modules) {}

    /** @return list<array{id: string, name: string, town: string, logo: ?string, now: bool}> */
    public function find(string $typed): array
    {
        $words = array_slice(array_values(array_filter(explode(' ', trim($typed)), fn (string $w): bool => $w !== '')), 0, 5);
        $rows = $this->rows();

        foreach ($words as $word) {
            $like = '%'.addcslashes(mb_strtolower($word), '%_\\').'%';
            $rows->where(fn ($q) => $q->whereRaw('lower(c.name) like ?', [$like])->orWhereRaw('lower(l.name) like ?', [$like])->orWhereRaw('lower(b.town) like ?', [$like]));
        }

        return $this->lines($rows);
    }

    /**
     * @param  list<string>  $ids
     * @return list<array{id: string, name: string, town: string, logo: ?string, now: bool}>
     */
    public function among(array $ids): array
    {
        return $this->lines($this->rows()->whereIn('c.id', $ids));
    }

    public function open(string $centreId): Centre
    {
        $centre = Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->findOrFail($centreId);

        if (! in_array('diary', $this->modules->of($centre), true) || ! DB::table('booking_places')->where(['for_centre_id' => $centre->id, 'open' => true])->exists()) {
            throw new Refusal("You cannot book online at {$centre->name} now. Please call them.");
        }

        return $centre;
    }

    public function save(Centre $centre, string $town, bool $open): void
    {
        DB::table('booking_places')->upsert(['for_centre_id' => $centre->id, 'town' => $town, 'open' => $open, 'created_at' => now(), 'updated_at' => now()], ['for_centre_id'], ['town', 'open', 'updated_at']);
    }

    public function town(Centre $centre): string
    {
        return (string) DB::table('booking_places')->where('for_centre_id', $centre->id)->value('town');
    }

    private function rows(): Builder
    {
        return DB::table('booking_places as b')->join('centres as c', 'c.id', '=', 'b.for_centre_id')->leftJoin('centre_looks as l', 'l.for_centre_id', '=', 'c.id')->where('b.open', true)->where(['c.status' => 'active', 'c.cell' => config()->string('platform.cell')]);
    }

    /** @return list<array{id: string, name: string, town: string, logo: ?string, now: bool}> */
    private function lines(Builder $rows): array
    {
        return array_values($rows->orderByRaw('coalesce(l.name, c.name)')->limit(20)->get(['c.id', 'c.name', 'l.name as shown', 'l.logo_mark', 'b.town', 'b.now_until'])->map(fn (object $r): array => ['id' => (string) $r->id, 'name' => (string) ($r->shown ?? $r->name), 'town' => (string) $r->town, 'logo' => Looks::address((string) $r->id, $r->logo_mark), 'now' => $r->now_until !== null && Carbon::parse((string) $r->now_until)->isFuture()])->all());
    }
}
