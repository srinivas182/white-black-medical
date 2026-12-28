<?php

declare(strict_types=1);

namespace App\Plain;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Imaging\PictureLetters;
use App\Lab\LabWork;
use App\Patients\Patient;
use App\Refusal;
use App\TestWords\TestWordDesk;

/** Results in the account of a patient. Nothing of a child from 12 years on in the account of a parent. */
final readonly class MyResults
{
    public function __construct(private LinkedFiles $files, private PlainRules $rules, private PlainDesk $desk, private PlainReport $report, private PictureLetters $pictures) {}

    /** @return array{rows: list<array<string, mixed>>, pictures: list<array<string, mixed>>, emergency: list<array{title: string, number: string}>, answerHours: int} */
    public function page(Account $account): array
    {
        $rows = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->get() as $link) {
            $link->seesAll() && array_push($rows, ...($this->files->inside($link, function (Centre $centre) use ($link): array {
                $patient = $this->desk->on($centre) ? Patient::query()->find($link->patient_id) : null;

                return $patient === null ? [] : $this->report->rows($link->id, $link->person->first_name, $patient, $centre);
            }) ?? []));
        }

        return ['rows' => $rows, 'pictures' => $this->pictures($account), ...$this->around()];
    }

    /** @return list<array<string, mixed>> What a doctor has shown about X-rays and scans */
    private function pictures(Account $account): array
    {
        $rows = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->get() as $link) {
            $link->seesAll() && array_push($rows, ...($this->files->inside($link, function (Centre $centre) use ($link): array {
                $patient = Patient::query()->find($link->patient_id);

                return $patient === null ? [] : $this->pictures->rows($link->id, $link->person->first_name, $patient, $centre);
            }) ?? []));
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public function picture(Account $account, string $linkId, string $order): array
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless($link->seesAll(), 404);
        $row = $this->files->inside($link, function (Centre $centre) use ($link, $order): ?array {
            $row = $this->pictures->rows($link->id, $link->person->first_name, Patient::query()->findOrFail($link->patient_id), $centre, $order)[0] ?? null;
            $row === null || $row['again'] || $this->pictures->opened($order);

            return $row;
        });

        return ['picture' => $row ?? abort(404), 'emergency' => $this->around()['emergency']];
    }

    /** @return ?int How many are new, or have a new answer. Null: this person has no results */
    public function news(Account $account): ?int
    {
        ['rows' => $rows, 'pictures' => $pictures] = $this->page($account);

        return $rows === [] && $pictures === [] ? null : count(array_filter($pictures, fn (array $r): bool => $r['fresh'] && ! $r['again'])) + count(array_filter($rows, fn (array $r): bool => ($r['fresh'] || $r['answered']) && ! $r['again']));
    }

    /** @return list<array<string, mixed>> For "all my data". Loading a file is not reading a result, so the doctor does not see it as opened */
    public function export(Account $account): array
    {
        return array_map(function (array $r) use ($account): array {
            $one = $this->inside($account, $r['link'], fn (Centre $centre, CareLink $link, Patient $patient): array => $this->report->one($link->id, $link->person->first_name, $patient, $found = $this->find($patient, $r['id']), $this->desk->letter($found), $centre));

            return array_diff_key($one, ['link' => 0, 'id' => 0, 'mayAsk' => 0, 'fresh' => 0]);
        }, $this->page($account)['rows']);
    }

    /** @return array<string, mixed> Opening it is what the doctor sees as "opened" */
    public function one(Account $account, string $link, string $work): array
    {
        return ['result' => $this->inside($account, $link, function (Centre $centre, CareLink $link, Patient $patient) use ($work): array {
            $found = $this->find($patient, $work);
            $letter = $this->desk->letter($found);
            $letter !== null && ($letter->opened_at === null || $letter->answered_at !== null) && $letter->update(['opened_at' => $letter->opened_at ?? now(), 'answered_at' => null]);

            return $this->report->one($link->id, $link->person->first_name, $patient, $found, $letter, $centre);
        }), ...$this->around()];
    }

    public function ask(Account $account, string $link, string $work, string $words, string $key): void
    {
        $this->inside($account, $link, fn (Centre $centre, CareLink $link, Patient $patient) => $this->desk->ask($this->find($patient, $work), $words, $link->person->relation === 'self' ? $link->person->first_name : "The account of {$link->person->first_name}", $key, $centre));
    }

    public function clear(Account $account, string $link, string $work): void
    {
        $this->inside($account, $link, function (Centre $centre, CareLink $link, Patient $patient) use ($work): void {
            $letter = $this->desk->letter($this->find($patient, $work)) ?? throw new Refusal('This result is looked at again now. Please call the centre.');
            $letter->update(['opened_at' => $letter->opened_at ?? now(), 'clear_at' => $letter->clear_at ?? now()]);
        });
    }

    /** Only which text and why. The centre and we never learn who it was. */
    public function stuck(Account $account, string $link, string $work, string $key, string $why, string $lang): void
    {
        $this->inside($account, $link, function (Centre $centre, CareLink $link, Patient $patient) use ($account, $work, $key, $why, $lang): void {
            $words = $this->report->wordsOf($this->find($patient, $work)->test_id, $centre);
            // Nobody counts for a text that does not stand on the page.
            in_array($key, [$words['key'], ...array_values($words['partKeys'])], true) || abort(404);
            app(TestWordDesk::class)->stuck($key, $why, $lang, $account->id);
        });
    }

    /** @return array{sound: string, kind: string} */
    public function voice(Account $account, string $link, string $work): array
    {
        return $this->inside($account, $link, function (Centre $centre, CareLink $link, Patient $patient) use ($work): array {
            $letter = $this->desk->letter($this->find($patient, $work)) ?? abort(404);

            return ['sound' => $this->desk->voice($letter), 'kind' => "audio/{$letter->voice_kind}"];
        });
    }

    /** Only what a doctor lets this person see. Everything else is not there at all. */
    private function find(Patient $patient, string $work): LabWork
    {
        return LabWork::query()->whereIn('patient_id', CareBook::files($patient))->whereNotNull('shown_id')->findOrFail($work);
    }

    /** @return array{emergency: list<array{title: string, number: string}>, answerHours: int} */
    private function around(): array
    {
        return ['emergency' => Country::of(config()->string('platform.country'))->emergency, 'answerHours' => $this->rules->answerHours];
    }

    /**
     * @template T
     *
     * @param  callable(Centre, CareLink, Patient): T  $work
     * @return T
     */
    private function inside(Account $account, string $linkId, callable $work): mixed
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless($link->seesAll(), 404);
        $done = $this->files->inside($link, function (Centre $centre) use ($link, $work): array {
            $this->desk->on($centre) || abort(404);

            return [$work($centre, $link, Patient::query()->findOrFail($link->patient_id))];
        });

        return $done === null ? throw new Refusal('This centre is closed now.') : $done[0];
    }
}
