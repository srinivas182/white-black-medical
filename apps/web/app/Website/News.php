<?php

declare(strict_types=1);

namespace App\Website;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * News of the website: one person writes, another one agrees, and on its day everybody sees it. No timer is needed for that.
 *
 * @phpstan-type Line array{slug: string, title: string, text: string, topic: string, day: string, picture: ?string}
 * @phpstan-type Idea array{key: string, topic: string, title: string, text: string, page: string, body: string}
 */
final readonly class News
{
    private const int PER_PAGE = 12;

    /** So many days stand in the plan. */
    private const int AHEAD = 14;

    public function __construct(private ActivityLog $log) {}

    /** @return array{topics: list<string>, most: array<string, int>, ideas: list<Idea>} */
    public static function book(): array
    {
        /** @var array{topics: list<string>, most: array<string, int>, ideas: list<Idea>} */
        return json_decode((string) file_get_contents(base_path('../../packages/domain/news.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<Line> */
    public function newest(int $most): array
    {
        return array_values($this->outside()->limit($most)->get()->map($this->line(...))->all());
    }

    /** @return LengthAwarePaginator<int, Line> */
    public function pages(?string $topic): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, Line> */
        return $this->outside()->when($topic !== null, fn (Builder $q) => $q->where('topic', $topic))->paginate(self::PER_PAGE)->withQueryString()->through($this->line(...));
    }

    /** @return list<string> Topics about which there is something to read. */
    public function topics(): array
    {
        $there = $this->outside()->reorder()->distinct()->pluck('topic')->all();

        return array_values(array_filter(self::book()['topics'], fn (string $t): bool => in_array($t, $there, true)));
    }

    /** @return array{body: string, page: string, slug: string, title: string, text: string, topic: string, day: string, picture: ?string} */
    public function read(string $slug): array
    {
        $piece = $this->outside()->where('slug', $slug)->first() ?? abort(404);

        return [...$this->line($piece), 'body' => $piece->body, 'page' => $piece->page];
    }

    /**
     * What HQ sees: everything that is open, the plan of the next days, and what stands on the website.
     *
     * @return array<string, mixed>
     */
    public function desk(HqMember $me): array
    {
        $today = $this->today();
        $all = NewsPiece::query()->orderByRaw('day desc nulls first')->orderByDesc('updated_at')->limit(300)->get();
        $used = NewsPiece::query()->whereNotNull('idea')->pluck('idea')->all();
        $book = self::book();
        $lines = $all->map(fn (NewsPiece $n): array => ['id' => $n->id, 'title' => $n->title, 'topic' => $n->topic, 'day' => $n->day?->toDateString(), 'state' => $n->state, 'by' => $n->made_name, 'mine' => $n->made_by === $me->id, 'note' => $n->note, 'outside' => $this->isOutside($n, $today), 'slug' => $n->slug]);

        return [
            'today' => $today->toDateString(), 'pieces' => $lines->values()->all(),
            'plan' => array_map(function (int $i) use ($today, $all): array {
                $day = $today->copy()->addDays($i)->toDateString();

                return ['day' => $day, 'pieces' => $all->filter(fn (NewsPiece $n): bool => $n->day?->toDateString() === $day)->map(fn (NewsPiece $n): array => ['id' => $n->id, 'title' => $n->title, 'state' => $n->state])->values()->all()];
            }, range(0, self::AHEAD - 1)),
            'ideas' => array_values(array_map(fn (array $i): array => ['key' => $i['key'], 'topic' => $i['topic'], 'title' => $i['title'], 'text' => $i['text']], array_filter($book['ideas'], fn (array $i): bool => ! in_array($i['key'], $used, true)))),
        ];
    }

    public function begin(?string $idea, HqMember $by): NewsPiece
    {
        $book = self::book();
        $start = ['topic' => $book['topics'][0], 'title' => 'A new piece', 'text' => '', 'page' => 'home', 'body' => ''];

        if ($idea !== null) {
            $start = array_column($book['ideas'], null, 'key')[$idea] ?? abort(404);
        }

        return $this->alone(function () use ($idea, $start, $by): NewsPiece {
            if ($idea !== null && NewsPiece::query()->where('idea', $idea)->exists()) {
                throw new Refusal('Somebody has begun with this one already. It stands in the list.');
            }

            return NewsPiece::create([...array_intersect_key($start, array_flip(['topic', 'title', 'text', 'page', 'body'])), 'idea' => $idea, 'day' => $this->nextFree(), 'slug' => $this->slug($start['title'], null), 'state' => 'draft', 'made_by' => $by->id, 'made_name' => $by->name]);
        });
    }

    /** @param  array{title: string, text: string, body: string, topic: string, page: string, day: string, picture: ?string}  $said */
    public function save(string $id, array $said, HqMember $by): void
    {
        $this->alone(function () use ($id, $said, $by): void {
            $piece = $this->named($id);

            if ($piece->state !== 'draft') {
                throw new Refusal($piece->state === 'asked' ? 'Somebody looks at it now. Take it back first, then change it.' : 'It is agreed. Take it off the website first, then change it.');
            }

            if ($said['picture'] !== null && ! DB::table('website_pictures')->where('id', $said['picture'])->exists()) {
                throw new Refusal('This picture is not there any more. Choose it again.');
            }

            // Who changed it last has written it, so the other one has to look.
            $piece->update([...$said, 'slug' => $this->slug($said['title'], $piece), 'made_by' => $by->id, 'made_name' => $by->name]);
        });
    }

    public function ask(string $id, HqMember $by): void
    {
        $this->alone(function () use ($id, $by): void {
            $piece = $this->named($id, 'draft');

            if ($piece->title === '' || $piece->text === '' || mb_strlen(trim($piece->body)) < 80) {
                throw new Refusal('Write the headline, the short text and the piece itself first, and save it.');
            }

            $piece->update(['state' => 'asked', 'note' => null]);
            $this->log->hq($by, 'news.asked', ['title' => $piece->title]);
        });
    }

    /** From somebody who looks at it, or from the website: then nobody outside sees it any more. */
    public function takeBack(string $id, HqMember $by): void
    {
        $this->alone(function () use ($id, $by): void {
            $piece = $this->named($id);
            $agreed = $piece->state === 'agreed';
            $piece->update(['state' => 'draft']);
            $agreed && $this->log->hq($by, 'news.off', ['title' => $piece->title]);
        });
    }

    /** @return string The day from which everybody sees it. Empty: it went back. */
    public function decide(string $id, bool $yes, string $note, HqMember $by): string
    {
        return $this->alone(function () use ($id, $yes, $note, $by): string {
            $piece = $this->named($id, 'asked');

            if ($piece->made_by === $by->id) {
                throw new Refusal('You wrote it yourself. Another person of HQ has to look at it.');
            }

            if (! $yes) {
                $piece->update(['state' => 'draft', 'note' => $note]);
                $this->log->hq($by, 'news.sent_back', ['title' => $piece->title]);

                return '';
            }

            $today = $this->today();
            // A day that has gone by while nobody looked becomes today.
            $day = $piece->day === null || $piece->day->toDateString() < $today->toDateString() ? $today->toDateString() : $piece->day->toDateString();
            $piece->update(['state' => 'agreed', 'agreed_name' => $by->name, 'note' => null, 'day' => $day]);
            $this->log->hq($by, 'news.agreed', ['title' => $piece->title, 'day' => $day]);

            return $day;
        });
    }

    public function throwAway(string $id): void
    {
        $this->alone(fn () => $this->named($id, 'draft')->delete());
    }

    /** @return array<string, mixed> */
    public function one(string $id, HqMember $me): array
    {
        $n = $this->named($id);

        return ['id' => $n->id, 'title' => $n->title, 'text' => $n->text, 'body' => $n->body, 'topic' => $n->topic, 'page' => $n->page, 'picture' => $n->picture, 'day' => $n->day?->toDateString() ?? $this->nextFree(), 'state' => $n->state, 'by' => $n->made_name, 'agreed' => $n->agreed_name, 'mine' => $n->made_by === $me->id, 'note' => $n->note, 'slug' => $n->slug, 'outside' => $this->isOutside($n, $this->today())];
    }

    /** The next day without a piece. */
    private function nextFree(): string
    {
        $taken = NewsPiece::query()->where('day', '>=', $this->today()->toDateString())->pluck('day')->map(fn (mixed $d): string => Carbon::parse($d)->toDateString())->all();
        $day = $this->today()->copy();

        while (in_array($day->toDateString(), $taken, true)) {
            $day->addDay();
        }

        return $day->toDateString();
    }

    /** An address that was outside once stays, so a link that somebody has shared goes on working. */
    private function slug(string $title, ?NewsPiece $piece): string
    {
        if ($piece?->agreed_name !== null) {
            return $piece->slug;
        }

        $base = $slug = str($title)->slug()->limit(90, '')->trim('-')->toString() ?: 'news';

        for ($n = 2; NewsPiece::query()->where('slug', $slug)->when($piece !== null, fn ($q) => $q->whereKeyNot($piece?->id))->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /** @return Builder<NewsPiece> */
    private function outside(): Builder
    {
        return NewsPiece::query()->where('state', 'agreed')->where('day', '<=', $this->today()->toDateString())->orderByDesc('day')->orderByDesc('id');
    }

    private function isOutside(NewsPiece $n, Carbon $today): bool
    {
        return $n->state === 'agreed' && $n->day !== null && $n->day->toDateString() <= $today->toDateString();
    }

    /** @return Line */
    private function line(NewsPiece $n): array
    {
        return ['slug' => $n->slug, 'title' => $n->title, 'text' => $n->text, 'topic' => $n->topic, 'day' => (string) $n->day?->toDateString(), 'picture' => $n->picture];
    }

    private function named(string $id, ?string $state = null): NewsPiece
    {
        $piece = NewsPiece::query()->findOrFail($id);

        return $state === null || $piece->state === $state ? $piece : throw new Refusal('Somebody else was faster. Look at the page again.');
    }

    private function today(): Carbon
    {
        return Country::of(config()->string('platform.country'))->today();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function alone(callable $work): mixed
    {
        return DB::transaction(function () use ($work): mixed {
            DB::select("select pg_advisory_xact_lock(hashtext('website-news'))");

            return $work();
        });
    }
}
