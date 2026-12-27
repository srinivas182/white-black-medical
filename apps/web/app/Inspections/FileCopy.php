<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Care\CareBook;
use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Country\Country;
use App\Exchange\ExchangeRules;
use App\Notes\Note;
use App\Notes\NoteRules;
use App\Patients\Patient;
use App\Scripts\Prescription;
use Illuminate\Support\Carbon;

/** Chosen parts of one file, without the name where that is possible. What stays here is counted and said. */
final readonly class FileCopy
{
    public function __construct(private NoteRules $notes, private ExchangeRules $private) {}

    /**
     * @param  list<string>  $parts
     * @return array{who: string, entries: list<array{day: string, title: string, lines: list<string>}>, left: int}
     */
    public function make(Patient $patient, array $parts, string $from, string $until, bool $named, int $number, Centre $centre): array
    {
        $files = array_values(array_unique([$patient->id, ...CareBook::files($patient)]));
        $zone = Country::of($centre->country)->timezone;
        $clean = $named ? fn (string $w): string => $w : fn (string $w): string => $this->without($w, $patient);
        [$entries, $left] = [[], 0];

        if (in_array('notes', $parts, true)) {
            $notes = Note::query()->with('person')->whereIn('patient_id', $files)->whereBetween('about_day', [$from, $until])->whereNotIn('id', Note::query()->whereNotNull('corrects_id')->select('corrects_id'))->orderBy('about_day')->orderBy('id')->get();
            $left = $notes->where('closed', true)->count();

            foreach ($notes->where('closed', false) as $n) {
                $entries[] = ['day' => $n->about_day, 'title' => "Note, {$n->person->name}", 'lines' => array_map(fn (array $p): string => $clean("{$p['title']}: {$p['text']}"), $this->notes->parts($n->body))];
            }
        }

        if (in_array('measured', $parts, true)) {
            $start = Carbon::parse($from, $zone)->utc();
            $end = Carbon::parse($until, $zone)->addDay()->utc();

            foreach (VitalSigns::query()->with('person')->whereIn('patient_id', $files)->where('taken_at', '>=', $start)->where('taken_at', '<', $end)->whereNotIn('id', VitalSigns::query()->whereNotNull('corrects_id')->select('corrects_id'))->orderBy('taken_at')->orderBy('id')->get() as $v) {
                $v->values === [] || $entries[] = ['day' => $v->taken_at->copy()->setTimezone($zone)->toDateString(), 'title' => "Measured, {$v->person->name}", 'lines' => array_map(fn (string $k): string => ucfirst($k).": {$v->values[$k]}", array_keys($v->values))];
            }
        }

        if (in_array('scripts', $parts, true)) {
            foreach (Prescription::query()->whereIn('patient_id', $files)->where('signed', '<>', 'practice')->whereBetween('day', [$from, $until])->orderBy('day')->orderBy('id')->get() as $s) {
                $said = $s->read();
                $entries[] = ['day' => $s->day, 'title' => 'Prescription, '.($said['prescriber']['name'] ?? '').($s->stopped_at === null ? '' : ', stopped'), 'lines' => array_map(fn (array $i): string => $clean(trim("{$i['name']} {$i['strength']}, {$i['quantity']} {$i['unit']}. {$i['how']}")), $said['items'])];
            }
        }

        usort($entries, fn (array $a, array $b): int => $a['day'] <=> $b['day']);
        $sex = ['female' => 'woman', 'male' => 'man'][$patient->sex] ?? 'person';

        return ['who' => $named ? "{$patient->name()}, file {$patient->file_number}, born {$patient->birth_date}" : "Patient {$number}, {$sex}, born in ".substr($patient->birth_date, 0, 4), 'entries' => $entries, 'left' => $left];
    }

    /** @param  array{entries: list<array{day: string, title: string, lines: list<string>}>}  $body */
    public function tellsMuch(array $body): bool
    {
        return $this->private->staysHere(implode("\n", array_merge(...array_map(fn (array $e): array => $e['lines'], $body['entries']) ?: [[]])));
    }

    /** Names and long numbers inside the text. A person has to look too: a story can tell who somebody is. */
    private function without(string $words, Patient $patient): string
    {
        foreach ([$patient->first_name, $patient->last_name] as $name) {
            foreach (preg_split('/[\s-]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                $words = mb_strlen($part) < 3 ? $words : (string) preg_replace('/(?<!\p{L})'.preg_quote($part, '/').'(?!\p{L})/iu', '[name]', $words);
            }
        }

        return (string) preg_replace('/\+?\d(?:[ -]?\d){8,}/', '[number]', $words);
    }
}
