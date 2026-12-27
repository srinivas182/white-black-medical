<?php

declare(strict_types=1);

namespace App\Proof;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Claims\Claim;
use App\Country\Country;
use App\Look\Looks;
use App\Refusal;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The page of a medical aid. No account: the link says which claim, and a code that came another way opens it.
 * Look only. Each click asks again if the door is still open, and each paper that is opened is written down.
 */
final readonly class SchemeDoor
{
    public function __construct(private CentreContext $context, private ProofRules $rules, private ProofDesk $desk) {}

    /** The link leaves the address at once. It opens nothing yet. */
    public function enter(Request $request, string $token): void
    {
        $request->session()->forget(['scheme', 'scheme_at']);
        $found = DB::table('claim_door_links')->where('fingerprint', DoorDesk::linkPrint($token))->where('ends_at', '>', now())->first();
        $found === null || $request->session()->put('scheme_at', ['centre' => (string) $found->for_centre_id, 'door' => (string) $found->door_id]);
    }

    public function open(Request $request, string $code): void
    {
        $at = $request->session()->get('scheme_at');
        $wrong = new Refusal('The code does not fit to this link. After 5 wrong codes the page closes.');
        $fits = ! is_array($at) ? null : $this->within($at, function (ClaimDoor $door) use ($code): array {
            $fits = DB::transaction(function () use ($door, $code): bool {
                $door = ClaimDoor::query()->lockForUpdate()->findOrFail($door->id);

                if ($door->stopped_at !== null) {
                    return false;
                }

                $fits = hash_equals($door->code_print, DoorDesk::codePrint($code));
                $tries = $fits ? 0 : $door->tries + 1;
                $door->update(['tries' => $tries, ...($tries >= $this->rules->number('tries') ? ['stopped_at' => now(), 'stopped_why' => 'codes'] : [])]);
                ClaimLook::create(['door_id' => $door->id, 'what' => $fits ? 'opened' : 'wrong']);

                return $fits;
            });

            return [$fits];
        });
        ($fits[0] ?? false) || throw $wrong;
        // A new session number, so nobody goes on with an old one.
        $request->session()->regenerate();
        $request->session()->put('scheme', [...$at, 'until' => now()->addMinutes($this->rules->number('openMinutes'))->getTimestamp()]);
    }

    /** @return ?array<string, mixed> Null: nothing is open */
    public function page(Request $request): ?array
    {
        return $this->inside($request, function (ClaimDoor $door, Centre $centre): array {
            $claim = Claim::query()->with('bill')->findOrFail($door->claim_id);
            $d = $claim->bill->details;
            $zone = Country::of($centre->country)->timezone;

            return [
                'who' => $door->who, 'until' => $door->until->copy()->setTimezone($zone)->format('Y-m-d H:i'), 'centre' => app(Looks::class)->of($centre)->name(), 'look' => app(Looks::class)->of($centre)->front(),
                'claim' => ['bill' => $claim->bill->number, 'day' => $claim->day, 'patient' => $d['patient'], 'member' => $d['medicalAid']['member'] ?? '', 'dependant' => $d['medicalAid']['dependant'] ?? '', 'scheme' => $d['medicalAid']['scheme'] ?? '', 'cents' => $claim->bill->total_cents],
                'papers' => array_values(ClaimProof::query()->whereKey($door->papers)->where('state', 'ready')->orderBy('id')->get()->map(fn (ClaimProof $p): array => ['id' => $p->id, 'kind' => $p->kind])->all()), 'letter' => $door->appeal_id !== null,
                'questions' => array_values(ClaimQuestion::query()->where('door_id', $door->id)->oldest()->oldest('id')->get()->map(fn (ClaimQuestion $q): array => ['id' => $q->id, 'words' => $q->words, 'answer' => $q->answer, 'at' => $q->created_at->copy()->setTimezone($zone)->format('Y-m-d H:i')])->all()),
            ];
        });
    }

    /** @return ?array<string, mixed> */
    public function paper(Request $request, string $id): ?array
    {
        return $this->inside($request, function (ClaimDoor $door, Centre $centre) use ($id): array {
            in_array($id, $door->papers, true) || abort(404);
            $paper = ClaimProof::query()->where('state', 'ready')->findOrFail($id);
            ClaimLook::create(['door_id' => $door->id, 'what' => $paper->kind]);

            return app(ProofReport::class)->paper($paper, $centre);
        });
    }

    /** @return ?array<string, mixed> */
    public function letter(Request $request): ?array
    {
        return $this->inside($request, function (ClaimDoor $door, Centre $centre): array {
            $appeal = ClaimAppeal::query()->findOrFail($door->appeal_id ?? abort(404));
            ClaimLook::create(['door_id' => $door->id, 'what' => 'letter']);

            return app(ProofReport::class)->letter($appeal, $centre);
        });
    }

    public function ask(Request $request, string $words, string $key): void
    {
        $done = $this->inside($request, fn (ClaimDoor $door): array => DB::transaction(function () use ($door, $words, $key): array {
            ClaimDoor::query()->lockForUpdate()->findOrFail($door->id);

            if (ClaimQuestion::query()->where('key', $key)->exists()) {
                return [];
            }

            ClaimQuestion::query()->where('door_id', $door->id)->whereNull('answered_at')->count() >= $this->rules->number('questionsMost') && throw new Refusal('Three questions wait already. Please call the centre.');
            ClaimQuestion::create(['door_id' => $door->id, 'key' => $key, 'words' => $words]);
            $claim = $this->desk->claim($door->claim_id);
            app(ActivityLog::class)->centre(null, 'door.asked', ['number' => (string) $claim->bill->number], actor: "Medical aid: {$door->who['name']}", patientId: $claim->patient_id);

            return [];
        }));
        $done ?? throw new Refusal('The page is closed now. Type the code again, or call the centre.');
    }

    /**
     * @param  Closure(ClaimDoor, Centre): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function inside(Request $request, Closure $work): ?array
    {
        $open = $request->session()->get('scheme');

        return ! is_array($open) || $open['until'] < now()->getTimestamp() ? null : $this->within($open, $work);
    }

    /**
     * @param  array<string, mixed>  $at
     * @param  Closure(ClaimDoor, Centre): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function within(array $at, Closure $work): ?array
    {
        $centre = Centre::query()->where('status', 'active')->find((string) $at['centre']);

        return $centre === null ? null : $this->context->run($centre->id, function () use ($at, $centre, $work): ?array {
            $door = ClaimDoor::query()->whereNull('stopped_at')->where('until', '>', now())->find((string) $at['door']);

            return $door === null || ! $this->desk->on($centre) ? null : $work($door, $centre);
        });
    }
}
