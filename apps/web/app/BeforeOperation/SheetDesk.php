<?php

declare(strict_types=1);

namespace App\BeforeOperation;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Refusal;
use App\Wards\StayPlan;
use App\Wards\WardBook;

/** The words of the hospital: written, signed, and put into other languages. */
final readonly class SheetDesk
{
    public function __construct(private BeforeRules $rules, private WardBook $book, private ActivityLog $log) {}

    /** @param  array{parts: list<array{key: string, title: string, words: string}>, questions: list<array{key: string, words: string, kind: string, tell: string}>, stops: list<array{key: string, words: string, minutes: int}>}  $body */
    public function save(?string $replaces, string $name, array $body, StaffMember $me): OperationSheet
    {
        return $this->book->alone(function () use ($replaces, $name, $body, $me): OperationSheet {
            $old = $replaces === null ? null : OperationSheet::query()->whereNull('off_at')->whereNotNull('signed_at')->findOrFail($replaces);
            $old === null && OperationSheet::query()->whereNull('off_at')->count() >= $this->rules->number('mostSheets') && throw new Refusal('Too many sheets. Take an old one away first.');
            $old === null || OperationSheet::query()->where('replaces_id', $old->id)->whereNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'operation.sheet_written', ['what' => $name]);

            return OperationSheet::create(['replaces_id' => $old?->id, 'name' => $name, 'body' => $body, 'made_by' => $me->id]);
        });
    }

    /** @return int How many people have to read again */
    public function sign(string $id, StaffMember $me): int
    {
        return $this->book->alone(function () use ($id, $me): int {
            $sheet = OperationSheet::query()->whereNull('off_at')->findOrFail($id);
            $sheet->signed_at === null || throw new Refusal('This is signed already.');
            $sheet->made_by !== $me->id || throw new Refusal('Another doctor has to read and sign what you wrote.');
            $sheet->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'operation.sheet_signed', ['what' => $sheet->name]);

            if ($sheet->replaces_id === null) {
                return 0;
            }

            OperationSheet::query()->whereKey($sheet->replaces_id)->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            // Hours and questions can be new. So everybody who still comes gets the new words, a message, and is asked again.
            $ahead = Operation::query()->where('sheet_id', $sheet->replaces_id)->whereNull('off_at')->whereIn('plan_id', StayPlan::query()->where('state', 'planned')->select('id'))->pluck('id');
            Operation::query()->whereKey($ahead)->update(['sheet_id' => $sheet->id, 'tell' => 'changed', 'reminded_for' => null]);

            return $ahead->count();
        });
    }

    public function off(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $sheet = OperationSheet::query()->whereNull('off_at')->findOrFail($id);
            Operation::query()->where('sheet_id', $sheet->id)->whereNull('off_at')->whereIn('plan_id', StayPlan::query()->where('state', 'planned')->select('id'))->exists() && throw new Refusal('Somebody who still comes reads this sheet. Write a new version instead.');
            $sheet->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'operation.sheet_off', ['what' => $sheet->name]);
        });
    }

    /** @param  array{name: string, parts: array<string, array{title: string, words: string}>, questions: array<string, string>, stops: array<string, string>}  $body */
    public function translate(string $id, string $lang, array $body, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $lang, $body, $me): void {
            $sheet = OperationSheet::query()->whereNull('off_at')->findOrFail($id);
            OperationWords::query()->where(['sheet_id' => $sheet->id, 'lang' => $lang])->whereNull('checked_at')->whereNull('off_at')->update(['off_at' => now()]);
            OperationWords::create(['sheet_id' => $sheet->id, 'lang' => $lang, 'body' => $body, 'made_by' => $me->id]);
            $this->log->centre($me, 'operation.words_written', ['what' => $sheet->name, 'where' => $this->rules->languages[$lang]]);
        });
    }

    public function check(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $words = OperationWords::query()->whereNull('off_at')->findOrFail($id);
            $words->checked_at === null || throw new Refusal('This is checked already.');
            $words->made_by !== $me->id || throw new Refusal('Somebody else who speaks this language has to compare it.');
            OperationWords::query()->where(['sheet_id' => $words->sheet_id, 'lang' => $words->lang])->whereNotNull('checked_at')->whereNull('off_at')->update(['off_at' => now()]);
            $words->update(['checked_by' => $me->id, 'checked_at' => now()]);
            $this->log->centre($me, 'operation.words_checked', ['what' => OperationSheet::query()->findOrFail($words->sheet_id)->name, 'where' => $this->rules->languages[$words->lang]]);
        });
    }

    public function wordsOff(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $words = OperationWords::query()->whereNull('off_at')->findOrFail($id);
            $words->update(['off_at' => now()]);
            $this->log->centre($me, 'operation.words_off', ['where' => $this->rules->languages[$words->lang]]);
        });
    }
}
