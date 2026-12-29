<?php

declare(strict_types=1);

namespace App\Care;

/**
 * What can be measured, from packages/domain/vitals.json.
 *
 * @phpstan-type Measure array{key: string, title: string, short: string, unit: string, min: int|float, max: int|float, decimals: int}
 */
final class Measures
{
    /** @var array<string, Measure> */
    public readonly array $all;

    /** @var array<string, string> */
    public readonly array $awake;

    public function __construct(string $file)
    {
        /** @var array{measures: list<Measure>, awake: array<string, string>} $data */
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->all = array_column($data['measures'], null, 'key');
        $this->awake = $data['awake'];
    }

    /**
     * Reads what was typed. The limits only catch typing mistakes, they do not say what is healthy.
     *
     * @param  array<array-key, mixed>  $typed
     * @return array{values: array<string, int|float|string>, errors: array<string, string>}
     */
    public function read(array $typed): array
    {
        $values = $errors = [];

        foreach ($this->all as $key => $m) {
            $text = is_scalar($typed[$key] ?? null) ? str_replace(',', '.', trim((string) $typed[$key])) : '';

            if ($text === '') {
                continue;
            }

            if (preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $text) !== 1) {
                $errors[$key] = 'Type a number.';

                continue;
            }

            $number = round((float) $text, $m['decimals']);

            if ($number < $m['min'] || $number > $m['max']) {
                $errors[$key] = "Check this. It must be between {$m['min']} and {$m['max']}.";

                continue;
            }

            $values[$key] = $m['decimals'] === 0 ? (int) $number : $number;
        }

        if (isset($values['systolic']) !== isset($values['diastolic']) && ! isset($errors['systolic'], $errors['diastolic'])) {
            $missing = isset($values['systolic']) ? 'diastolic' : 'systolic';
            $errors[$missing] ??= 'Blood pressure has two numbers.';
        } elseif (isset($values['systolic'], $values['diastolic']) && $values['systolic'] <= $values['diastolic']) {
            $errors['systolic'] = 'The upper number must be the larger one.';
        }

        $awake = $typed['awake'] ?? '';
        is_string($awake) && isset($this->awake[$awake]) && $values['awake'] = $awake;

        if ($values !== [] && in_array($typed['pregnant'] ?? '', ['yes', 'no'], true)) {
            $values['pregnant'] = (string) $typed['pregnant'];
        }

        // Air of the room, or extra oxygen. Some scores need it.
        if ($values !== [] && in_array($typed['air'] ?? '', ['room', 'extra'], true)) {
            $values['air'] = (string) $typed['air'];
        }

        if ($values === [] && $errors === []) {
            $errors['values'] = 'Fill in at least one.';
        }

        return ['values' => $values, 'errors' => $errors];
    }
}
