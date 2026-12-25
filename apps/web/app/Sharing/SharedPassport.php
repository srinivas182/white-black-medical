<?php

declare(strict_types=1);

namespace App\Sharing;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\CentreDoor;
use App\Centres\CentreHome;
use App\Centres\StaffMember;
use App\Passport\Paper;
use App\Passport\Papers;
use App\Passport\Passport;
use App\Patients\Patient;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads the passport for a centre that has a yes.
 *
 * Two steps, and never at the same time: first inside the centre (may this person look, write it down), then outside,
 * where the story is put together centre by centre. So this centre never gets near the tables of another one.
 */
final readonly class SharedPassport
{
    public function __construct(private CentreDoor $door, private SharedDoor $shared, private Passport $passport, private Papers $papers, private CentreHome $home) {}

    /** @return array<string, mixed>|Response|null Null: no access to this centre. */
    public function page(Request $request, ?string $centreId, string $patientId): array|Response|null
    {
        $found = $this->enter($request, $centreId, $patientId, fn (Centre $centre, StaffMember $me, Patient $patient, ?Share $share): array => [
            'frame' => $this->home->frame($centre, $me), 'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'birthDate' => $patient->birth_date, 'unchecked' => $patient->unchecked],
            'mayAsk' => $this->shared->mayAsk($patient), 'asked' => $this->shared->asked($patient, $centre),
        ]);

        if (! is_array($found)) {
            return $found;
        }

        [$share, $facts] = $found;

        return [...$facts, 'share' => $share === null ? null : [
            'id' => $share->id, 'shows' => $share->shows, 'by' => $share->opened_by, 'until' => $share->ends_at?->copy()->setTimezone('Africa/Johannesburg')->format('j M, H:i'), ...$this->passport->shared($share->person, $share->shows, $share->hides),
        ]];
    }

    /** @return string|Response|null The JPG */
    public function paper(Request $request, ?string $centreId, string $patientId, string $paperId): string|Response|null
    {
        $found = $this->enter($request, $centreId, $patientId, fn (): array => []);

        if (! is_array($found)) {
            return $found;
        }

        [$share] = $found;
        $share !== null && in_array('papers', $share->shows, true) || abort(404);

        return $this->papers->read(Paper::query()->where('person_id', $share->person_id)->findOrFail($paperId));
    }

    /**
     * @param  callable(Centre, StaffMember, Patient, ?Share): array<string, mixed>  $facts
     * @return array{?Share, array<string, mixed>}|Response|null
     */
    private function enter(Request $request, ?string $centreId, string $patientId, callable $facts): array|Response|null
    {
        $found = null;
        $response = $this->door->enter($request, $centreId, false, function (Request $request) use ($patientId, $facts, &$found): Response {
            [$centre, $me] = [$request->attributes->get(Centre::class), $request->attributes->get(StaffMember::class)];

            if (! $centre instanceof Centre || ! $me instanceof StaffMember) {
                throw new RuntimeException('No centre is open.');
            }

            $me->may(Ability::GiveCare) || abort(403);
            $patient = Patient::query()->findOrFail($patientId);
            $share = $this->shared->current($patient, $centre);
            $share === null || $this->shared->looked($share, $patient, $me);
            $found = [$share, $facts($centre, $me, $patient, $share)];

            return new Response('', 204);
        });

        return $response === null || $response->getStatusCode() !== 204 ? $response : $found;
    }
}
