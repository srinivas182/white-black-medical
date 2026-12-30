<?php

declare(strict_types=1);

namespace App\Words;

use App\Identity\Account;
use App\Identity\Phone;
use App\Updates\Updates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Which language somebody reads, and which texts may be shown. Outside of test systems only checked ones. */
final class Languages
{
    public const string UPDATE = 'languages';

    /** @var array<string, array<string, string>> */
    private array $served = [];

    public function __construct(private readonly WordRules $rules, private readonly Updates $updates) {}

    /** Drafts are only for people who test. */
    public static function isTest(): bool
    {
        return config()->boolean('platform.demo') && ! app()->isProduction();
    }

    public function isOn(): bool
    {
        // It belongs to a person and not to a centre, so it works as soon as the first centres have it.
        return $this->updates->out()->has(self::UPDATE) || $this->updates->rows()->get(self::UPDATE)?->state === 'done';
    }

    /** @return array<string, string> English to the other language. What is missing stays English. */
    public function texts(string $lang): array
    {
        if (isset($this->served[$lang])) {
            return $this->served[$lang];
        }

        /** @var array<string, string> $found */
        $found = Cache::remember($this->shelf($lang), 600, fn (): array => $this->gather($lang));

        return $this->served[$lang] = $found;
    }

    /** @return array<string, string> */
    private function gather(string $lang): array
    {
        $test = self::isTest();
        $words = $this->rules->words();
        $out = $test ? $this->rules->drafts($lang) : [];

        foreach (WordText::query()->where('lang', $lang)->when(! $test, fn (Builder $q): Builder => $q->where('state', 'checked'))->get() as $row) {
            // The English has changed or is gone: then this one no longer says the same.
            if (($words[$row->word_id]['en'] ?? null) === $row->en) {
                $out[$row->en] = $row->text;
            }
        }

        ksort($out);

        return $out;
    }

    private function shelf(string $lang): string
    {
        return "words:{$lang}:".(self::isTest() ? 'test' : 'live').':'.$this->rules->mark($lang);
    }

    public function version(string $lang): string
    {
        return substr(hash('sha256', (string) json_encode($this->texts($lang))), 0, 12);
    }

    /** May people choose it? Sign in, home and visits have to be complete, so nobody gets stuck half way. */
    public function mayChoose(string $lang): bool
    {
        if (! isset($this->rules->languages()[$lang]) || ! $this->isOn()) {
            return false;
        }

        $texts = $this->texts($lang);

        if (self::isTest()) {
            return $texts !== [];
        }

        foreach ($this->rules->words() as $word) {
            if ($this->rules->places()[$word['place']]['core'] && ! isset($texts[$word['en']])) {
                return false;
            }
        }

        return true;
    }

    /** @return list<array{key: string, title: string}> Empty: there is nothing to choose */
    public function choices(): array
    {
        $found = array_values(array_filter($this->rules->languages(), fn (array $l): bool => $this->mayChoose($l['key'])));

        return $found === [] ? [] : [['key' => 'en', 'title' => 'English'], ...$found];
    }

    public function of(?Account $account): string
    {
        $lang = $account?->language;

        return $lang !== null && $this->mayChoose($lang) ? $lang : 'en';
    }

    /** Before somebody signs in, the browser remembers it for as long as the session lasts. */
    public function now(Request $request): string
    {
        $account = $request->user();

        if ($account instanceof Account) {
            return $this->of($account);
        }

        $lang = $request->hasSession() ? $request->session()->get('language') : null;

        return is_string($lang) && $this->mayChoose($lang) ? $lang : 'en';
    }

    /** @return ?array{lang: string, version: string, page: string, choices: list<array{key: string, title: string}>, test: bool, tell: bool} */
    public function forPage(Request $request): ?array
    {
        // Only the pages for patients. The pages of the staff stay English.
        if (! $request->is('sign-in', 'sign-in/*', 'me', 'me/*')) {
            return null;
        }

        $lang = $this->now($request);

        return ['lang' => $lang, 'version' => $lang === 'en' ? '' : $this->version($lang), 'page' => $this->isNearlyWhole($lang) ? $lang : 'en', 'choices' => $this->choices(), 'test' => self::isTest(), 'tell' => $this->updates->out()->has(WordTrials::UPDATE) || $this->updates->rows()->get(WordTrials::UPDATE)?->state === 'done'];
    }

    /** A page may say that it is in a language only when nearly all of it is: a voice reads English words wrong otherwise. */
    public function isNearlyWhole(string $lang): bool
    {
        // What tests look at stands on one page only, and says there itself in which language it is.
        $words = array_filter($this->rules->words(), fn (array $w): bool => $w['place'] !== 'tests');

        return $lang !== 'en' && count(array_intersect_key($this->texts($lang), array_column($words, 'id', 'en'))) >= 0.9 * count($words);
    }

    /** One of our messages, for the person with this phone number. Null: English. A message never fails because of a language. */
    public function letter(string $en, string $phone, ?string $lang = null): ?string
    {
        try {
            $lang ??= Account::query()->where('phone_index', Phone::from($phone, config()->string('platform.country'))->index())->value('language');

            return is_string($lang) && $this->mayChoose($lang) ? ($this->texts($lang)[$en] ?? null) : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function forget(string $lang): void
    {
        unset($this->served[$lang]);
        // Not before the change is saved: another request would put the old text back.
        DB::afterCommit(fn () => Cache::forget($this->shelf($lang)));
    }
}
