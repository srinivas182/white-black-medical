<?php

declare(strict_types=1);

namespace App\Library;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\HqMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The shelf that centres see, and the desk of HQ. */
final readonly class LibraryPages
{
    private const int MOST = 300;

    private const int WEEKS = 8;

    public function __construct(private Library $library, private LibraryKinds $kinds, private LessonPages $lessons) {}

    /** @return array<string, mixed> Never says which centre something comes from */
    public function centre(Centre $centre, StaffMember $me): array
    {
        $kinds = $this->kinds->of($centre, $me);
        $items = $this->library->offered($centre)->whereIn('kind', $kinds)->orderBy('title')->orderBy('id')->limit(self::MOST)->get();
        $says = $this->says($items->modelKeys());
        $mine = DB::table('library_uses')->where('for_centre_id', $centre->id)->get()->keyBy('item_id');
        $gone = LibraryItem::query()->whereKey($mine->keys()->all())->whereNotNull('off_at')->orderByDesc('off_at')->get();
        $sent = LibraryItem::query()->where('from_centre_id', $centre->id)->latest()->latest('id')->limit(50)->get();
        $sentSays = $this->says($sent->modelKeys());

        return [
            'least' => Library::LEAST, 'kinds' => $kinds, 'mine' => $this->kinds->mine($kinds, $me), 'more' => $this->lessons->shelf($centre, $me),
            'items' => array_values($items->map(fn (LibraryItem $i): array => [...$this->item($i), 'says' => $says[$i->id] ?? self::few(), 'own' => $i->from_centre_id === $centre->id, 'taken' => $this->day($mine->get($i->id)?->taken_at, $centre), 'said' => $mine->get($i->id)?->says])->all()),
            'gone' => array_values($gone->map(fn (LibraryItem $i): array => ['id' => $i->id, 'title' => $i->title, 'why' => (string) $i->off_why, 'on' => $this->day($i->off_at, $centre)])->all()),
            'sent' => array_values($sent->map(fn (LibraryItem $i): array => ['id' => $i->id, 'kind' => $i->kind, 'title' => $i->title, 'state' => $i->state(), 'why' => $i->off_why, 'on' => $this->day($i->created_at, $centre), 'says' => $sentSays[$i->id] ?? self::few()])->all()),
        ];
    }

    /** @return array<string, mixed> Exactly what would go out */
    public function before(string $kind, string $id, Centre $centre, StaffMember $me): array
    {
        in_array($kind, $this->kinds->of($centre, $me), true) || abort(404);
        $body = $this->kinds->pack($kind, $id, $me);
        $title = array_values(array_filter($this->kinds->mine([$kind], $me), fn (array $m): bool => $m['id'] === $id))[0]['title'] ?? abort(404);

        return ['kind' => $kind, 'id' => $id, 'title' => $title, 'lines' => $this->kinds->lines($kind, $body), 'seen' => Library::mark($body), 'care' => $this->kinds->forCare($kind, $body)];
    }

    /** @return array<string, mixed> */
    public function hq(HqMember $me): array
    {
        $zone = Country::zone();
        $waits = LibraryItem::query()->whereNull('out_at')->whereNull('off_at')->oldest()->oldest('id')->limit(100)->get();
        $out = LibraryItem::query()->whereNotNull('out_at')->latest('out_at')->latest('id')->limit(self::MOST)->get();
        $says = $this->says($out->modelKeys());
        $centres = Centre::query()->whereKey([...$waits->pluck('from_centre_id'), ...$out->pluck('from_centre_id')])->pluck('name', 'id');
        $weeks = array_map(fn (int $i): Carbon => now($zone)->startOfWeek()->subWeeks($i), range(self::WEEKS - 1, 0));
        $per = function (Collection $days) use ($weeks, $zone): array {
            $n = $days->countBy(fn (mixed $at): string => Carbon::parse((string) $at)->setTimezone($zone)->startOfWeek()->toDateString());

            return array_map(fn (Carbon $w): int => (int) $n->get($w->toDateString(), 0), $weeks);
        };
        $row = fn (LibraryItem $i): array => [...$this->item($i), 'state' => $i->state(), 'centre' => (string) $centres->get($i->from_centre_id), 'sent' => $i->created_at->copy()->setTimezone($zone)->toDateString(), 'days' => (int) $i->created_at->diffInDays(now()), 'care' => $this->kinds->forCare($i->kind, $i->body), 'readBy' => $i->read_by, 'mine' => $i->read_id === $me->id, 'why' => $i->off_why];
        $since = $weeks[0]->copy()->utc();

        return [
            'lessons' => app(Lessons::class)->isThere(), 'least' => Library::LEAST, 'today' => now($zone)->toDateString(), 'waits' => array_values($waits->map($row)->all()), 'out' => array_values($out->map(fn (LibraryItem $i): array => [...$row($i), 'says' => $says[$i->id] ?? self::few()])->all()),
            'numbers' => ['out' => LibraryItem::query()->whereNotNull('out_at')->whereNull('off_at')->count(), 'centres' => DB::table('library_uses')->distinct()->count('for_centre_id'), 'taken' => DB::table('library_uses')->count()],
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'sent' => $per(LibraryItem::query()->toBase()->where('created_at', '>=', $since)->pluck('created_at')), 'taken' => $per(DB::table('library_uses')->where('taken_at', '>=', $since)->pluck('taken_at'))],
        ];
    }

    /** @return array{id: string, kind: string, title: string, about: string, lines: list<array{text: string, note: string}>, medical: bool, doctor: ?array{name: string, on: string}, out: ?string} */
    private function item(LibraryItem $i): array
    {
        return ['id' => $i->id, 'kind' => $i->kind, 'title' => $i->title, 'about' => $i->about, 'lines' => $this->kinds->lines($i->kind, $i->body), 'medical' => $i->medical === true, 'doctor' => $i->doctor === null ? null : ['name' => $i->doctor, 'on' => (string) $i->doctor_on], 'out' => $i->out_at?->copy()->setTimezone(Country::zone())->toDateString()];
    }

    /**
     * Few answers are not shown, so nobody can guess who has said it.
     *
     * @param  array<array-key, string>  $ids
     * @return array<string, array{taken: ?int, answers: ?int, yes: int, partly: int, no: int}>
     */
    private function says(array $ids): array
    {
        return DB::table('library_uses')->whereIn('item_id', $ids)->groupBy('item_id')->selectRaw("item_id, count(*) as taken, count(says) as answers, count(*) filter (where says = 'yes') as yes, count(*) filter (where says = 'partly') as partly, count(*) filter (where says = 'no') as no")->get()
            ->mapWithKeys(fn (stdClass $r): array => [(string) $r->item_id => ['taken' => $r->taken >= Library::LEAST ? (int) $r->taken : null, ...($r->answers >= Library::LEAST ? ['answers' => (int) $r->answers, 'yes' => (int) $r->yes, 'partly' => (int) $r->partly, 'no' => (int) $r->no] : ['answers' => null, 'yes' => 0, 'partly' => 0, 'no' => 0])]])->all();
    }

    /** @return array{taken: null, answers: null, yes: int, partly: int, no: int} */
    private static function few(): array
    {
        return ['taken' => null, 'answers' => null, 'yes' => 0, 'partly' => 0, 'no' => 0];
    }

    private function day(mixed $at, Centre $centre): ?string
    {
        return $at === null ? null : Carbon::parse($at instanceof Carbon ? $at : (string) $at)->setTimezone(Country::of($centre->country)->timezone)->toDateString();
    }
}
