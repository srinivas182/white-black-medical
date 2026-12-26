<?php

declare(strict_types=1);

namespace App\Lab;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use Illuminate\Validation\ValidationException;

/** Which laboratories a centre works with, and what their handbook says about each test. */
final readonly class LabSetup
{
    public function __construct(private ActivityLog $log) {}

    public function place(?LabPlace $old, string $name, bool $own, string $phone, bool $active, StaffMember $me): LabPlace
    {
        LabPlace::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($old !== null, fn ($q) => $q->whereKeyNot($old?->id))->exists() && throw ValidationException::withMessages(['name' => 'This laboratory is on the list already.']);
        $old !== null && $old->own !== $own && LabSample::query()->where('lab_id', $old->id)->exists() && throw new Refusal('There are samples of this laboratory already. Add a new one instead.');
        $place = $old ?? new LabPlace;
        $place->fill(['name' => $name, 'own' => $own, 'phone' => $phone, 'active' => $active])->save();
        $this->log->centre($me, 'lab.setup', ['what' => $name]);

        return $place;
    }

    /** @param  array{lab_id: string, name: string, tube: string, keep: string, hours: ?int, prepare: string, alone: bool, active: bool}  $said */
    public function test(?LabTest $old, array $said, Country $country, StaffMember $me): LabTest
    {
        LabPlace::query()->findOrFail($said['lab_id']);
        LabTest::query()->where('lab_id', $said['lab_id'])->whereRaw('lower(name) = ?', [mb_strtolower($said['name'])])->when($old !== null, fn ($q) => $q->whereKeyNot($old?->id))->exists() && throw ValidationException::withMessages(['name' => 'This laboratory has a test with this name already.']);
        $test = $old ?? new LabTest;
        // Orders keep what was true when somebody ordered.
        $test->fill([...$said, 'copied_by' => $me->id, 'copied_on' => $country->today()->toDateString()])->save();
        $this->log->centre($me, 'lab.setup', ['what' => $said['name']]);

        return $test;
    }
}
