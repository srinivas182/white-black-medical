<?php

declare(strict_types=1);

namespace App\Ask;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Questions and answers without any outside service. First the answers that people wrote, then the own numbers of whoever asks, then a person.
 * What nobody could answer is counted, so HQ writes the next answer once and it is there for everybody.
 *
 * @phpstan-type Fact array{question: string, answer: string, words: string, web: string}
 */
final readonly class AskDesk
{
    public const array SIDES = ['site', 'centre', 'vendor', 'me', 'hq', 'partner', 'agent'];

    /** Questions are kept for so many days. */
    private const int KEEP_DAYS = 90;

    public function __construct(private ActivityLog $log) {}

    /** @return list<Fact> What HQ has written for this side. */
    public function written(string $side): array
    {
        /** @var list<Fact> */
        return Cache::remember("ask:{$side}", 300, fn (): array => array_values(AskAnswer::query()->where(['side' => $side, 'state' => 'agreed'])->latest()->limit(200)->get()
            ->map(fn (AskAnswer $a): array => ['question' => $a->question, 'answer' => $a->answer, 'words' => $a->words, 'web' => $a->web])->all()));
    }

    /** Only the words, without numbers and addresses, and never who asked. */
    public function missed(string $side, string $words): void
    {
        $clean = $this->clean($words);

        if ($clean === null) {
            return;
        }

        DB::table('ask_misses')->where('last_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        DB::statement('insert into ask_misses (side, words, times, last_at) values (?, ?, 1, ?) on conflict (side, words) do update set times = ask_misses.times + 1, last_at = excluded.last_at', [$side, $clean, now()]);
    }

    /** Null: too short, or it sounds like somebody who is ill. Such words are not kept and go nowhere. */
    public function clean(string $words): ?string
    {
        $clean = str($words)->lower()->replaceMatches('/\S+@\S+|https?:\S+|\+?\d[\d\s-]{2,}/u', ' ')->replaceMatches('/[^\p{L}\p{N}\s\'-]/u', ' ')->squish()->limit(110, '')->toString();

        if (mb_strlen($clean) < 4 || preg_match('/\b(pain|bleed|suicid|kill|overdose|pregnan|hiv|cancer|depress|rape)/i', $clean) === 1) {
            return null;
        }

        return $clean;
    }

    /** @param  array{side: string, question: string, answer: string, words: string, web: string}  $said */
    public function write(array $said, HqMember $by): void
    {
        AskAnswer::create([...$said, 'state' => 'asked', 'made_id' => $by->id, 'made_by' => $by->name]);
    }

    public function decide(string $id, bool $yes, HqMember $by): void
    {
        DB::transaction(function () use ($id, $yes, $by): void {
            $a = AskAnswer::query()->lockForUpdate()->findOrFail($id);

            if ($yes) {
                $a->state === 'asked' || throw new Refusal('This is answered already. Look at the page again.');
                $a->made_id === $by->id && throw new Refusal('You wrote it yourself. Another person of HQ has to look at it.');
                $a->update(['state' => 'agreed', 'agreed_by' => $by->name]);
            } else {
                $a->delete();
            }

            $this->log->hq($by, $yes ? 'ask.agreed' : 'ask.gone', ['title' => $a->question]);
            Cache::forget("ask:{$a->side}");
        });
    }

    public function forgetMiss(string $side, string $words): void
    {
        DB::table('ask_misses')->where(['side' => $side, 'words' => $words])->delete();
    }

    /** @return array<string, mixed> */
    public function page(HqMember $me): array
    {
        return [
            'misses' => DB::table('ask_misses')->orderByDesc('times')->orderByDesc('last_at')->limit(60)->get(['side', 'words', 'times'])->map(fn (object $m): array => (array) $m)->all(),
            'answers' => array_values(AskAnswer::query()->orderBy('state')->latest()->limit(200)->get()->sortBy(fn (AskAnswer $a): int => $a->state === 'asked' ? 0 : 1)->map(fn (AskAnswer $a): array => ['id' => $a->id, 'side' => $a->side, 'question' => $a->question, 'answer' => $a->answer, 'web' => $a->web, 'state' => $a->state, 'words' => $a->words, 'by' => $a->made_by, 'agreed' => $a->agreed_by, 'mine' => $a->made_id === $me->id])->all()),
            'numbers' => ['misses' => DB::table('ask_misses')->count(), 'answers' => AskAnswer::query()->where('state', 'agreed')->count()],
        ];
    }
}
