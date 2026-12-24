<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Queue\Urgency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Somebody without an appointment, or a new answer to "can this person wait?". */
final class WalkInRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $new = $this->has('key') ? 'required' : 'nullable';

        return [
            'key' => ['nullable', 'uuid'], 'service' => [$new, 'uuid'], 'person' => ['nullable', 'uuid'],
            'urgency' => ['required', Rule::in(['now', 'soon', 'normal'])], 'because' => ['nullable', 'required_unless:urgency,normal', 'string', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['service.*' => 'Choose what the visit is for.', 'person.*' => 'Choose a person from the list.', 'urgency.*' => 'Choose one.', 'because.*' => 'Type in a few words why this person cannot wait.'];
    }

    public function urgency(): Urgency
    {
        return Urgency::named($this->string('urgency')->toString());
    }

    public function because(): string
    {
        return $this->string('because')->squish()->toString();
    }

    public function person(): ?string
    {
        return $this->filled('person') ? $this->string('person')->toString() : null;
    }
}
