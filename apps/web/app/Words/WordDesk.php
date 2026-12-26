<?php

declare(strict_types=1);

namespace App\Words;

use App\Refusal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Writes texts in other languages, and keeps who checked them. One text at a time: nobody reads a thousand with one tap. */
final readonly class WordDesk
{
    private const int LONGEST = 1200;

    public function __construct(private WordRules $rules, private Languages $languages) {}

    /** A changed text is a draft again, also when only one letter is different. */
    public function write(string $lang, string $id, string $text, int $version, string $me): WordText
    {
        return DB::transaction(function () use ($lang, $id, $text, $version, $me): WordText {
            $word = $this->word($lang, $id);
            $text = $this->clean($word['en'], $text);
            $row = $this->row($lang, $id, $version, $me);

            if ($row->exists && $row->text === $text) {
                return $row;
            }

            return $this->put($row, $text, 'written', $me);
        });
    }

    /** @param  string  $name  Of the native speaker who read it, not of the person who types it here */
    public function check(string $lang, string $id, string $name, int $version, string $me): WordText
    {
        return DB::transaction(function () use ($lang, $id, $name, $version, $me): WordText {
            $word = $this->word($lang, $id);
            $name = Str::squish($name);
            preg_match('/^\p{L}[\p{L}\p{M}\'’.-]*(?: [\p{L}\p{M}\'’.-]+)+$/u', $name) === 1 && mb_strlen($name) <= 80 || throw new Refusal('Type the first and last name of the person who read it.');
            $row = $this->row($lang, $id, $version, $me);
            $row->text === '' && throw new Refusal('There is no text yet. Write it first.');
            $row->state === 'checked' && throw new Refusal('This text is checked already.');
            $two = $word['careful'] ?? false;
            $second = $row->state === 'half';
            $second && Str::ascii(mb_strtolower($row->by)) === Str::ascii(mb_strtolower($name)) && throw new Refusal("{$row->by} has checked it already. Words about health and privacy need a second person.");
            $row->fill([...($second ? ['second' => $name] : ['by' => $name]), 'state' => $two && ! $second ? 'half' : 'checked', 'checked_at' => now(), 'version' => $row->exists ? $row->version + 1 : 1])->save();
            $this->note($row, $second ? 'second' : 'checked', $name, $me);

            return $row;
        });
    }

    /** Somebody found a mistake. The text stays, but no patient sees it until it is checked again. */
    public function back(string $lang, string $id, int $version, string $me): WordText
    {
        return DB::transaction(function () use ($lang, $id, $version, $me): WordText {
            $this->word($lang, $id);
            $row = $this->row($lang, $id, $version, $me);
            $row->state === 'draft' && throw new Refusal('This text is not checked, so nobody sees it.');
            $row->fill(['state' => 'draft', 'by' => '', 'second' => '', 'checked_at' => null, 'version' => $row->version + 1])->save();
            $this->note($row, 'back', '', $me);

            return $row;
        });
    }

    /**
     * A table from a translator. Everything in it is a draft, whatever stands in the column of the state.
     *
     * @return array{saved: int, same: int, wrong: list<string>}
     */
    public function import(string $lang, string $file, string $me): array
    {
        isset($this->rules->languages()[$lang]) || throw new Refusal('We do not have this language.');
        $lines = $this->lines($file);
        $saved = $same = 0;
        $wrong = [];

        DB::transaction(function () use ($lang, $lines, $me, &$saved, &$same, &$wrong): void {
            $rows = WordText::query()->where('lang', $lang)->lockForUpdate()->get()->keyBy('word_id');
            $drafts = $this->rules->drafts($lang);

            foreach ($lines as $number => [$id, $en, $text]) {
                $word = $this->rules->words()[$id] ?? null;

                if ($word === null || $word['en'] !== $en) {
                    $wrong[] = "Line {$number}: the English has changed, or the line is not ours.";

                    continue;
                }

                if (trim($text) === '') {
                    continue;
                }

                try {
                    $text = $this->clean($word['en'], $text);
                } catch (Refusal $e) {
                    $wrong[] = "Line {$number}: {$e->getMessage()}";

                    continue;
                }

                if (($rows->get($id)->text ?? $drafts[$en] ?? null) === $text) {
                    $same++;

                    continue;
                }

                $this->put($rows->get($id) ?? new WordText(['lang' => $lang, 'word_id' => $id, 'en' => $en]), $text, 'import', $me);
                $saved++;
            }
        });

        return ['saved' => $saved, 'same' => $same, 'wrong' => $wrong];
    }

    /** @return list<list<string>> The table for a translator */
    public function export(string $lang): array
    {
        isset($this->rules->languages()[$lang]) || abort(404);
        $rows = WordText::query()->where('lang', $lang)->get()->keyBy('word_id');
        $drafts = $this->rules->drafts($lang);
        $out = [['id', 'place', 'english', 'text', 'state', 'checked by']];

        foreach ($this->rules->words() as $id => $word) {
            $row = $rows->get($id);
            $text = $row->text ?? $drafts[$word['en']] ?? '';
            $out[] = [$id, $this->rules->places()[$word['place']]['title'], $word['en'], $text, $text === '' ? 'missing' : ($row->state ?? 'draft'), implode(', ', array_filter([$row->by ?? '', $row->second ?? '']))];
        }

        return $out;
    }

    /** @return array{id: string, place: string, en: string, careful?: bool, message?: string} */
    private function word(string $lang, string $id): array
    {
        isset($this->rules->languages()[$lang]) || abort(404);

        return $this->rules->words()[$id] ?? abort(404);
    }

    private function row(string $lang, string $id, int $version, string $me): WordText
    {
        // Two people can begin with the same text at the same moment.
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["word:{$lang}:{$id}"]);
        $row = WordText::query()->where(['lang' => $lang, 'word_id' => $id])->lockForUpdate()->first();
        ($row->version ?? 0) === $version || throw new Refusal('Somebody else changed this text a moment ago. Read it again.');
        $en = $this->rules->words()[$id]['en'];

        return $row ?? new WordText(['lang' => $lang, 'word_id' => $id, 'en' => $en, 'text' => $this->rules->drafts($lang)[$en] ?? '', 'written_by' => $me]);
    }

    private function put(WordText $row, string $text, string $what, string $me): WordText
    {
        $row->fill(['text' => $text, 'state' => 'draft', 'by' => '', 'second' => '', 'checked_at' => null, 'written_by' => $me, 'version' => $row->exists ? $row->version + 1 : 1])->save();
        $this->note($row, $what, '', $me);

        return $row;
    }

    private function note(WordText $row, string $what, string $name, string $me): void
    {
        WordEvent::query()->create(['lang' => $row->lang, 'word_id' => $row->word_id, 'what' => $what, 'text' => $row->text, 'name' => $name, 'by' => $me]);
        $this->languages->forget($row->lang);
    }

    private function clean(string $en, string $text): string
    {
        // Some texts begin or end with a space, because another one follows.
        $text = (preg_match('/^\s/', $en) === 1 ? ' ' : '').Str::squish(strip_tags($text)).(preg_match('/\s$/', $en) === 1 ? ' ' : '');
        trim($text) === '' && throw new Refusal('Write the text first.');
        mb_strlen($text) > self::LONGEST && throw new Refusal('This text is too long.');

        if (WordRules::blanks($text) !== WordRules::blanks($en)) {
            $blanks = WordRules::blanks($en);

            throw new Refusal($blanks === [] ? 'The English has no blank, so take the brackets out.' : 'Keep the blanks as they are: '.implode(' ', $blanks).'. A name, a day or a number comes there.');
        }

        return $text;
    }

    /** @return array<int, array{string, string, string}> */
    private function lines(string $file): array
    {
        $help = 'Use the table that you took from here, and save it as CSV UTF-8.';
        $file = str_starts_with($file, "\xEF\xBB\xBF") ? substr($file, 3) : $file;
        mb_check_encoding($file, 'UTF-8') || throw new Refusal("The letters of this file cannot be read. {$help}");
        $first = strtok($file, "\r\n") ?: '';
        $sign = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $stream = fopen('php://memory', 'r+b') ?: throw new Refusal($help);
        fwrite($stream, $file);
        rewind($stream);
        $names = array_map(fn (?string $c): string => mb_strtolower(trim((string) $c)), fgetcsv($stream, null, $sign, '"', '') ?: []);
        $at = array_map(fn (string $n): int|false => array_search($n, $names, true), ['id', 'english', 'text']);
        in_array(false, $at, true) && throw new Refusal("The columns id, english and text are missing. {$help}");
        $out = [];
        $number = 1;

        while (($cells = fgetcsv($stream, null, $sign, '"', '')) !== false) {
            $number++;
            $number > 5000 && throw new Refusal('This table is too long. '.$help);
            // The table puts a quote in front of a cell that looks like a sum.
            [$id, $en, $text] = array_map(fn (int $i): string => (string) preg_replace("/^'(?=\s*[=+\-@])/", '', (string) ($cells[$i] ?? '')), array_map(intval(...), $at));
            $id === '' || $out[$number] = [$id, $en, $text];
        }

        fclose($stream);

        return $out;
    }
}
