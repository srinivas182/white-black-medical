<?php

declare(strict_types=1);

namespace App\Words;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;
use stdClass;

/** A language that HQ adds without a new program. It begins empty, and patients can choose it only when its first pages are read by a native speaker. */
final readonly class AddedLanguages
{
    /** Written from the right to the left. Our pages cannot do that yet. */
    private const array RIGHT = ['ar', 'ara', 'he', 'heb', 'fa', 'fas', 'ur', 'urd', 'ps', 'pus', 'yi', 'yid', 'dv', 'div', 'sd', 'snd', 'ug', 'uig', 'nqo'];

    public function __construct(private WordRules $rules, private ActivityLog $log) {}

    /** @return list<array{key: string, title: string}> */
    public static function all(): array
    {
        return array_values(DB::table('added_languages')->orderBy('title')->get(['key', 'title'])->map(fn (stdClass $l): array => ['key' => $l->key, 'title' => $l->title])->all());
    }

    public function add(string $key, string $title, HqMember $me): void
    {
        in_array($key, self::RIGHT, true) && throw new Refusal('This language is written from the right to the left. Our pages cannot do that yet. Tell the technical team.');
        $key !== 'en' && ! isset($this->rules->languages()[$key]) || throw new Refusal('We have this language already.');
        DB::table('added_languages')->insertOrIgnore(['key' => $key, 'title' => $title, 'by' => $me->name, 'created_at' => now()]);
        $this->rules->forget();
        $this->log->hq($me, 'words.language', ['language' => $title]);
    }

    /** Only while nobody has written a text. */
    public function drop(string $key, HqMember $me): void
    {
        DB::table('added_languages')->where('key', $key)->exists() || abort(404);
        WordText::query()->where('lang', $key)->exists() && throw new Refusal('Texts are written in this language, so it stays.');
        DB::table('added_languages')->where('key', $key)->delete();
        $this->rules->forget();
        $this->log->hq($me, 'words.language-off', ['language' => $key]);
    }
}
