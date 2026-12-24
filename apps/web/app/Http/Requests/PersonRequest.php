<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Identity\Family;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PersonRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'relation' => ['required', Rule::in(Family::RELATIONS)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'first_name.*' => 'Type the first name.',
            'last_name.*' => 'Type the last name.',
            'birth_date.*' => 'Check the birth date. It must exist and cannot be in the future.',
            'relation.*' => 'Choose who this is.',
        ];
    }

    /** @return array{first_name: string, last_name: string, birth_date: string, relation: string} */
    public function person(): array
    {
        return [
            'first_name' => $this->string('first_name')->toString(),
            'last_name' => $this->string('last_name')->toString(),
            'birth_date' => $this->string('birth_date')->toString(),
            'relation' => $this->string('relation')->toString(),
        ];
    }
}
