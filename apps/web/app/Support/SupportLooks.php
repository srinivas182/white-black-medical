<?php

declare(strict_types=1);

namespace App\Support;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\HqMember;
use App\Messages\Messenger;
use App\Refusal;
use App\Tenancy\CentreContext;

/** HQ sees nothing inside a centre, except what the centre opens itself: chosen parts, for some hours, only for reading. */
final readonly class SupportLooks
{
    public function __construct(private CentreContext $context, private ActivityLog $log, private Messenger $messenger, private Inside $inside) {}

    /** @param  list<string>  $areas */
    public function ask(HelpRequest $request, array $areas, int $hours, string $why, HqMember $by): void
    {
        $centre = Centre::query()->findOrFail($request->for_centre_id ?? throw new Refusal('Only a centre can be opened.'));

        if (SupportLook::query()->where('for_centre_id', $centre->id)->where(fn ($q) => $q->where('state', 'asked')->orWhere(fn ($o) => $o->where('state', 'open')->where('ends_at', '>', now())))->lockForUpdate()->exists()) {
            throw new Refusal('This centre has a question like this already, or is open now.');
        }

        SupportLook::create(['for_centre_id' => $centre->id, 'request_id' => $request->id, 'hq_member_id' => $by->id, 'hq_name' => $by->name, 'areas' => $areas, 'why' => $why, 'hours' => $hours]);
        $this->log->hq($by, 'look.asked', ['centre' => $centre->name, 'what' => $this->words($areas)]);
        $phones = $this->context->run($centre->id, function () use ($by, $areas): array {
            $this->log->centre(null, 'support.asked', ['what' => $this->words($areas)], "{$by->name}, HQ");

            return StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::LetHqIn))->pluck('phone')->all();
        });

        foreach ($phones as $phone) {
            $this->messenger->fromHq('support_asks', ['centre' => $centre->name, 'link' => route('centre.help')], $phone, "help:{$request->id}");
        }
    }

    /** @param  list<string>  $areas  The centre can open less than was asked */
    public function answer(SupportLook $look, bool $yes, array $areas, StaffMember $by): void
    {
        $look = SupportLook::query()->lockForUpdate()->findOrFail($look->id);

        if ($look->state !== 'asked') {
            throw new Refusal('Somebody else has answered already.');
        }

        $areas = array_values(array_intersect($look->areas, $areas));

        if ($yes && $areas === []) {
            throw new Refusal('Choose at least one part, or say no.');
        }

        $look->update($yes ? ['state' => 'open', 'areas' => $areas, 'answered_by' => $by->name, 'ends_at' => now()->addHours($look->hours)] : ['state' => 'refused', 'answered_by' => $by->name]);
        $this->log->centre($by, $yes ? 'support.opened' : 'support.refused', $yes ? ['person' => $look->hq_name, 'what' => $this->words($areas), 'hours' => (string) $look->hours] : ['person' => $look->hq_name]);
    }

    public function stop(SupportLook $look, StaffMember $by): void
    {
        $look = SupportLook::query()->lockForUpdate()->findOrFail($look->id);

        if ($look->isOpen()) {
            $look->update(['state' => 'ended', 'ends_at' => now()]);
            $this->log->centre($by, 'support.stopped', ['person' => $look->hq_name]);
        }
    }

    /** HQ is finished earlier. */
    public function leave(SupportLook $look, HqMember $by): void
    {
        $look = $this->mine($look, $by);
        $look->update(['state' => 'ended', 'ends_at' => now()]);
        $this->context->run($look->for_centre_id, fn () => $this->log->centre(null, 'support.left', [], "{$by->name}, HQ"));
    }

    /**
     * Each look is a line in the log of the centre.
     *
     * @return array<string, mixed>
     */
    public function see(SupportLook $look, string $area, HqMember $by): array
    {
        $look = $this->mine($look, $by);
        in_array($area, $look->areas, true) || abort(403);
        $centre = Centre::query()->findOrFail($look->for_centre_id);
        $this->log->hq($by, 'look.opened', ['centre' => $centre->name, 'what' => SupportLook::AREAS[$area]]);

        return $this->context->run($centre->id, function () use ($centre, $area, $by): array {
            $this->log->centre(null, 'support.looked', ['what' => SupportLook::AREAS[$area]], "{$by->name}, HQ");

            return $this->inside->see($area, $centre);
        });
    }

    /** What the frame of every page of the centre shows. */
    public static function current(string $centreId): ?SupportLook
    {
        return SupportLook::query()->where('for_centre_id', $centreId)->where(fn ($q) => $q->where('state', 'asked')->orWhere(fn ($o) => $o->where('state', 'open')->where('ends_at', '>', now())))->latest()->first();
    }

    /** Only the person who asked, not the whole of HQ. */
    private function mine(SupportLook $look, HqMember $by): SupportLook
    {
        $look = $look->refresh();
        $look->hq_member_id === $by->id || abort(404);

        return $look->isOpen() ? $look : throw new Refusal('The time is over, or the centre has stopped it.');
    }

    /** @param  list<string>  $areas */
    private function words(array $areas): string
    {
        return implode(', ', array_map(fn (string $a): string => SupportLook::AREAS[$a], $areas));
    }
}
