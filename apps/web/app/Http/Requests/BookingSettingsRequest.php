<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Identity\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

final class BookingSettingsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'open' => ['required', 'boolean'], 'phone' => ['required', 'string', 'max:30'], 'town' => ['required', 'string', 'max:80'],
            'lead_hours' => ['required', 'integer', Rule::in([0, 1, 2, 4, 24, 48])], 'days_ahead' => ['required', 'integer', Rule::in([7, 14, 30, 60, 90])], 'change_hours' => ['required', 'integer', Rule::in([0, 2, 4, 12, 24, 48])],
            'people' => ['present', 'array', 'max:200'], 'people.*' => ['uuid'], 'services' => ['present', 'array', 'max:300'], 'services.*' => ['uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['phone.*' => 'Type the phone number of your desk.', 'town.*' => 'Type the town or suburb. Patients search with it.', 'lead_hours.*' => 'Choose one.', 'days_ahead.*' => 'Choose one.', 'change_hours.*' => 'Choose one.'];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $v): void {
            try {
                $this->filled('phone') && Phone::from($this->string('phone')->toString());
            } catch (InvalidArgumentException) {
                $v->errors()->add('phone', 'Check the number. It has 10 digits, for example 011 123 4567.');
            }
        }];
    }

    /** @return array{open: bool, phone: string, town: string, lead_hours: int, days_ahead: int, change_hours: int, people: list<string>, services: list<string>} */
    public function settings(): array
    {
        return [
            'open' => $this->boolean('open'), 'phone' => $this->string('phone')->squish()->toString(), 'town' => $this->string('town')->squish()->toString(),
            'lead_hours' => $this->integer('lead_hours'), 'days_ahead' => $this->integer('days_ahead'), 'change_hours' => $this->integer('change_hours'),
            'people' => array_values(array_map(strval(...), $this->array('people'))), 'services' => array_values(array_map(strval(...), $this->array('services'))),
        ];
    }
}
