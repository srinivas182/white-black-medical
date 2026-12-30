<?php

declare(strict_types=1);

namespace App\Library;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\HqMember;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A centre lends, people of HQ read, and other centres take a copy that they switch on themselves. */
final readonly class Library
{
    public const string UPDATE = 'library';

    /** Fewer answers than this could show who has said what. */
    public const int LEAST = 5;

    private const int MOST_WAITING = 5;

    public function __construct(private Updates $updates, private LibraryKinds $kinds, private Traces $traces, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $centre->practice_of === null && $this->updates->has(self::UPDATE, $centre);
    }

    public function waitingForUs(): int
    {
        return LibraryItem::query()->whereNull('out_at')->whereNull('off_at')->count();
    }

    public function isThere(): bool
    {
        return $this->updates->out()->has(self::UPDATE) || $this->updates->rows()->get(self::UPDATE)?->state === 'done';
    }

    /** @param  string  $seen  Mark of what the person has read on the page before */
    public function send(string $kind, string $id, string $title, string $about, string $seen, Centre $centre, StaffMember $me): void
    {
        $this->may($kind, $centre, $me);
        $body = $this->kinds->pack($kind, $id, $me);
        hash_equals(self::mark($body), $seen) || throw new Refusal('It has changed since you looked at it. Read it again before it goes out.');
        $this->lend($kind, $title, $about, $body, $centre, $me);
    }

    /** @param  array{topic: string, did: string, after: string, known: string, weeks: int}  $body */
    public function tell(string $title, string $about, array $body, Centre $centre, StaffMember $me): void
    {
        $this->may(LibraryKinds::LESSON, $centre, $me);
        $this->lend(LibraryKinds::LESSON, $title, $about, $body, $centre, $me);
    }

    /** @param  array<string, mixed>  $body */
    private function lend(string $kind, string $title, string $about, array $body, Centre $centre, StaffMember $me): void
    {
        $found = $this->traces->in([$title, $about, ...self::words($body)], $centre);
        $found === [] || throw ValidationException::withMessages(['about' => 'This may not go out. We found '.implode(', and ', $found).'. Take it out first.']);
        DB::transaction(function () use ($kind, $title, $about, $body, $centre, $me): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["library:{$centre->id}"]);
            LibraryItem::query()->where('from_centre_id', $centre->id)->whereNull('out_at')->whereNull('off_at')->count() >= self::MOST_WAITING && throw new Refusal('Some of yours still wait for us. Send more when we have read them.');
            LibraryItem::create(['country' => $centre->country, 'kind' => $kind, 'title' => $title, 'about' => $about, 'body' => $body, 'from_centre_id' => $centre->id]);
            $this->log->centre($me, 'library.sent', ['title' => $title]);
        });
    }

    /** Only the centre that sent it. Copies in other centres are theirs. */
    public function back(string $id, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $centre, $me): void {
            $i = LibraryItem::query()->where('from_centre_id', $centre->id)->whereNull('off_at')->lockForUpdate()->findOrFail($id);
            $i->update(['off_at' => now(), 'off_by' => 'The centre that sent it', 'off_why' => 'The centre has taken it back']);
            $this->log->centre($me, 'library.back', ['title' => $i->title]);
        });
    }

    /** @return string Where the copy stands */
    public function take(string $id, string $name, Centre $centre, StaffMember $me): string
    {
        return DB::transaction(function () use ($id, $name, $centre, $me): string {
            $i = $this->offered($centre)->findOrFail($id);
            $this->may($i->kind, $centre, $me);
            // Nobody rates the own thing.
            $i->from_centre_id !== $centre->id || throw new Refusal('This is yours already.');
            $path = $this->kinds->put($i->kind, $name, $i->body, $me);
            DB::table('library_uses')->upsert(['item_id' => $i->id, 'for_centre_id' => $centre->id, 'taken_at' => now()], ['item_id', 'for_centre_id'], ['taken_at']);
            $this->log->centre($me, $i->kind === LibraryKinds::LESSON ? 'library.tried' : 'library.taken', ['title' => $i->title]);

            return $path;
        });
    }

    /** One answer for each centre that has taken it. The last one counts. */
    public function say(string $id, string $says, Centre $centre, StaffMember $me): void
    {
        $n = DB::table('library_uses')->where(['item_id' => $id, 'for_centre_id' => $centre->id])->update(['says' => $says, 'said_at' => now()]);
        $n === 1 || throw new Refusal('Take it over first, and try it.');
        $this->log->centre($me, 'library.said');
    }

    /** The first person of HQ. Nothing medical goes out from here. */
    public function read(string $id, bool $medical, HqMember $me): LibraryItem
    {
        return DB::transaction(function () use ($id, $medical, $me): LibraryItem {
            $i = $this->waiting($id);
            $i->read_at === null || throw new Refusal('Somebody has read this already.');
            ! $medical && $this->kinds->forCare($i->kind, $i->body) && throw new Refusal('It holds own words for people who give care. A doctor has to read it.');
            $i->update(['medical' => $medical, 'read_id' => $me->id, 'read_by' => $me->name, 'read_at' => now(), 'out_at' => $medical ? null : now()]);
            $this->log->hq($me, $medical ? 'library.medical' : 'library.out', ['title' => $i->title]);

            return $i;
        });
    }

    /** Another person of HQ types which registered doctor has read it. */
    public function doctor(string $id, string $name, string $number, string $on, HqMember $me): void
    {
        DB::transaction(function () use ($id, $name, $number, $on, $me): void {
            $i = $this->waiting($id);
            $i->read_at !== null && $i->medical === true || throw new Refusal('Somebody of HQ has to read it first.');
            $i->read_id !== $me->id || throw new Refusal('You have read it. Another person has to look up the doctor.');
            $i->update(['doctor' => $name, 'doctor_number' => $number, 'doctor_on' => $on, 'second_id' => $me->id, 'second_by' => $me->name, 'out_at' => now()]);
            $this->log->hq($me, 'library.out', ['title' => $i->title]);
        });
    }

    /** A no before, or taken out after. One person is enough, because nothing gets less safe. */
    public function off(string $id, string $why, HqMember $me): void
    {
        DB::transaction(function () use ($id, $why, $me): void {
            $i = LibraryItem::query()->whereNull('off_at')->lockForUpdate()->findOrFail($id);
            $i->update(['off_at' => now(), 'off_by' => $me->name, 'off_why' => $why]);
            $this->log->hq($me, 'library.off', ['title' => $i->title, 'why' => $why]);
        });
    }

    /** @return Builder<LibraryItem> */
    public function offered(Centre $centre): Builder
    {
        return LibraryItem::query()->where('country', $centre->country)->whereNotNull('out_at')->whereNull('off_at');
    }

    /** @param  array<string, mixed>  $body */
    public static function mark(array $body): string
    {
        return hash('sha256', json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<array-key, mixed>  $body
     * @return list<string>
     */
    private static function words(array $body): array
    {
        $found = [];
        array_walk_recursive($body, function (mixed $v) use (&$found): void {
            is_string($v) && $found[] = $v;
        });

        return $found;
    }

    private function may(string $kind, Centre $centre, StaffMember $me): void
    {
        in_array($kind, $this->kinds->of($centre, $me), true) || abort(403);
    }

    private function waiting(string $id): LibraryItem
    {
        return LibraryItem::query()->whereNull('out_at')->whereNull('off_at')->lockForUpdate()->findOrFail($id);
    }
}
