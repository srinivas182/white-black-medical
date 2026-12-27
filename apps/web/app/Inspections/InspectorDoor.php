<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Look\Looks;
use App\Refusal;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The page of one inspector. No account: a link, and a code that came another way. Look, ask, and write findings. Each look is written down. */
final readonly class InspectorDoor
{
    public function __construct(private CentreContext $context, private InspectionRules $rules, private InspectionDesk $desk) {}

    /** The link leaves the address at once. It opens nothing yet. */
    public function enter(Request $request, string $token): void
    {
        $request->session()->forget(['inspector', 'inspector_at']);
        $found = DB::table('inspection_links')->where('fingerprint', InspectionDesk::linkPrint($token))->where('ends_at', '>', now())->first();
        $found === null || $request->session()->put('inspector_at', ['centre' => (string) $found->for_centre_id, 'id' => (string) $found->inspection_id, 'print' => InspectionDesk::linkPrint($token)]);
    }

    public function open(Request $request, string $code): void
    {
        $at = $request->session()->get('inspector_at');
        $fits = ! is_array($at) ? null : $this->within($at, function (Inspection $i) use ($code): array {
            return [DB::transaction(function () use ($i, $code): bool {
                $i = Inspection::query()->lockForUpdate()->findOrFail($i->id);

                if ($i->stopped_at !== null) {
                    return false;
                }

                $fits = hash_equals((string) $i->code_print, InspectionDesk::codePrint($code));
                $tries = $fits ? 0 : $i->tries + 1;
                $i->update(['tries' => $tries, ...($tries >= $this->rules->number('tries') ? ['stopped_at' => now(), 'stopped_why' => 'codes'] : [])]);
                InspectionLook::create(['inspection_id' => $i->id, 'what' => $fits ? 'opened' : 'wrong']);

                return $fits;
            })];
        });
        ($fits[0] ?? false) || throw new Refusal('The code does not fit to this link, or the page is not open now. After 5 wrong codes it closes. Then ask the centre.');
        $request->session()->regenerate();
        $request->session()->put('inspector', [...$at, 'until' => now()->addMinutes($this->rules->number('openMinutes'))->getTimestamp()]);
    }

    /** @return ?array<string, mixed> Null: nothing is open */
    public function page(Request $request): ?array
    {
        return $this->inside($request, fn (Inspection $i, Centre $centre): array => app(InspectionReport::class)->outside($i, $centre));
    }

    /** @return ?array<string, mixed> */
    public function sheet(Request $request, string $subject): ?array
    {
        return $this->inside($request, function (Inspection $i, Centre $centre) use ($subject): array {
            in_array($subject, $i->subjects, true) || abort(404);
            InspectionLook::create(['inspection_id' => $i->id, 'what' => $subject]);

            return [...app(InspectionRecords::class)->sheet($subject, $i, $centre), 'from' => $i->records_from, 'until' => $i->records_until, 'centre' => app(Looks::class)->of($centre)->name(), 'look' => app(Looks::class)->of($centre)->front()];
        });
    }

    /** @return ?array<string, mixed> */
    public function file(Request $request, string $id): ?array
    {
        return $this->inside($request, function (Inspection $i, Centre $centre) use ($id): array {
            $f = InspectionFile::query()->where(['inspection_id' => $i->id, 'state' => 'ready'])->findOrFail($id);
            InspectionLook::create(['inspection_id' => $i->id, 'file_id' => $f->id, 'what' => 'file']);
            app(ActivityLog::class)->centre(null, 'inspection.read', ['number' => (string) $i->number], actor: "Inspector: {$i->about['name']}", patientId: $f->patient_id);

            return ['number' => $f->number, 'why' => $f->why, 'body' => $f->body, 'centre' => app(Looks::class)->of($centre)->name(), 'look' => app(Looks::class)->of($centre)->front()];
        });
    }

    public function ask(Request $request, string $words, string $key): void
    {
        $this->must($this->inside($request, fn (Inspection $i): array => DB::transaction(function () use ($i, $words, $key): array {
            Inspection::query()->lockForUpdate()->findOrFail($i->id);

            if (InspectionAsk::query()->where('key', $key)->exists()) {
                return [];
            }

            InspectionAsk::query()->where('inspection_id', $i->id)->whereNull('answered_at')->count() >= $this->rules->number('asksMost') && throw new Refusal('Five questions wait already. Please talk to the centre.');
            InspectionAsk::create(['inspection_id' => $i->id, 'key' => $key, 'words' => $words]);

            return [];
        })));
    }

    /** @param  array{subject: string, weight: string, words: string, due: string, key: string}  $said */
    public function find(Request $request, array $said): void
    {
        $this->must($this->inside($request, fn (Inspection $i, Centre $centre): array => [app(FindingDesk::class)->add($i->id, [...$said, 'for' => null], $centre, null)->id]));
    }

    public function judge(Request $request, string $finding, bool $fine, string $words): void
    {
        $this->must($this->inside($request, function (Inspection $i) use ($finding, $fine, $words): array {
            $f = InspectionFinding::query()->where('inspection_id', $i->id)->findOrFail($finding);

            return [app(FindingDesk::class)->judge($f->id, $fine, $words, null)];
        }));
    }

    /** @param  ?array<array-key, mixed>  $done */
    private function must(?array $done): void
    {
        $done ?? throw new Refusal('The page is closed now. Type the code again, or call the centre.');
    }

    /**
     * @param  Closure(Inspection, Centre): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function inside(Request $request, Closure $work): ?array
    {
        $open = $request->session()->get('inspector');

        return ! is_array($open) || $open['until'] < now()->getTimestamp() ? null : $this->within($open, $work);
    }

    /**
     * @param  array<string, mixed>  $at
     * @param  Closure(Inspection, Centre): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function within(array $at, Closure $work): ?array
    {
        // A new link has taken the place of this one.
        $centre = ! DB::table('inspection_links')->where('fingerprint', (string) $at['print'])->where('ends_at', '>', now())->exists() ? null : Centre::query()->where('status', 'active')->find((string) $at['centre']);

        return $centre === null ? null : $this->context->run($centre->id, function () use ($at, $centre, $work): ?array {
            $today = $this->desk->today($centre);
            $i = Inspection::query()->where('state', 'open')->whereNull('stopped_at')->whereNotNull('code_print')->where('from', '<=', $today)->where('until', '>=', $today)->find((string) $at['id']);

            return $i === null || ! $this->desk->on($centre) ? null : $work($i, $centre);
        });
    }
}
