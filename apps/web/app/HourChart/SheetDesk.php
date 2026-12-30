<?php

declare(strict_types=1);

namespace App\HourChart;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Refusal;
use App\Wards\WardBook;

/** Sheets of the hospital: the lines of a chart, and the steps when somebody has died. */
final readonly class SheetDesk
{
    public function __construct(private WardBook $book, private CloseRules $rules, private ActivityLog $log) {}

    /**
     * @param  'hours'|'last'  $kind
     * @param  array<string, mixed>  $body
     */
    public function save(string $kind, ?string $replaces, string $name, array $body, StaffMember $me): void
    {
        $this->book->alone(function () use ($kind, $replaces, $name, $body, $me): void {
            $of = CareSheet::query()->where('kind', $kind)->whereNull('off_at');
            $old = $kind === 'last' ? (clone $of)->whereNotNull('signed_at')->first() : ($replaces === null ? null : (clone $of)->whereNotNull('signed_at')->findOrFail($replaces));
            $old !== null || $kind === 'last' || (clone $of)->count() < $this->rules->number('sheets') || throw new Refusal('Too many sheets. Take an old one away first.');
            (clone $of)->whereNull('signed_at')->when($kind === 'hours', fn ($q) => $old === null ? $q->whereNull('replaces_id')->where('name', $name) : $q->where('replaces_id', $old->id))->update(['off_by' => $me->id, 'off_at' => now()]);
            CareSheet::create(['kind' => $kind, 'replaces_id' => $old?->id, 'name' => $name, 'body' => $body, 'made_by' => $me->id]);
            $this->log->centre($me, 'sheet.written', ['what' => $name]);
        });
    }

    /** Charts that run go on with the sheet with which they began. */
    public function sign(string $id, StaffMember $me): CareSheet
    {
        return $this->book->alone(function () use ($id, $me): CareSheet {
            $sheet = CareSheet::query()->whereNull('off_at')->findOrFail($id);
            $sheet->signed_at === null || throw new Refusal('This is signed already.');
            $sheet->made_by !== $me->id || throw new Refusal('Another doctor has to read and sign what you wrote.');
            $old = CareSheet::query()->where('kind', $sheet->kind)->whereNotNull('signed_at')->whereNull('off_at');
            $sheet->kind === 'last' ? $old->update(['off_by' => $me->id, 'off_at' => now()]) : ($sheet->replaces_id === null || $old->whereKey($sheet->replaces_id)->update(['off_by' => $me->id, 'off_at' => now()]));
            $sheet->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'sheet.signed', ['what' => $sheet->name]);

            return $sheet;
        });
    }

    public function off(string $id, StaffMember $me): CareSheet
    {
        return $this->book->alone(function () use ($id, $me): CareSheet {
            $sheet = CareSheet::query()->whereNull('off_at')->findOrFail($id);
            $sheet->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'sheet.off', ['what' => $sheet->name]);

            return $sheet;
        });
    }
}
