<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Country\Country;
use App\Look\Looks;
use App\Refusal;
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

            return ['file' => array_diff_key($file, ['number' => 0, 'id' => 0]), 'look' => app(Looks::class)->of($centre)->front()];
        });
    }

    /** @param  array{item: int, amount: int, pharmacy: string, pharmacist: string, registration: string, note: string, key: string}  $data */
    public function give(Request $request, array $data): void
    {
        $done = $this->inside($request, fn (Prescription $script, Centre $centre): array => DB::transaction(function () use ($script, $centre, $data): array {
            // Two pharmacies at the same moment: the second one waits here and then reads what is left.
            $script = Prescription::query()->with(['patient', 'given'])->lockForUpdate()->findOrFail($script->id);

            if (Dispensing::query()->where('key', $data['key'])->exists()) {
                return [];
            }

            $today = Country::of($centre->country)->today()->toDateString();
            $item = $script->read()['items'][$data['item']] ?? abort(404);
            $left = ScriptReport::left($item, $script->given->where('item', $data['item']));

            match (true) {
                $script->stopped_at !== null => throw new Refusal('The doctor has stopped this prescription. Give nothing.'),
                $script->given->isEmpty() && $today > $script->present_until => throw new Refusal('It is older than 30 days and was never used. The law does not allow it any more.'),
                $today > $item['until'] => throw new Refusal('This medicine may not be given any more. The patient needs a new prescription.'),
                $left === 0 => throw new Refusal('All of this medicine has been given already.'),
                $data['amount'] > min($left, $item['quantity']) => throw new Refusal('That is more than the doctor allows at one time: '.min($left, $item['quantity'])." {$item['unit']}."),
                default => null,
            };
            Dispensing::create(['prescription_id' => $script->id, 'item' => $data['item'], 'key' => $data['key'], 'details' => ['amount' => (string) $data['amount'], 'pharmacy' => $data['pharmacy'], 'pharmacist' => $data['pharmacist'], 'registration' => $data['registration'], 'note' => $data['note']]]);
            app(ActivityLog::class)->centre(null, 'script.given', ['number' => (string) $script->number], actor: "Pharmacy: {$data['pharmacy']}", patientId: $script->patient_id);
            // The patient hears of it. A stolen code does not stay a secret.
            app(ScriptDesk::class)->tell($script->patient, 'script_given', ['centre' => app(Looks::class)->of($centre)->name(), 'number' => (string) $script->number]);

            return [];
        }));
        $done ?? throw new Refusal('The page was open for too long. Type the code again.');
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
