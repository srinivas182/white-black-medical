<?php

declare(strict_types=1);

namespace App\SecondSite;

use App\Access\HqAbility;
use App\CellSetup\CellFacts;
use App\Connections\Connections;
use App\Identity\Account;
use App\Identity\HqMember;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** On the second site: could it take over now? What cannot be looked at is not fine. */
final readonly class SiteCheck
{
    /** Without these nobody can switch. The others cost work or time, and a person decides. */
    private const array HARD = ['follows', 'program', 'keys', 'people'];

    public function __construct(private SiteBook $book, private SiteTalk $talk, private SiteRules $rules, private Connections $connections) {}

    /** @return array{behind: ?int, looks: list<array{key: string, ok: bool, hard: bool, words: string}>} */
    public function look(): array
    {
        $beat = $this->book->lastBeat();
        $behind = $this->behind();
        $looks = [
            $this->ask('follows', fn (): array => ($yes = $this->book->follows()) ? [$yes, 'Yes'] : [$yes, 'No, it is a database of its own']),
            $this->ask('fresh', fn (): array => [$behind !== null && $behind <= $this->rules->behindSeconds, $behind === null ? 'Nothing has arrived yet' : ($behind === 0 ? 'It has everything' : "{$behind} s behind")]),
            $this->ask('program', fn (): array => [$beat !== null && $beat->version === config()->string('platform.version'), $beat === null ? 'The first site has not said it' : ($beat->version === config()->string('platform.version') ? $beat->version : "There {$beat->version}, here ".config()->string('platform.version'))]),
            $this->ask('keys', function () use ($beat): array {
                // Not only the mark: a word that was locked there has to open here.
                $same = $beat !== null && json_decode($beat->marks, true) == CellFacts::now() && Crypt::decryptString($beat->word) === 'the same key';

                return [$same, $same ? 'A locked word opens here' : 'Another key'];
            }, 'Another key'),
            $this->ask('files', function (): array {
                $at = (int) Storage::disk(config()->string('platform.papers_disk'))->get(SiteBook::FILE);
                $late = max(0, intdiv(($this->book->lastLine()?->getTimestamp() ?? 0) - $at, 60));

                return [$at > 0 && $late <= $this->rules->filesMinutes, $at === 0 ? 'No file has arrived' : ($late === 0 ? 'They are here' : "{$late} min behind")];
            }),
            $this->ask('disk', function (): array {
                $free = (int) floor(100 * (float) disk_free_space(storage_path()) / max(1.0, (float) disk_total_space(storage_path())));

                return [$free >= $this->rules->diskFree, "{$free}% free"];
            }),
            $this->ask('clock', function (): array {
                $heard = $this->talk->heard();
                $off = $heard === null ? null : abs($heard['at'] - $heard['heard']);

                return [$off !== null && $off <= $this->rules->clockSeconds, $off === null ? 'The first site has not answered yet' : "{$off} s apart"];
            }),
            $this->ask('people', function (): array {
                $n = $this->people();

                return [$n >= 2, $n === 1 ? '1 person' : "{$n} people"];
            }),
            $this->ask('calls', fn (): array => ($yes = $this->connections->ready('sms', true) !== null || $this->connections->ready('whatsapp', true) !== null) ? [$yes, 'A service is connected'] : [$yes, 'No service is connected']),
            $this->ask('takes', fn (): array => ($yes = $this->book->mayPromote()) ? [$yes, 'Yes'] : [$yes, 'The hosting has to do it first']),
        ];

        return ['behind' => $behind, 'looks' => $looks];
    }

    /** Seconds of work that are not here yet. 0: everything that the first one had when it last spoke. */
    private function behind(): ?int
    {
        if (! $this->book->follows()) {
            return null;
        }

        $heard = $this->talk->heard();

        if ($heard !== null && $heard['heard'] >= now()->getTimestamp() - 90 && $this->book->position() >= $heard['position']) {
            return 0;
        }

        $last = $this->book->lastLine();

        return $last === null ? null : max(0, now()->getTimestamp() - $last->getTimestamp());
    }

    /** Two at least, and one of them a super admin. */
    private function people(): int
    {
        $able = HqMember::query()->get()->filter(fn (HqMember $m): bool => $m->may(HqAbility::KeepRunning) && Account::query()->find($m->account_id)?->authenticator_confirmed_at !== null);

        return $able->contains(fn (HqMember $m): bool => $m->may(HqAbility::HandleUpdates)) ? $able->pluck('account_id')->unique()->count() : 0;
    }

    /**
     * @param  Closure(): array{bool, string}  $question
     * @return array{key: string, ok: bool, hard: bool, words: string}
     */
    private function ask(string $key, Closure $question, string $broke = 'Could not be looked at'): array
    {
        try {
            [$ok, $words] = $question();
        } catch (Throwable) {
            [$ok, $words] = [false, $broke];
        }

        return ['key' => $key, 'ok' => $ok, 'hard' => in_array($key, self::HARD, true), 'words' => $words];
    }

    public function keep(): void
    {
        Cache::put('site:ready', $this->look(), 600);
    }
}
