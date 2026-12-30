<?php

declare(strict_types=1);

namespace App\GoingHome;

use App\Activity\ActivityLog;
use App\BeforeOperation\BeforeRules;
use App\Centres\StaffMember;
use App\Refusal;
use App\Wards\WardBook;

/**
 * The sheets of the hospital, and every other language.
 *
 * @phpstan-import-type Line from HomeText
 */
final readonly class HomeSheetDesk
{
    public function __construct(private HomeRules $rules, private BeforeRules $languages, private WardBook $book, private ActivityLog $log) {}

    /** @param  list<Line>  $lines */
    public function save(?string $replaces, string $name, array $lines, StaffMember $me): HomeSheet
    {
        return $this->book->alone(function () use ($replaces, $name, $lines, $me): HomeSheet {
            $old = $replaces === null ? null : HomeSheet::query()->whereNull('off_at')->whereNotNull('signed_at')->findOrFail($replaces);
            $old === null && HomeSheet::query()->whereNull('off_at')->count() >= $this->rules->number('mostSheets') && throw new Refusal('Too many sheets. Take an old one away first.');
            $old === null || HomeSheet::query()->where('replaces_id', $old->id)->whereNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'gohome.sheet_written', ['what' => $name]);

            return HomeSheet::create(['replaces_id' => $old?->id, 'name' => $name, 'lines' => $lines, 'made_by' => $me->id]);
        });
    }

    /** Pages that were begun with the old version stay as they are: a doctor has signed each of them. */
    public function sign(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $sheet = HomeSheet::query()->whereNull('off_at')->findOrFail($id);
            $sheet->signed_at === null || throw new Refusal('This is signed already.');
            $sheet->made_by !== $me->id || throw new Refusal('Another doctor has to read and sign what you wrote.');
            $sheet->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $sheet->replaces_id === null || HomeSheet::query()->whereKey($sheet->replaces_id)->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'gohome.sheet_signed', ['what' => $sheet->name]);
        });
    }

    public function off(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $sheet = HomeSheet::query()->whereNull('off_at')->findOrFail($id);
            $sheet->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'gohome.sheet_off', ['what' => $sheet->name]);
        });
    }

    /** @param  array{en: array<string, string>, words: array<string, string>}  $body */
    public function translate(HomeSheet|HomePaper $of, string $lang, array $body, StaffMember $me): void
    {
        $this->book->alone(function () use ($of, $lang, $body, $me): void {
            $column = $of instanceof HomeSheet ? 'sheet_id' : 'paper_id';
            HomeWords::query()->where([$column => $of->id, 'lang' => $lang])->whereNull('checked_at')->whereNull('off_at')->update(['off_at' => now()]);
            HomeWords::create([$column => $of->id, 'lang' => $lang, 'body' => $body, 'made_by' => $me->id]);
            $this->tell('gohome.words_written', $of, $lang, $me);
        });
    }

    public function check(string $id, StaffMember $me): HomeWords
    {
        return $this->book->alone(function () use ($id, $me): HomeWords {
            $words = HomeWords::query()->whereNull('off_at')->findOrFail($id);
            $words->checked_at === null || throw new Refusal('This is compared already.');
            $words->made_by !== $me->id || throw new Refusal('Somebody else who speaks this language has to compare it.');
            HomeWords::query()->where(['sheet_id' => $words->sheet_id, 'paper_id' => $words->paper_id, 'lang' => $words->lang])->whereNotNull('checked_at')->whereNull('off_at')->update(['off_at' => now()]);
            $words->update(['checked_by' => $me->id, 'checked_at' => now()]);
            $this->tell('gohome.words_checked', $this->of($words), $words->lang, $me);

            return $words;
        });
    }

    public function wordsOff(string $id, StaffMember $me): HomeWords
    {
        return $this->book->alone(function () use ($id, $me): HomeWords {
            $words = HomeWords::query()->whereNull('off_at')->findOrFail($id);
            $words->update(['off_at' => now()]);
            $this->tell('gohome.words_off', $this->of($words), $words->lang, $me);

            return $words;
        });
    }

    private function of(HomeWords $words): HomeSheet|HomePaper
    {
        return $words->sheet_id === null ? HomePaper::query()->findOrFail($words->paper_id) : HomeSheet::query()->findOrFail($words->sheet_id);
    }

    private function tell(string $what, HomeSheet|HomePaper $of, string $lang, StaffMember $me): void
    {
        $this->log->centre($me, $what, ['what' => $of instanceof HomeSheet ? $of->name : 'the page of a patient', 'where' => $this->languages->languages[$lang]], patientId: $of instanceof HomePaper ? HomeDesk::stay($of)->patient_id : null);
    }
}
