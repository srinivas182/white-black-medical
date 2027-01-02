<?php

declare(strict_types=1);

namespace App\Website;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Files\SafePicture;
use App\Identity\HqMember;
use App\Packages\PackageWords;
use App\Packages\PriceBook;
use App\Refusal;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The public website. One person of HQ writes, another one puts it online, and each older version can come back.
 *
 * @phpstan-type Content array{order: list<string>, off: list<string>, tones: array<string, string>, words: array<string, string>, pictures: array<string, string>}
 * @phpstan-type Section array{key: string, name: string, tone: string, words: list<array{key: string, label: string, most: int, text: string}>, fixed?: bool, off?: bool, note?: string, picture?: string}
 */
final readonly class Website
{
    private const int OLD_SHOWN = 20;

    public function __construct(private PriceBook $prices, private PackageWords $packages, private ActivityLog $log) {}

    /** @return array{tones: list<string>, sections: list<Section>, pages: list<array{key: string, path: string, name: string, title: string, search: string, about: string, card: array{title: string, text: string}, parts: list<string>}>, join: array{path: string, title: string, search: string, about: string, card: array{title: string, text: string}}} */
    public static function book(): array
    {
        /** @var array{tones: list<string>, sections: list<Section>, pages: list<array{key: string, path: string, name: string, title: string, search: string, about: string, card: array{title: string, text: string}, parts: list<string>}>, join: array{path: string, title: string, search: string, about: string, card: array{title: string, text: string}}} */
        return json_decode((string) file_get_contents(base_path('../../packages/domain/website.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return Content */
    public static function fresh(): array
    {
        return ['order' => [], 'off' => array_column(array_filter(self::book()['sections'], fn (array $s): bool => $s['off'] ?? false), 'key'), 'tones' => [], 'words' => [], 'pictures' => []];
    }

    /** @return Content */
    public function live(): array
    {
        return WebsiteVersion::query()->firstWhere('state', 'live')->content ?? self::fresh();
    }

    public function open(): ?WebsiteVersion
    {
        return WebsiteVersion::query()->whereIn('state', ['draft', 'asked'])->first();
    }

    /**
     * What the page shows beside its words. Prices and lists come from Packages.
     *
     * @return array<string, mixed>
     */
    public function shop(): array
    {
        $today = Country::of(config()->string('platform.country'))->today()->toDateString();

        return ['packages' => $this->packages->all($today), 'extras' => $this->packages->extras($today), 'vendor' => ['shop' => $this->prices->price('vendor:store', $today)['cents'], 'branch' => $this->prices->price('vendor:branch', $today)['cents']]];
    }

    /** @param  array<string, mixed>  $said  Everything that is not known, or too long, is refused here and not only on the page. */
    public function save(array $said, HqMember $by): WebsiteVersion
    {
        return $this->alone(function () use ($said, $by): WebsiteVersion {
            $now = $this->open();

            if ($now?->state === 'asked') {
                throw new Refusal('Somebody looks at it now. Take it back first, then change it.');
            }

            $content = $this->checked($said);

            if ($now === null) {
                return WebsiteVersion::create(['number' => 1 + (int) WebsiteVersion::query()->max('number'), 'content' => $content, 'state' => 'draft', 'made_by' => $by->id, 'made_name' => $by->name]);
            }

            // Who changed it last has written it, so the other one has to look.
            $now->update(['content' => $content, 'made_by' => $by->id, 'made_name' => $by->name]);

            return $now;
        });
    }

    public function ask(HqMember $by): void
    {
        $this->alone(function () use ($by): void {
            $this->state('draft')->update(['state' => 'asked', 'asked_at' => now(), 'note' => null]);
            $this->log->hq($by, 'website.asked');
        });
    }

    public function takeBack(): void
    {
        $this->alone(fn () => $this->state('asked')->update(['state' => 'draft', 'asked_at' => null]));
    }

    public function decide(bool $yes, string $note, HqMember $by): void
    {
        $this->alone(function () use ($yes, $note, $by): void {
            $version = $this->state('asked');

            if ($version->made_by === $by->id) {
                throw new Refusal('You wrote it yourself. Another person of HQ has to look at it.');
            }

            if (! $yes) {
                $version->update(['state' => 'draft', 'asked_at' => null, 'note' => $note]);
                $this->log->hq($by, 'website.sent_back');

                return;
            }

            WebsiteVersion::query()->where('state', 'live')->update(['state' => 'old']);
            $version->update(['state' => 'live', 'agreed_name' => $by->name, 'live_at' => now(), 'note' => null]);
            $this->log->hq($by, 'website.live', ['number' => (string) $version->number]);
        });
    }

    /** Nothing goes online by this: it becomes the draft, and a second person looks as always. */
    public function bringBack(string $id, HqMember $by): void
    {
        $this->save(WebsiteVersion::query()->whereIn('state', ['old', 'live'])->findOrFail($id)->content, $by);
    }

    public function throwAway(): void
    {
        $this->alone(fn () => $this->state('draft')->delete());
    }

    /** @return list<array{id: string, number: int, state: string, by: string, agreed: ?string, at: ?string}> */
    public function older(): array
    {
        return array_values(WebsiteVersion::query()->whereIn('state', ['live', 'old'])->orderByDesc('live_at')->limit(self::OLD_SHOWN)->get()
            ->map(fn (WebsiteVersion $v): array => ['id' => $v->id, 'number' => $v->number, 'state' => $v->state, 'by' => $v->made_name, 'agreed' => $v->agreed_name, 'at' => $v->live_at?->toIso8601String()])->all());
    }

    /** Read and drawn again, so nothing hides in the file. */
    public function addPicture(string $file, HqMember $by): string
    {
        $picture = SafePicture::open($file, 300)->within(1800, 1800)->jpg();
        $id = (string) str()->uuid7();
        DB::table('website_pictures')->insert(['id' => $id, 'bytes' => strlen($picture), 'by' => $by->name, 'created_at' => now()]);
        $this->disk()->put("website/{$id}.jpg", $picture) || throw new RuntimeException('The picture could not be stored.');

        return $id;
    }

    public function picture(string $id): string
    {
        DB::table('website_pictures')->where('id', $id)->exists() || abort(404);

        return $this->disk()->get("website/{$id}.jpg") ?? abort(404);
    }

    /**
     * @param  array<string, mixed>  $said
     * @return Content
     */
    private function checked(array $said): array
    {
        $book = self::book();
        $sections = array_column($book['sections'], null, 'key');
        $known = fn (mixed $keys): array => array_values(array_unique(array_filter(is_array($keys) ? $keys : [], fn (mixed $k): bool => is_string($k) && isset($sections[$k]))));
        $content = ['order' => $known($said['order'] ?? []), 'off' => $known($said['off'] ?? []), 'tones' => [], 'words' => [], 'pictures' => []];

        foreach (is_array($said['tones'] ?? null) ? $said['tones'] : [] as $key => $tone) {
            if (isset($sections[$key]) && in_array($tone, $book['tones'], true) && $tone !== $sections[$key]['tone']) {
                $content['tones'][$key] = $tone;
            }
        }

        $words = is_array($said['words'] ?? null) ? $said['words'] : [];

        foreach ($book['sections'] as $section) {
            foreach ($section['words'] as $field) {
                $name = "{$section['key']}.{$field['key']}";
                // The framework turns an empty text into nothing. Here it means: HQ wants no text.
                $text = array_key_exists($name, $words) ? ($words[$name] ?? '') : $field['text'];

                if (! is_string($text) || ($text = trim($text)) === $field['text']) {
                    continue;
                }

                if (mb_strlen($text) > $field['most']) {
                    throw new Refusal("{$section['name']}, {$field['label']}: it may have {$field['most']} letters.");
                }

                if ($text === '' && in_array($field['key'], ['headline', 'button'], true)) {
                    throw new Refusal("{$section['name']}: type the ".strtolower($field['label']).'.');
                }

                $content['words'][$name] = $text;
            }
        }

        // A page that says what nobody has said would be a lie.
        if (! in_array('customers', $content['off'], true) && ($content['words']['customers.quote1'] ?? '') === '') {
            throw new Refusal('Words of customers: type real words of a customer first, or leave this part off.');
        }

        foreach ([1, 2, 3] as $n) {
            if (($content['words']["customers.quote{$n}"] ?? '') !== '' && ($content['words']["customers.name{$n}"] ?? '') === '') {
                throw new Refusal('Words of customers: say who said it.');
            }
        }

        foreach (is_array($said['pictures'] ?? null) ? $said['pictures'] : [] as $key => $id) {
            if (isset($sections[$key]['picture']) && is_string($id) && str()->isUuid($id) && DB::table('website_pictures')->where('id', $id)->exists()) {
                $content['pictures'][$key] = $id;
            }
        }

        return $content;
    }

    private function state(string $state): WebsiteVersion
    {
        return WebsiteVersion::query()->where('state', $state)->first() ?? throw new Refusal('Somebody else was faster. Look at the page again.');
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
            DB::select("select pg_advisory_xact_lock(hashtext('website'))");

            return $work();
        });
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.shop_disk'));
    }
}
