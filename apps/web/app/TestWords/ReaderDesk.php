<?php

declare(strict_types=1);

namespace App\TestWords;

use App\Country\Country;
use App\Refusal;
use App\Scripts\ScriptCode;
use App\Words\Languages;
use App\Words\WordDesk;
use App\Words\WordRules;
use App\Words\WordText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Doctors and native speakers who read our texts. No account: a link, and a code that came another way.
 * They see texts only, never a patient, a centre or a result.
 */
final readonly class ReaderDesk
{
    private const int AT_ONCE = 60;

    public function __construct(private TestWordRules $rules, private TestWordDesk $desk, private WordDesk $words, private WordRules $wordRules, private ScriptCode $codes) {}

    /**
     * @param  'doctor'|'speaker'  $kind
     * @return array{link: string, code: string, name: string} Shown once. We keep only prints of them
     */
    public function invite(string $kind, string $name, string $number, string $lang, string $me): array
    {
        $name = Str::squish($name);
        // The same rule as for a native speaker on the page of the languages.
        preg_match('/^\p{L}[\p{L}\p{M}\'’.-]*(?: [\p{L}\p{M}\'’.-]+)+$/u', $name) === 1 && mb_strlen($name) <= 80 || throw new Refusal('Type the first and last name.');
        [$token, $code] = [bin2hex(random_bytes(20)), $this->codes->fresh()];
        $today = Country::here()->today();
        WordReader::create([
            'kind' => $kind, 'name' => $name, 'lang' => $kind === 'speaker' ? $lang : null, 'number' => $kind === 'doctor' ? Str::squish($number) : null, 'looked_up_on' => $kind === 'doctor' ? $today->toDateString() : null,
            'test' => Languages::isTest(), 'link_print' => self::linkPrint($token), 'code_print' => self::codePrint($code), 'until' => $today->addDays($this->rules->number('readerDays'))->toDateString(), 'made_by' => $me,
        ]);

        return ['link' => route('reader.enter', $token), 'code' => substr($code, 0, 5).'-'.substr($code, 5), 'name' => $name];
    }

    /** The page closes now. What this person has read stays read. */
    public function stop(string $id): void
    {
        WordReader::query()->whereNull('stopped_at')->findOrFail($id)->update(['stopped_at' => now()]);
    }

    /* ---------- The door ---------- */

    /** The link leaves the address at once. It opens nothing yet. */
    public function enter(Request $request, string $token): void
    {
        $request->session()->forget(['reader', 'reader_at']);
        $request->session()->put('reader_at', self::linkPrint($token));
    }

    public function open(Request $request, string $code): void
    {
        $at = $request->session()->get('reader_at');
        $reader = DB::transaction(function () use ($at, $code): ?WordReader {
            $r = is_string($at) ? WordReader::query()->where('link_print', $at)->lockForUpdate()->first() : null;

            if ($r === null || ! $this->isOpen($r)) {
                return null;
            }

            $fits = hash_equals($r->code_print, self::codePrint($code));
            $tries = $fits ? 0 : $r->tries + 1;
            $r->update(['tries' => $tries, ...($fits ? ['last_at' => now()] : []), ...($tries >= $this->rules->number('tries') ? ['stopped_at' => now()] : [])]);

            return $fits ? $r : null;
        });
        $reader ?? throw new Refusal('The code does not fit to this link, or the page is not open now. After 5 wrong codes it closes. Then ask the person who sent it.');
        $request->session()->regenerate();
        $request->session()->put('reader', ['id' => $reader->id, 'until' => now()->addMinutes($this->rules->number('openMinutes'))->getTimestamp()]);
    }

    public function close(Request $request): void
    {
        $request->session()->forget(['reader', 'reader_at']);
    }

    /** Who has the page open now. Asked each time, so a stop counts at once. */
    public function who(Request $request): ?WordReader
    {
        $open = $request->session()->get('reader');
        $r = is_array($open) && $open['until'] > now()->getTimestamp() ? WordReader::query()->where('id', $open['id'])->first() : null;

        return $r !== null && $this->isOpen($r) ? $r : null;
    }

    /** @return array<string, mixed> What this person has not read yet */
    public function page(WordReader $r): array
    {
        $items = $r->kind === 'doctor' ? $this->forDoctor($r) : $this->forSpeaker($r);
        $done = $r->kind === 'doctor' ? TestTextRead::query()->where('reader_id', $r->id)->distinct()->count('text_key') : WordText::query()->where('lang', $r->lang)->where(fn ($q) => $q->where('by', $r->name)->orWhere('second', $r->name))->count();

        return ['kind' => $r->kind, 'name' => $r->name, 'number' => (string) $r->number, 'lang' => (string) $r->lang, 'langName' => $r->lang === null ? '' : ($this->wordRules->languages()[$r->lang]['title'] ?? ''), 'until' => $r->until, 'test' => $r->test, 'left' => count($items), 'done' => $done, 'items' => array_slice($items, 0, self::AT_ONCE)];
    }

    /** A doctor signs exactly these words, or the own ones instead. */
    public function yes(WordReader $r, string $key, string $seen, ?string $about, ?string $why): void
    {
        DB::transaction(function () use ($r, $key, $seen, $about, $why): void {
            $mark = $about === null || $why === null ? $seen : $this->desk->write($key, $about, $why, $seen, $r->name, $r);
            $this->desk->answer($key, 'yes', '', $mark, $r);
            $r->update(['last_at' => now()]);
        });
    }

    public function no(WordReader $r, string $key, string $seen, string $words): void
    {
        $this->desk->answer($key, 'no', $words, $seen, $r);
        $r->update(['last_at' => now()]);
    }

    /** A native speaker says that it is right, or writes it better and says so. */
    public function read(WordReader $r, string $id, int $version, ?string $text): void
    {
        $r->kind === 'speaker' || abort(404);
        DB::transaction(function () use ($r, $id, $version, $text): void {
            $lang = (string) $r->lang;
            $now = $text === null ? $version : $this->words->write($lang, $id, $text, $version, $r->name)->version;
            $this->words->check($lang, $id, $r->name, $now, $r->name);
            $r->update(['last_at' => now()]);
        });
    }

    /** @return list<array<string, mixed>> */
    private function forDoctor(WordReader $r): array
    {
        $said = TestTextRead::query()->where('reader_id', $r->id)->get()->map(fn (TestTextRead $x): string => "{$x->text_key} {$x->mark}")->all();
        // What was signed before the last change, so that only the difference has to be read.
        $signed = TestTextRead::query()->where('answer', 'yes')->when(! $r->test, fn ($q) => $q->where('test', false))->orderBy('created_at')->orderBy('id')->get()->groupBy('text_key');
        $versions = TestTextVersion::query()->orderBy('created_at')->orderBy('id')->get()->groupBy('text_key');
        $drafts = $this->rules->drafts();
        $items = [];

        foreach ($this->desk->all() as $key => $t) {
            // The draft beside words that are signed.
            $t = $t['next'] === null ? $t : [...$t, ...$t['next'], 'state' => 'wait'];

            if ($t['state'] === 'signed' || in_array("{$key} {$t['mark']}", $said, true)) {
                continue;
            }

            $d = $drafts[$key];
            $mark = $signed->get($key)?->last()?->mark;
            $old = $mark === null ? null : ($versions->get($key)?->firstWhere('mark', $mark) ?? (TestWordDesk::mark($d['about'], $d['why']) === $mark ? (object) $d : null));
            $items[] = ['key' => $key, 'title' => $t['title'], 'also' => $d['also'], 'group' => $this->rules->groups()[$d['group']], 'about' => $t['about'], 'why' => $t['why'], 'mark' => $t['mark'], 'source' => $d['source'], 'sourceName' => $this->rules->sourceName(), 'readOn' => $this->rules->read(), 'asked' => $t['asked'], 'old' => $old === null || $mark === $t['mark'] ? null : ['about' => $old->about, 'why' => $old->why]];
        }

        return $items;
    }

    /** @return list<array<string, mixed>> Words about tests first, then the pages that everybody needs */
    private function forSpeaker(WordReader $r): array
    {
        $lang = (string) $r->lang;
        $rows = WordText::query()->where('lang', $lang)->get()->keyBy('word_id');
        $drafts = $this->wordRules->drafts($lang);
        $places = $this->wordRules->places();
        $items = [];

        foreach ($this->wordRules->words() as $id => $w) {
            $row = $rows->get($id);

            // Read by this person already, or by everybody who is needed.
            if ($row !== null && ($row->state === 'checked' || Str::ascii(mb_strtolower($row->by)) === Str::ascii(mb_strtolower($r->name)))) {
                continue;
            }

            $items[] = ['id' => $id, 'place' => $places[$w['place']]['title'], 'en' => $w['en'], 'text' => $row->text ?? $drafts[$w['en']] ?? '', 'version' => $row->version ?? 0, 'two' => $w['careful'] ?? false, 'rank' => ($places[$w['place']]['core'] ? 1 : ($w['place'] === 'tests' ? 0 : 2))];
        }

        usort($items, fn (array $a, array $b): int => $a['rank'] <=> $b['rank']);

        return $items;
    }

    private function isOpen(WordReader $r): bool
    {
        return $r->stopped_at === null && $r->until >= Country::here()->today()->toDateString();
    }

    private static function linkPrint(string $token): string
    {
        return hash_hmac('sha256', 'reader-link:'.$token, config()->string('app.key'));
    }

    private static function codePrint(string $code): string
    {
        return hash_hmac('sha256', 'reader-code:'.ScriptCode::plain($code), config()->string('app.key'));
    }
}
