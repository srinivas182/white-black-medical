<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Care\CareBook;
use App\Care\Measures;
use App\Care\VitalSigns;
use App\Country\Country;
use App\Patients\Patient;
use App\Wards\Stay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/** Values as they were typed. "taken_out" on a correction: the line was never true. */
final class VitalsRequest extends FormRequest
{
    /** Such a jump in weight is mostly a wrong key, or another patient. */
    private const float JUMP = 0.15;

    /** @var array<string, int|float|string> */
    private array $values = [];

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'uuid'], 'note' => ['nullable', 'string', 'max:500'], 'time' => ['nullable', 'date_format:H:i'], 'sure' => ['nullable', 'boolean'], 'taken_out' => ['nullable', 'boolean'],
            'why' => [$this->route('set') === null ? 'nullable' : 'required', 'string', 'min:3', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['note.*' => 'Use at most 500 letters.', 'time.*' => 'Type a time like 09:30.', 'why.*' => 'Say in a few words what was wrong.', 'key.*' => 'Load the page again.'];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $v): void {
            if ($this->route('set') !== null && $this->boolean('taken_out')) {
                return;
            }

            ['values' => $this->values, 'errors' => $errors] = app(Measures::class)->read($this->all());

            foreach ($errors as $key => $words) {
                $v->errors()->add($key, $words);
            }

            if ($this->filled('time') && ! $v->errors()->has('time') && $this->takenAt(Country::of(config()->string('platform.country')))->isFuture()) {
                $v->errors()->add('time', 'This time is still to come.');
            }

            $v->errors()->isEmpty() && ! $this->boolean('sure') && $this->askAboutWeight($v);
        }];
    }

    /** @return array<string, int|float|string> */
    public function values(): array
    {
        return $this->values;
    }

    public function takenAt(Country $country): Carbon
    {
        if (! $this->filled('time')) {
            return now();
        }

        $at = now($country->timezone)->setTimeFromTimeString($this->string('time')->toString());

        // On a ward at 00:10 "23:50" was yesterday.
        return ($this->route('stay') !== null && $at->isFuture() && $at->copy()->subDay()->gt(now()->subHours(12)) ? $at->subDay() : $at)->utc();
    }

    private function askAboutWeight(Validator $v): void
    {
        $new = $this->values['weight'] ?? null;
        $patient = $new === null ? null : Patient::query()->whereKey($this->route('patient') ?? Stay::query()->whereKey($this->route('stay'))->value('patient_id'))->first();

        if ($patient === null || Carbon::parse($patient->birth_date)->age < 18) {
            return;
        }

        $sets = VitalSigns::query()->whereIn('patient_id', CareBook::files($patient))->where('taken_at', '>', now()->subYear())->when($this->route('set') !== null, fn ($q) => $q->where('id', '<>', $this->route('set')))->latest('taken_at')->latest()->limit(50)->get();
        $old = $sets->pluck('corrects_id')->filter()->all();
        $last = $sets->first(fn (VitalSigns $s): bool => isset($s->values['weight']) && ! in_array($s->id, $old, true));
        $was = (float) ($last->values['weight'] ?? 0);

        if ($last !== null && abs((float) $new - $was) / $was > self::JUMP) {
            $v->errors()->add('weight', "On {$last->taken_at->format('j M')} it was {$was} kg. Is {$new} kg right? Look at the scale and the name, then save again.");
            $v->errors()->add('sure', 'Ask again');
        }
    }
}
