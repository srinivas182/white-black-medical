<?php

declare(strict_types=1);

namespace App\EmergencyBoard;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\FirstHour\Arrival;
use App\FirstHour\ArrivalBook;
use App\FirstHour\ArrivalLine;
use App\FirstHour\HourFormDesk;
use App\FirstHour\HourRules;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Colours and bays. A person gives a colour, and the program never proposes one: it does not know who is most ill.
 * Names of colours, their order and every minute come from the form that the hospital has written and a doctor has signed.
 */
final readonly class BoardDesk
{
    public const string UPDATE = 'emergency-board';

    public function __construct(private ArrivalBook $book, private HourFormDesk $forms, private HourRules $rules, private ActivityLog $log, private Updates $updates, private CentreContext $context) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    public function sort(string $id, string $formId, string $line, string $words, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($id, $formId, $line, $words, $key, $me): void {
            $a = $this->here($id);

            if (ArrivalSort::query()->where('key', $key)->exists()) {
                return;
            }

            $form = $this->forms->sorting();
            $form?->id === $formId || throw new Refusal('Your hospital has new colours. Open the page again.');
            $place = array_search($line, array_column($form->lines, 'key'), true);
            $place === false && throw ValidationException::withMessages(['line' => 'Choose a colour.']);
            $colour = $form->lines[$place];
            $before = ArrivalSort::query()->where('arrival_id', $a->id)->orderByDesc('id')->first();
            $was = $before?->form_id === $form->id ? array_search($before->line, array_column($form->lines, 'key'), true) : null;
            // Somebody who has to wait longer now: the next person has to read why.
            $was !== null && $place > $was && mb_strlen($words) < 3 && throw ValidationException::withMessages(['words' => 'This patient has to wait longer now. Write what you saw.']);
            // The same colour again does not begin a new wait. A new one counts from now, the first one from the door.
            $from = $before === null ? $a->came_at : now();
            ArrivalSort::create(['arrival_id' => $a->id, 'key' => $key, 'form_id' => $form->id, 'line' => $line, 'words' => $words, 'made_by' => $me->id,
                'see_by' => $before !== null && $was === $place ? $before->see_by : ($colour['minutes'] === null ? null : $from->copy()->addMinutes($colour['minutes'])), 'again_by' => ($colour['again'] ?? null) === null ? null : now()->addMinutes($colour['again'])]);
            $this->book->tell($a, 'sorted', ['name' => $colour['words'], 'words' => $words], $me);
            $this->log->centre($me, 'hour.sorted', ['number' => (string) $a->number, 'what' => $colour['words']], patientId: $a->patient_id);
        });
    }

    /** A doctor stands at the patient. Then nobody waits for one any more. */
    public function doctor(string $id, string $name, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($id, $name, $key, $me): void {
            $a = $this->here($id);
            ArrivalLine::query()->where('key', $key)->exists() || $this->book->tell($a, 'doctor', ['name' => $name], $me, $key);
        });
    }

    /** @param  ?string  $bayId  Null: nowhere, for example on the way to pictures */
    public function place(string $id, ?string $bayId, StaffMember $me): void
    {
        $this->alone(function () use ($id, $bayId, $me): void {
            $a = $this->here($id);
            $bay = $bayId === null ? null : (ArrivalBay::query()->whereNull('off_at')->find($bayId) ?? throw new Refusal('This bay was taken away. Open the page again.'));

            if ($a->bay_id === $bay?->id) {
                return;
            }

            $there = $bay === null || $bay->many ? null : Arrival::query()->where(['state' => 'on', 'bay_id' => $bay->id])->first();
            $there === null || throw new Refusal("Number {$there->number} lies there. Move that patient first.");
            $this->leave($a);
            $a->update(['bay_id' => $bay?->id, 'bay_alone' => $bay !== null && ! $bay->many]);
            $this->book->tell($a, 'bay', ['name' => $bay->name ?? ''], $me);
        });
    }

    public function ready(string $id, StaffMember $me): void
    {
        $this->alone(function () use ($id, $me): void {
            $bay = ArrivalBay::query()->whereNull('off_at')->findOrFail($id);
            Arrival::query()->where(['state' => 'on', 'bay_id' => $bay->id])->exists() && throw new Refusal('Somebody is in this bay.');
            $bay->update(['dirty_since' => null, 'ready_by' => $me->id, 'ready_at' => now()]);
        });
    }

    public function addBay(string $name, bool $many, StaffMember $me): void
    {
        $this->alone(function () use ($name, $many, $me): void {
            $all = ArrivalBay::query()->whereNull('off_at');
            $all->clone()->count() >= $this->rules->number('mostBays') && throw new Refusal("At most {$this->rules->number('mostBays')} bays.");
            $all->clone()->whereRaw('lower(name) = lower(?)', [$name])->exists() && throw ValidationException::withMessages(['name' => 'There is a bay with this name.']);
            ArrivalBay::create(['name' => $name, 'many' => $many, 'place' => (int) ArrivalBay::query()->max('place') + 1, 'made_by' => $me->id]);
            $this->log->centre($me, 'hour.bay', ['what' => $name]);
        });
    }

    public function dropBay(string $id, StaffMember $me): void
    {
        $this->alone(function () use ($id, $me): void {
            $bay = ArrivalBay::query()->whereNull('off_at')->findOrFail($id);
            Arrival::query()->where(['state' => 'on', 'bay_id' => $bay->id])->exists() && throw new Refusal('Somebody is in this bay. Move the patient first.');
            $bay->update(['off_at' => now()]);
            $this->log->centre($me, 'hour.bay_off', ['what' => $bay->name]);
        });
    }

    /** Whoever has left, or goes to another bay, leaves one that somebody has to look at. */
    private function leave(Arrival $a): void
    {
        $a->bay_id === null || ArrivalBay::query()->whereKey($a->bay_id)->where('many', false)->whereNull('dirty_since')->update(['dirty_since' => now()]);
    }

    private function here(string $id): Arrival
    {
        $a = Arrival::query()->lockForUpdate()->findOrFail($id);

        return $a->state === 'on' ? $a : throw new Refusal('This patient is not here any more.');
    }

    /**
     * The same lock as the first hour: a patient who leaves and one who comes into the bay never meet.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function alone(Closure $work): mixed
    {
        return DB::transaction(function () use ($work): mixed {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["arrivals:{$this->context->requireCentreId()}"]);

            return $work();
        });
    }
}
