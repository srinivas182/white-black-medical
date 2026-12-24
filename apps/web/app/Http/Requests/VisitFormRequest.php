<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** What the patient writes before the visit. An empty answer is an answer: nothing to tell. */
final class VisitFormRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['medicines' => ['nullable', 'string', 'max:1000'], 'allergies' => ['nullable', 'string', 'max:1000'], 'more' => ['nullable', 'string', 'max:1000']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['*' => 'Keep it under 1000 letters.'];
    }

    /** @return array{medicines: string, allergies: string, more: string} */
    public function health(): array
    {
        return ['medicines' => $this->string('medicines')->trim()->toString(), 'allergies' => $this->string('allergies')->trim()->toString(), 'more' => $this->string('more')->trim()->toString()];
    }
}
