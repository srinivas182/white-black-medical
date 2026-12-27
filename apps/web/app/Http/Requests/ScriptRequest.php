<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Repeats\RepeatRules;
use App\Scripts\ScriptRules;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A prescription as the doctor typed it, for checking and for signing. */
final class ScriptRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(ScriptRules $rules, RepeatRules $repeats): array
    {
        $signs = ! $this->routeIs('*scripts.check');

        return [
            'items' => ['required', 'array', 'list', 'min:1', "max:{$rules->number('mostItems')}"],
            'items.*.name' => ['required', 'string', 'min:2', 'max:80'], 'items.*.strength' => ['nullable', Rule::requiredIf($signs), 'string', 'max:40'],
            'items.*.form' => ['nullable', Rule::requiredIf($signs), Rule::in($rules->keys('forms'))], 'items.*.quantity' => ['nullable', Rule::requiredIf($signs), 'integer', 'min:1', 'max:9999'],
            'items.*.how' => ['nullable', Rule::requiredIf($signs), 'string', 'min:3', 'max:200'], 'items.*.schedule' => ['nullable', Rule::requiredIf($signs), Rule::in($rules->keys('schedules'))],
            'items.*.repeats' => ['nullable', 'integer', 'min:0', "max:{$rules->number('mostRepeats')}", function (string $field, mixed $value, Closure $fail) use ($rules): void {
                $schedule = $this->input(str_replace('.repeats', '.schedule', $field));
                is_string($schedule) && in_array($schedule, $rules->keys('schedules'), true) && (int) $value > $rules->repeats($schedule) && $fail('A Schedule 6 medicine cannot be repeated. Write a new prescription each time.');
            }],
            // Schedule 5 is only repeated when the times and the days between them are written: section 22A(6)(g).
            'items.*.every' => ['nullable', 'integer', "between:{$repeats->number('leastEvery')},{$repeats->number('mostEvery')}", function (string $field, mixed $value, Closure $fail) use ($rules): void {
                $item = (array) $this->input(substr($field, 0, -6));
                $schedule = (string) ($item['schedule'] ?? '');
                in_array($schedule, $rules->keys('schedules'), true) && (int) ($item['repeats'] ?? 0) * (int) $value > $rules->days($schedule) && $fail('All repeats together take longer than the law allows. Choose fewer.');
            }],
            'items.*' => ['array', function (string $field, mixed $item, Closure $fail) use ($signs): void {
                $signs && is_array($item) && ($item['schedule'] ?? '') === '5' && (int) ($item['repeats'] ?? 0) > 0 && (int) ($item['every'] ?? 0) === 0 && $this->validator->errors()->add("{$field}.every", 'For Schedule 5 the law wants the days between two times.');
            }],
            'allergies' => [Rule::requiredIf($signs), 'nullable', 'string', 'min:2', 'max:500'], 'takes' => ['nullable', 'string', 'max:500'],
            ...($signs ? [
                'address' => ['required', 'string', 'min:5', 'max:200'], 'way' => ['required', Rule::in(['paper', 'service'])], 'pin' => ['nullable', 'required_if:way,service', 'string', 'max:40'],
                'reasons' => ['nullable', 'array', 'max:40'], 'reasons.*' => ['nullable', 'string', 'max:200'], 'key' => ['required', 'uuid'], 'ask' => ['nullable', 'uuid'],
            ] : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Add a medicine.', 'items.*.name.*' => 'Type the name on the box.', 'items.*.strength.*' => 'Type the strength, for example 500 mg.', 'items.*.form.*' => 'Choose what it is.',
            'items.*.quantity.*' => 'Type how many, as a whole number.', 'items.*.how.*' => 'Write how to take it.', 'items.*.schedule.*' => 'Choose the schedule. It stands on the box as S1 to S6.',
            'items.*.repeats.*' => 'Choose how often it may be repeated.', 'items.*.every.*' => 'Type the days between two times, for example 28.', 'ask.*' => 'Open the question of the patient again.',
            'allergies.*' => 'Ask about allergies, and write what you heard.', 'address.*' => 'Type the address of the patient. The law asks for it.', 'way.*' => 'Choose how you sign.', 'pin.*' => 'Type your PIN of the signature service.',
        ];
    }

    /** @return list<array{name: string, strength: string, form: string, quantity: int, how: string, schedule: string, repeats: int, every: ?int}> */
    public function items(): array
    {
        return array_values(array_map(fn (array $i): array => [
            'name' => str((string) $i['name'])->squish()->toString(), 'strength' => str((string) ($i['strength'] ?? ''))->squish()->toString(), 'form' => (string) ($i['form'] ?? ''), 'quantity' => (int) ($i['quantity'] ?? 0),
            'how' => str((string) ($i['how'] ?? ''))->squish()->toString(), 'schedule' => (string) ($i['schedule'] ?? ''), 'repeats' => (int) ($i['repeats'] ?? 0), 'every' => empty($i['every']) ? null : (int) $i['every'],
        ], (array) $this->validated('items')));
    }

    /** @return array{items: list<array{name: string, strength: string, form: string, quantity: int, how: string, schedule: string, repeats: int, every: ?int}>, allergies: string, takes: string, address: string, way: string, pin: string, reasons: array<string, string>, key: string} */
    public function script(): array
    {
        return [
            'items' => $this->items(), 'allergies' => $this->string('allergies')->squish()->toString(), 'takes' => $this->string('takes')->squish()->toString(), 'address' => $this->string('address')->squish()->toString(),
            'way' => $this->string('way')->toString(), 'pin' => $this->string('pin')->toString(), 'reasons' => array_map(strval(...), (array) $this->validated('reasons', [])), 'key' => $this->string('key')->toString(),
        ];
    }
}
