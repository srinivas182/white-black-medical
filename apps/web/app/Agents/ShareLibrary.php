<?php

declare(strict_types=1);

namespace App\Agents;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/**
 * Posts that agents can send with one tap. The first 220 come with the program, HQ changes, hides and adds.
 *
 * @phpstan-type Post array{key: string, for: string, kind: string, title: string, text: string, ask: string, tag: string, look: string, things: list<string>, tips?: list<string>, photo?: string, screen?: string}
 * @phpstan-type Kind array{key: string, title: string, page: string, tags: list<string>}
 */
final readonly class ShareLibrary
{
    private const int DAYS = 30;

    public function __construct(private ActivityLog $log) {}

    /** @return array{most: array<string, int>, kinds: list<Kind>, posts: list<Post>} */
    public static function book(): array
    {
        /** @var array{most: array<string, int>, kinds: list<Kind>, posts: list<Post>} */
        return json_decode((string) file_get_contents(base_path('../../packages/domain/share-library.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<string> Keys of the photos that a post can have */
    public static function photos(): array
    {
        /** @var array{photos: array<array-key, mixed>} $book */
        $book = json_decode((string) file_get_contents(base_path('../../packages/domain/photos.json')), true, flags: JSON_THROW_ON_ERROR);

        return array_map(strval(...), array_keys($book['photos']));
    }

    /**
     * What counts now, for one kind of reader.
     *
     * @return list<Post>
     */
    public function posts(string $kind): array
    {
        $mine = SharePost::query()->where(['for' => $kind, 'state' => 'agreed'])->get()->keyBy('key');
        $out = [];

        foreach (self::book()['posts'] as $p) {
            if ($p['for'] === $kind) {
                $own = $mine->pull($p['key']);
                $own instanceof SharePost ? ($own->hidden || $out[] = $this->plain($own)) : $out[] = $p;
            }
        }

        foreach ($mine->where('hidden', false)->sortBy('key') as $own) {
            $out[] = $this->plain($own);
        }

        return $out;
    }

    /** @return ?Post */
    public function post(string $key): ?array
    {
        $own = SharePost::query()->where(['key' => $key, 'state' => 'agreed'])->first();

        return $own !== null ? ($own->hidden ? null : $this->plain($own)) : (array_column(self::book()['posts'], null, 'key')[$key] ?? null);
    }

    /** @return list<Kind> */
    public function kinds(): array
    {
        return self::book()['kinds'];
    }

    /**
     * How often each post was opened in the last days, for one agent or for all.
     *
     * @return array<string, array{views: int, people: int, asked: int}>
     */
    public function seen(?Agent $a): array
    {
        $since = Country::of(config()->string('platform.country'))->today()->subDays(self::DAYS - 1)->toDateString();

        return DB::table('agent_days')->where('post', '<>', '')->where('day', '>=', $since)->when($a !== null, fn ($q) => $q->where('agent_id', $a?->id))
            ->selectRaw('post, sum(views)::int as views, sum(people)::int as people, sum(asked)::int as asked')->groupBy('post')->get()
            ->mapWithKeys(fn (object $r): array => [(string) $r->post => ['views' => (int) $r->views, 'people' => (int) $r->people, 'asked' => (int) $r->asked]])->all();
    }

    /** @return array<string, mixed> */
    public function forAgent(?Agent $a, string $kind): array
    {
        // Who has no link yet reads the posts already.
        $seen = $a === null ? [] : $this->seen($a);
        $all = $this->titles();

        return ['kind' => $kind, 'kinds' => $this->kinds(), 'posts' => array_map(fn (array $p): array => [...$p, 'people' => $seen[$p['key']]['people'] ?? 0], $this->posts($kind)), 'best' => $this->best($seen, $all)];
    }

    /** @return array<string, mixed> */
    public function desk(string $kind, HqMember $me): array
    {
        $seen = $this->seen(null);
        $waits = SharePost::query()->where('state', 'asked')->oldest()->get();
        $hidden = SharePost::query()->where(['for' => $kind, 'state' => 'agreed', 'hidden' => true])->orderBy('key')->get();

        return [
            'kind' => $kind, 'kinds' => $this->kinds(), 'most' => self::book()['most'],
            'posts' => array_map(fn (array $p): array => [...$p, 'people' => $seen[$p['key']]['people'] ?? 0, 'asked' => $seen[$p['key']]['asked'] ?? 0, 'waits' => $waits->contains('key', $p['key'])], $this->posts($kind)),
            'hidden' => array_values($hidden->map(fn (SharePost $s): array => [...$this->plain($s), 'waits' => $waits->contains('key', $s->key)])->all()),
            'waiting' => array_values($waits->map(fn (SharePost $s): array => [...$this->plain($s), 'id' => $s->id, 'hidden' => $s->hidden, 'by' => $s->made_by, 'mine' => $s->made_id === $me->id, 'was' => $this->post($s->key)])->all()),
            'best' => $this->best($seen, $this->titles()),
        ];
    }

    /** @param  array{kind: string, title: string, text: string, ask: string, tag: string, look: string, things: list<string>, tips: list<string>, photo: string}  $said */
    public function write(?string $key, string $kind, array $said, bool $hidden, HqMember $by): void
    {
        $this->alone(function () use ($key, $kind, $said, $hidden, $by): void {
            in_array($kind, array_column($this->kinds(), 'key'), true) || abort(404);

            if ($key !== null) {
                $now = SharePost::query()->where(['key' => $key, 'state' => 'agreed'])->first();
                $known = $now !== null ? $now->for : (array_column(self::book()['posts'], 'for', 'key')[$key] ?? abort(404));
                $known === $kind || abort(404);
                SharePost::query()->where(['key' => $key, 'state' => 'asked'])->exists() && throw new Refusal('A change of this post waits already. Somebody has to look at it first.');
            }

            SharePost::create([...$said, 'key' => $key ?? $this->nextKey($kind), 'for' => $kind, 'hidden' => $hidden, 'state' => 'asked', 'made_id' => $by->id, 'made_by' => $by->name]);
        });
    }

    /** Takes a post off, or brings it back. The words stay as they are. */
    public function turn(string $key, bool $hidden, HqMember $by): void
    {
        $now = SharePost::query()->where(['key' => $key, 'state' => 'agreed'])->first();
        $p = $now !== null ? $this->plain($now) : ($this->post($key) ?? abort(404));
        $this->write($key, $p['for'], [...array_intersect_key($p, array_flip(['kind', 'title', 'text', 'ask', 'tag', 'look', 'things'])), 'tips' => $p['tips'] ?? [], 'photo' => $p['photo'] ?? ''], $hidden, $by);
    }

    public function decide(string $id, bool $yes, HqMember $by): void
    {
        $this->alone(function () use ($id, $yes, $by): void {
            $post = SharePost::query()->where('state', 'asked')->find($id) ?? throw new Refusal('This is answered already. Look at the page again.');

            if (! $yes) {
                $post->delete();

                return;
            }

            $post->made_id === $by->id && throw new Refusal('You wrote it yourself. Another person of HQ has to look at it.');
            SharePost::query()->where(['key' => $post->key, 'state' => 'agreed'])->update(['state' => 'old']);
            $post->update(['state' => 'agreed', 'agreed_by' => $by->name]);
            $this->log->hq($by, 'agent.post', ['key' => $post->key, 'title' => $post->title]);
        });
    }

    /** @return array<string, string> */
    private function titles(): array
    {
        return [...array_column(self::book()['posts'], 'title', 'key'), ...SharePost::query()->where('state', 'agreed')->pluck('title', 'key')->all()];
    }

    /**
     * @param  array<string, array{views: int, people: int, asked: int}>  $seen
     * @param  array<string, string>  $titles  Only what is or was in the library. Anybody can type something else into a link
     * @return list<array{key: string, title: string, views: int, people: int}>
     */
    private function best(array $seen, array $titles): array
    {
        $seen = array_intersect_key($seen, $titles);
        uasort($seen, fn (array $a, array $b): int => $b['people'] <=> $a['people'] ?: $b['views'] <=> $a['views']);

        return array_map(fn (string $key): array => ['key' => $key, 'title' => $titles[$key], 'views' => $seen[$key]['views'], 'people' => $seen[$key]['people']], array_slice(array_keys($seen), 0, 8));
    }

    private function nextKey(string $kind): string
    {
        for ($n = 1; SharePost::query()->where('key', $key = sprintf('%s-hq-%02d', $kind, $n))->exists(); $n++);

        return $key;
    }

    /** @return Post */
    private function plain(SharePost $s): array
    {
        $first = array_column(self::book()['posts'], null, 'key')[$s->key] ?? [];
        $photo = $s->photo !== '' ? $s->photo : ($first['photo'] ?? 'none');

        return ['key' => $s->key, 'for' => $s->for, 'kind' => $s->kind, 'title' => $s->title, 'text' => $s->text, 'ask' => $s->ask, 'tag' => $s->tag, 'look' => $s->look, 'things' => $s->things, 'tips' => $s->tips, 'photo' => $photo, ...(isset($first['screen']) ? ['screen' => $first['screen']] : [])];
    }

    /** @param  callable(): void  $work */
    private function alone(callable $work): void
    {
        DB::transaction(function () use ($work): void {
            DB::select("select pg_advisory_xact_lock(hashtext('share-library'))");
            $work();
        });
    }
}
