<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Look\Looks;
use App\Refusal;
use App\Repeats\Parcel;
use App\Repeats\ParcelDesk;
use App\Repeats\RepeatReport;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A pharmacy without an account opens one prescription with the code and the birth date, for half an hour.
 * It never sees the file, another prescription, or that the centre has other patients.
 */
final readonly class PharmacyDoor
{
    private const int TRIES = 5;

    public function __construct(private CentreContext $context, private ScriptRules $rules) {}

    public function open(Request $request, string $code, string $born): void
    {
        $wrong = new Refusal('Code and birth date do not fit together. Check both on the paper or phone.');
        $limit = 'rx:'.ScriptCode::fingerprint($code);

        // Also for codes that do not exist, so the answer tells nothing.
        if (RateLimiter::tooManyAttempts($limit, self::TRIES)) {
            throw new Refusal('Too many tries with this code. Wait one hour, or call the doctor.');
        }

        RateLimiter::hit($limit, 3600);
        $found = ScriptCode::find($code) ?? throw $wrong;
        $fits = $this->within($found['centre'], $found['script'], fn (Prescription $script): array => [hash_equals($script->read()['patient']['birthDate'], $born)]);
        ($fits[0] ?? false) || throw $wrong;
        RateLimiter::clear($limit);
        $request->session()->put('rx', [...$found, 'until' => now()->addMinutes($this->rules->number('openMinutes'))->getTimestamp()]);
    }

    /** @return ?array<string, mixed> Null: nothing is open */
    public function page(Request $request): ?array
    {
        return $this->inside($request, function (Prescription $script, Centre $centre): array {
            $file = app(ScriptReport::class)->file($script, $centre);

            return ['file' => array_diff_key($file, ['number' => 0, 'id' => 0]), 'look' => app(Looks::class)->of($centre)->front(), 'next' => app(RepeatReport::class)->pharmacy($script, $centre)];
        });
    }

    /** @param  array{item: int, amount: int, pharmacy: string, pharmacist: string, registration: string, note: string, key: string}  $data */
    public function give(Request $request, array $data): void
    {
        $done = $this->inside($request, fn (Prescription $script, Centre $centre): array => DB::transaction(function () use ($script, $centre, $data): array {
            if (Dispensing::query()->where('key', $data['key'])->exists()) {
                return [];
            }

            app(Giving::class)->give($script->id, $data['item'], $data['amount'], ['pharmacy' => $data['pharmacy'], 'pharmacist' => $data['pharmacist'], 'registration' => $data['registration'], 'note' => $data['note']], $data['key'], $centre);

            return [];
        }));
        $done ?? throw new Refusal('The page was open for too long. Type the code again.');
    }

    /**
     * @param  array<int, int>  $amounts
     * @param  array{pharmacy: string, pharmacist: string, registration: string, phone: string, note: string}  $who
     */
    public function ready(Request $request, array $amounts, array $who, bool $cold, string $key): void
    {
        $this->must($request, fn (Prescription $script, Centre $centre) => app(ParcelDesk::class)->ready($script->id, $amounts, $who, $cold, $key, $centre));
    }

    /** @param  array{name: string, kind: string}  $bringer */
    public function send(Request $request, array $bringer, bool $coldBox): void
    {
        $this->must($request, fn (Prescription $script, Centre $centre) => app(ParcelDesk::class)->send($this->parcel($script)->id, $bringer, $coldBox, $centre));
    }

    public function hand(Request $request, bool $named, string $code, string $noCode, string $by): void
    {
        // Two steps: a wrong try has to stay written.
        $words = '';
        $noCode === '' && $this->must($request, function (Prescription $script) use ($code, &$words): void {
            $parcel = $this->parcel($script);
            $parcel->state === 'ready' || throw new Refusal('This is on the way. Whoever brings it types the code at the door.');
            app(ParcelDesk::class)->isRight($parcel->id, $code) || $words = app(ParcelDesk::class)->wrongWords($parcel->id);
        });
        $words === '' || throw new Refusal($words);
        $this->must($request, fn (Prescription $script, Centre $centre) => app(ParcelDesk::class)->hand($this->parcel($script)->id, $named, $noCode, $by, $centre));
    }

    public function back(Request $request, string $why, string $by): void
    {
        $this->must($request, fn (Prescription $script) => app(ParcelDesk::class)->back($this->parcel($script)->id, $why, $by));
    }

    public function receiver(Request $request, string $name, string $by): void
    {
        $this->must($request, fn (Prescription $script) => app(ParcelDesk::class)->receiver($this->parcel($script)->id, $name, $by));
    }

    private function parcel(Prescription $script): Parcel
    {
        return Parcel::query()->where('prescription_id', $script->id)->whereIn('state', Parcel::OPEN)->first() ?? throw new Refusal('Nothing is ready for this prescription any more.');
    }

    /** @param  Closure(Prescription, Centre): mixed  $work */
    private function must(Request $request, Closure $work): void
    {
        $this->inside($request, function (Prescription $script, Centre $centre) use ($work): array {
            $work($script, $centre);

            return [];
        }) ?? throw new Refusal('The page was open for too long. Type the code again.');
    }

    /** @param  array{words: string, pharmacy: string, pharmacist: string, phone: string, key: string}  $data */
    public function ask(Request $request, array $data): void
    {
        $done = $this->inside($request, function (Prescription $script) use ($data): array {
            if (ScriptQuestion::query()->where('key', $data['key'])->exists()) {
                return [];
            }

            ScriptQuestion::query()->where('prescription_id', $script->id)->whereNull('answered_at')->count() >= 3 && throw new Refusal('Three questions wait already. Please call the doctor.');
            ScriptQuestion::create(['prescription_id' => $script->id, 'key' => $data['key'], 'details' => ['words' => $data['words'], 'pharmacy' => $data['pharmacy'], 'pharmacist' => $data['pharmacist'], 'phone' => $data['phone']]]);
            app(ActivityLog::class)->centre(null, 'script.asked', ['number' => (string) $script->number], actor: "Pharmacy: {$data['pharmacy']}", patientId: $script->patient_id);

            return [];
        });
        $done ?? throw new Refusal('The page was open for too long. Type the code again.');
    }

    /**
     * @param  Closure(Prescription, Centre): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function inside(Request $request, Closure $work): ?array
    {
        $door = $request->session()->get('rx');

        return ! is_array($door) || $door['until'] < now()->getTimestamp() ? null : $this->within((string) $door['centre'], (string) $door['script'], $work);
    }

    /**
     * @param  Closure(Prescription, Centre): array<array-key, mixed>  $work
     * @return ?array<array-key, mixed>
     */
    private function within(string $centreId, string $scriptId, Closure $work): ?array
    {
        $centre = Centre::query()->where('status', 'active')->find($centreId);

        return $centre === null ? null : $this->context->run($centre->id, function () use ($scriptId, $centre, $work): ?array {
            $script = Prescription::query()->with(['patient', 'person', 'given'])->find($scriptId);

            return $script === null ? null : $work($script, $centre);
        });
    }
}
