<?php

declare(strict_types=1);

namespace App\TestWords;

use App\Refusal;
use App\Words\Languages;
use App\Words\WordRules;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Words about tests, and who read them. A yes belongs to exactly these words: change one letter, and it is a draft again.
 *
 * @phpstan-type Text array{key: string, title: string, about: string, why: string, mark: string, state: string, by: string, number: string, at: ?string, asked: string}
 */
final readonly class TestWordDesk
{
    public const string UPDATE = 'test-words';

    private const string SHELF = 'test-words:now';

    public function __construct(private TestWordRules $rules) {}

    /**
     * All texts as they stand now. Kept for some minutes, because every page of a patient in another language needs them.
     *
     * @return array<string, Text>
     */
    public function all(): array
    {
        /** @var array<string, Text> $found */
        $found = Cache::remember(self::SHELF.':'.(Languages::isTest() ? 'test' : 'live').':'.substr(hash('sha256', (string) json_encode($this->rules->drafts())), 0, 12), 600, $this->gather(...));

        return $found;
    }

    /** @return array<string, Text> Only what a patient may see here: on a live system signed by a registered doctor, on a test system drafts as well */
    public function open(): array
    {
        return Languages::isTest() ? $this->all() : array_filter($this->all(), fn (array $t): bool => $t['state'] === 'signed');
    }

    /** @return array<string, string> Name in small letters, key. Only for a proposal: a doctor still has to say yes */
    public function names(): array
    {
        $out = [];

        foreach ($this->rules->drafts() as $key => $d) {
            foreach ([$d['title'], ...$d['also']] as $name) {
                $out[mb_strtolower($name)] = $key;
            }
        }

        return $out;
    }

    /** @param  string  $seen  The words that this person had in front of the eyes */
    public function write(string $key, string $about, string $why, string $seen, string $by, ?WordReader $reader = null): string
    {
        return DB::transaction(function () use ($key, $about, $why, $seen, $by, $reader): string {
            $now = $this->fresh($key, $seen);
            [$about, $why] = [$this->clean($about), $this->clean($why)];
            $mark = self::mark($about, $why);

            if ($mark === $now['mark']) {
                return $mark;
            }

            TestTextVersion::create(['text_key' => $key, 'about' => $about, 'why' => $why, 'mark' => $mark, 'by' => $by, 'reader_id' => $reader?->id]);
            $this->forget();

            return $mark;
        });
    }

    /** @param  'yes'|'no'  $answer */
    public function answer(string $key, string $answer, string $words, string $seen, WordReader $reader): void
    {
        DB::transaction(function () use ($key, $answer, $words, $seen, $reader): void {
            $this->fresh($key, $seen);
            $reader->kind === 'doctor' || throw new Refusal('Only a doctor can say yes to these words.');
            TestTextRead::create(['text_key' => $key, 'mark' => $seen, 'answer' => $answer, 'words' => $words === '' ? null : $words, 'name' => $reader->name, 'number' => $reader->number, 'reader_id' => $reader->id, 'test' => $reader->test]);
            $this->forget();
        });
    }

    /** Somebody found a mistake. No patient sees it from this moment on. */
    public function back(string $key, string $words, string $seen, string $by): void
    {
        DB::transaction(function () use ($key, $words, $seen, $by): void {
            $this->fresh($key, $seen)['state'] === 'signed' || throw new Refusal('No doctor has signed these words, so there is nothing to take back.');
            TestTextRead::create(['text_key' => $key, 'mark' => $seen, 'answer' => 'back', 'words' => $words, 'name' => $by, 'test' => Languages::isTest()]);
            $this->forget();
        });
    }

    /** Once for each account and text. Only which text and why: no name, no centre, no result. */
    public function stuck(string $key, string $why, string $lang, string $account): void
    {
        $text = $this->open()[$key] ?? abort(404);
        TestTextStuck::query()->insertOrIgnore(['id' => (string) Str::uuid7(), 'text_key' => $key, 'mark' => $text['mark'], 'lang' => $lang, 'why' => $why, 'print' => hash_hmac('sha256', "stuck:{$account}:{$key}:{$text['mark']}", config()->string('app.key')), 'created_at' => now()]);
    }

    public static function mark(string $about, string $why): string
    {
        return substr(hash('sha256', json_encode([$about, $why], JSON_THROW_ON_ERROR)), 0, 16);
    }

    /** @return list<array{id: string, place: string, en: string, careful: true}> For the page of the languages: the same as our other texts */
    public function words(): array
    {
        $out = [];

        foreach ($this->open() as $t) {
            foreach ([$t['about'], $t['why']] as $en) {
                $id = 'w'.substr(hash('sha256', $en), 0, 15);
                // The same sentence can stand under two tests. It is read once.
                $out[$id] = ['id' => $id, 'place' => 'tests', 'en' => $en, 'careful' => true];
            }
        }

        return array_values($out);
    }

    /** @return array<string, Text> */
    private function gather(): array
    {
        $new = TestTextVersion::query()->whereRaw('id in (select distinct on (text_key) id from test_text_versions order by text_key, created_at desc, id desc)')->get()->keyBy('text_key');
        $test = Languages::isTest();
        // What somebody said on a test system counts for nothing on the live one.
        $reads = TestTextRead::query()->when(! $test, fn ($q) => $q->where('test', false))->orderBy('created_at')->orderBy('id')->get()->groupBy('text_key');
        $out = [];

        foreach ($this->rules->drafts() as $key => $d) {
            $v = $new->get($key);
            [$about, $why] = $v === null ? [$d['about'], $d['why']] : [$v->about, $v->why];
            $mark = self::mark($about, $why);
            $last = $reads->get($key)?->where('mark', $mark)->last();
            $out[$key] = ['key' => $key, 'title' => $d['title'], 'about' => $about, 'why' => $why, 'mark' => $mark, 'state' => match ($last?->answer) {
                'yes' => 'signed', 'no', 'back' => 'asked', default => 'wait'
            }, 'by' => $last->name ?? '', 'number' => $last->number ?? '', 'at' => $last?->created_at->toIso8601String(), 'asked' => $last === null || $last->answer === 'yes' ? '' : (string) $last->words];
        }

        return $out;
    }

    /** @return Text */
    private function fresh(string $key, string $seen): array
    {
        isset($this->rules->drafts()[$key]) || abort(404);
        // Two people can have the same words open.
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["test-words:{$key}"]);
        $now = $this->gather()[$key];
        $now['mark'] === $seen || throw new Refusal('Somebody has changed these words a moment ago. Read them again first.');

        return $now;
    }

    private function clean(string $text): string
    {
        $text = Str::squish(strip_tags($text));
        mb_strlen($text) < 10 && throw new Refusal('Write at least one short sentence.');
        mb_strlen($text) > $this->rules->number('most') && throw new Refusal("Use at most {$this->rules->number('most')} letters. Short words are read.");
        str_contains($text, '{') && throw new Refusal('Take the brackets out.');

        return $text;
    }

    private function forget(): void
    {
        // Not before it is saved: another request would put the old words back.
        DB::afterCommit(function (): void {
            $mark = substr(hash('sha256', (string) json_encode($this->rules->drafts())), 0, 12);
            Cache::forget(self::SHELF.":test:{$mark}");
            Cache::forget(self::SHELF.":live:{$mark}");
            app(WordRules::class)->forget();
        });
    }
}
