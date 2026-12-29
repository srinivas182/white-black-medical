<?php

declare(strict_types=1);

namespace App\Sharing;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\CentreDoor;
use App\Centres\CentreHome;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Notes\PatientStory;
use App\Passport\Paper;
use App\Passport\Papers;
use App\Passport\Passport;
use App\Patients\Patient;
use App\Wards\WardDoor;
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
    public function __construct(private CentreDoor $door, private SharedDoor $shared, private Passport $passport, private Papers $papers, private CentreHome $home, private PatientStory $story) {}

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
            'id' => $share->id, 'shows' => $share->shows, 'by' => $share->opened_by, 'until' => $this->until($share), ...$this->passport->shared($share->person, $share->shows, $share->hides),
        ]];
    }

    /**
     * The page of the doctor: the own story, and the shared passport next to it, only while it is open.
     *
     * @return array<string, mixed>|Response|null
     */
    public function story(Request $request, ?string $centreId, string $patientId): array|Response|null
    {
        $found = $this->enter($request, $centreId, $patientId, fn (Centre $centre, StaffMember $me, Patient $patient): array => [
            'frame' => $frame = $this->home->frame($centre, $me), 'here' => $centre->id, ...$this->story->page($patient, $centre, $frame['centre']['name'], $me),
        ], Ability::ReadNotes);

        if (! is_array($found)) {
            return $found;
        }

        [$share, $page] = $found;
        /** @var list<array{at: string}> $entries */
        $entries = $page['entries'];
        // What this centre wrote stands there already.
        $shared = null;

        if ($share !== null) {
            $other = $this->passport->shared($share->person, $share->shows, [...$share->hides, $page['here']]);
            array_push($entries, ...$other['entries']);
            $shared = ['shows' => $share->shows, 'until' => $this->until($share), 'medicines' => $other['medicines'], 'allergies' => $other['allergies']];
        }

        usort($entries, fn (array $a, array $b): int => strcmp($b['at'], $a['at']));

        return [
            ...array_diff_key($page, ['here' => 0]), 'entries' => array_slice($entries, 0, PatientStory::MOST), 'more' => count($entries) > PatientStory::MOST,
            'shared' => $shared,
        ];
    }

    private function until(Share $share): ?string
    {
        return $share->ends_at?->copy()->setTimezone(Country::zone())->format('j M, H:i');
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
    private function enter(Request $request, ?string $centreId, string $patientId, callable $facts, Ability $needs = Ability::OpenPassports): array|Response|null
    {
        $found = null;
        $response = $this->door->enter($request, $centreId, false, function (Request $request) use ($patientId, $facts, $needs, &$found): Response {
            [$centre, $me] = [$request->attributes->get(Centre::class), $request->attributes->get(StaffMember::class)];

            if (! $centre instanceof Centre || ! $me instanceof StaffMember) {
                throw new RuntimeException('No centre is open.');
            }

            $me->may($needs) || abort(403);
            $patient = Patient::query()->findOrFail($patientId);
            // This address enters the centre by itself, so the door of the ward stands here too.
            $stop = app(WardDoor::class)->stop($request, $centre, $me, 'patient', $patient->id);

            if ($stop !== null) {
                return $stop;
            }

            $share = $this->shared->current($patient, $centre);
            $share === null || $this->shared->looked($share, $patient, $me);
            $found = [$share, $facts($centre, $me, $patient, $share)];

            return new Response('', 204);
        });

        return $response === null || $response->getStatusCode() !== 204 ? $response : $found;
    }
}
