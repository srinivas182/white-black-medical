<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Country\Country;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** How many of each note and coin lie in the drawer. */
final class CountRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'uuid'],
            // An empty drawer is sent as an empty list.
            'pieces' => ['present', 'array', function (string $field, mixed $value, Closure $fail): void {
                if (is_array($value) && array_diff(array_map(intval(...), array_keys($value)), Country::of(config()->string('platform.country'))->cash) !== []) {
                    $fail('This note or coin is not known.');
                }
            }],
            'pieces.*' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['pieces.*.*' => 'Type how many there are, as a whole number.'];
    }

    /** @return array<int, int> */
    public function pieces(): array
    {
        return array_map(intval(...), $this->array('pieces'));
    }
}
