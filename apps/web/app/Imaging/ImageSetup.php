<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Machines, kinds of pictures, and the yes of a registered person to the questions. */
final readonly class ImageSetup
{
    /** Who may work with a beam or a magnet, and who answers for the questions. */
    public const array REGISTERED = ['radiographer-or-sonographer', 'radiologist'];

    public function __construct(private ImageRules $rules, private ActivityLog $log) {}

    /** @param  array{name: string, kind: string, place: string, dap_unit: string, from: string, until: string, licence: string, licence_until: ?string, active: bool}  $said */
    public function machine(?ImageMachine $old, array $said, StaffMember $me): ImageMachine
    {
        ImageMachine::query()->whereRaw('lower(name) = ?', [mb_strtolower($said['name'])])->when($old !== null, fn ($q) => $q->whereKeyNot($old?->id))->exists() && throw ValidationException::withMessages(['name' => 'A machine with this name is on the list already.']);
        $said['from'] < $said['until'] || throw ValidationException::withMessages(['until' => 'It has to end later than it begins.']);
        $used = $old !== null && ImageOrder::query()->where('machine_id', $old->id)->exists();
        $used && $old->kind !== $said['kind'] && throw new Refusal('Pictures were made with it already. Add a new machine instead.');
        // Old numbers were counted with the old unit. They are kept in one unit, so this is only for new ones.
        $machine = $old ?? new ImageMachine;
        $machine->fill($said)->save();
        $this->log->centre($me, 'imaging.setup', ['what' => $said['name']]);

        return $machine;
    }

    /** @param  array{name: string, kind: string, minutes: int, prepare: string, sided: bool, womb: bool, asks: list<string>, level: ?float, level_from: string, active: bool}  $said */
    public function exam(?ImageExam $old, array $said, StaffMember $me): ImageExam
    {
        ImageExam::query()->where('kind', $said['kind'])->whereRaw('lower(name) = ?', [mb_strtolower($said['name'])])->when($old !== null, fn ($q) => $q->whereKeyNot($old?->id))->exists() && throw ValidationException::withMessages(['name' => 'This picture is on the list already.']);
        $old !== null && $old->kind !== $said['kind'] && ImageOrder::query()->where('exam_id', $old->id)->exists() && throw new Refusal('It was ordered already. Add a new one instead.');
        $said['level'] !== null && $this->rules->kinds[$said['kind']]['main'] === null && throw ValidationException::withMessages(['level' => 'This machine has no dose.']);
        $said['level'] !== null && mb_strlen($said['level_from']) < 3 && throw ValidationException::withMessages(['level_from' => 'Write who says so: the paper, the year, or your medical physicist.']);
        $exam = $old ?? new ImageExam;
        $exam->fill([...$said, 'written_by' => $me->id])->save();
        $this->log->centre($me, 'imaging.setup', ['what' => $said['name']]);

        return $exam;
    }

    /** Changes with every word of our questions, and with every question of the centre. Then somebody has to read them again. */
    public function mark(): string
    {
        $own = ImageExam::query()->where('active', true)->orderBy('id')->get()->filter(fn (ImageExam $e): bool => $e->asks !== [])->map(fn (ImageExam $e): array => [$e->id, $e->asks])->values()->all();

        return hash('sha256', json_encode([$this->rules->version, $this->rules->questions, $this->rules->pregnantFrom, $this->rules->pregnantTo, $own], JSON_THROW_ON_ERROR));
    }

    public function accepted(): ?ImageAccept
    {
        return ImageAccept::query()->where('mark', $this->mark())->latest()->first();
    }

    public function accept(string $mark, string $registration, StaffMember $me): void
    {
        array_intersect($me->roles, self::REGISTERED) === [] && throw new Refusal('Only a radiographer or a radiologist can say yes to these questions.');

        DB::transaction(function () use ($mark, $registration, $me): void {
            hash_equals($this->mark(), $mark) || throw new Refusal('The questions have changed while you were reading. Read them again.');
            $this->accepted() === null && ImageAccept::create(['mark' => $mark, 'accepted_by' => $me->id, 'registration' => $registration]);
            $this->log->centre($me, 'imaging.accepted');
        });
    }

    public static function mayUse(StaffMember $me, string $kind): bool
    {
        // The code of practice names who may work with X-rays. The magnet we treat the same. Ultrasound is for doctors and midwives too.
        return $me->may(Ability::TakeImages) && ($kind === 'sono' || array_intersect($me->roles, self::REGISTERED) !== []);
    }
}
