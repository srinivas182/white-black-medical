<?php

declare(strict_types=1);

namespace App\FirstHour;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Wards\WardSetDesk;
use Closure;
use Illuminate\Support\Facades\DB;

/** What the hospital writes for the first hour. None comes from us, and nobody can use one before a doctor has signed it. */
final readonly class HourFormDesk
{
    public function __construct(private HourRules $rules, private ActivityLog $log, private CentreContext $context) {}

    /**
     * @param  'set'|'handover'|'sort'  $kind
     * @param  list<array{kind: string, words: string, minutes: ?int, help: string, must: bool, again?: ?int}>  $lines
     */
    public function save(string $kind, ?string $replaces, string $name, array $lines, StaffMember $me): HourForm
    {
        return $this->alone(function () use ($kind, $replaces, $name, $lines, $me): HourForm {
            // There is one order of a handover in a hospital, and one list of colours. A new one always follows the one that counts.
            $old = $kind !== 'set' ? $this->counts($kind) : ($replaces === null ? null : HourForm::query()->where('kind', $kind)->whereNotNull('signed_at')->whereNull('off_at')->findOrFail($replaces));
            $kind === 'set' && $old === null && HourForm::query()->where('kind', 'set')->whereNull('off_at')->count() >= $this->rules->number('mostSets') && throw new Refusal("At most {$this->rules->number('mostSets')} sets. Take an old one away first.");
            array_map(fn (array $l) => WardSetDesk::noDose($kind === 'sort' ? "{$l['words']} {$l['help']}" : $l['words']), $lines);
            // Two drafts of the same thing: the newest one stays.
            $drafts = HourForm::query()->where('kind', $kind)->whereNull('signed_at')->whereNull('off_at');
            $kind !== 'set' ? $drafts->update(['off_by' => $me->id, 'off_at' => now()]) : ($old === null || $drafts->where('replaces_id', $old->id)->update(['off_by' => $me->id, 'off_at' => now()]));
            $form = HourForm::create(['kind' => $kind, 'replaces_id' => $old?->id, 'name' => $name, 'lines' => array_map(fn (array $l, int $i): array => ['key' => (string) ($i + 1), ...$l], $lines, array_keys($lines)), 'made_by' => $me->id]);
            $this->log->centre($me, 'hour.form_written', ['what' => $name]);

            return $form;
        });
    }

    public function sign(string $id, StaffMember $me): HourForm
    {
        return $this->alone(function () use ($id, $me): HourForm {
            $form = HourForm::query()->whereNull('off_at')->findOrFail($id);
            $form->signed_at === null || throw new Refusal('This is signed already.');
            $form->made_by !== $me->id || throw new Refusal('Another doctor has to read and sign what you wrote.');
            // The new version counts from now on. Patients who have the old one keep it.
            $form->replaces_id === null || HourForm::query()->whereKey($form->replaces_id)->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $form->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'hour.form_signed', ['what' => $form->name]);

            return $form;
        });
    }

    public function off(string $id, StaffMember $me): void
    {
        $this->alone(function () use ($id, $me): void {
            $form = HourForm::query()->whereNull('off_at')->findOrFail($id);
            $form->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'hour.form_off', ['what' => $form->name]);
        });
    }

    /** The order that counts now. Null: the hospital has signed none. */
    public function handover(): ?HourForm
    {
        return $this->counts('handover');
    }

    /** The colours that count now, the most urgent one first. Null: the hospital has signed none. */
    public function sorting(): ?HourForm
    {
        return $this->counts('sort');
    }

    private function counts(string $kind): ?HourForm
    {
        return HourForm::query()->where('kind', $kind)->whereNotNull('signed_at')->whereNull('off_at')->first();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function alone(Closure $work): mixed
    {
        return DB::transaction(function () use ($work): mixed {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["hour-forms:{$this->context->requireCentreId()}"]);

            return $work();
        });
    }
}
