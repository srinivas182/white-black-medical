<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Notes\NoteRules;
use Illuminate\Foundation\Http\FormRequest;

/** The parts of a note, for a draft, for signing and for a correction. */
final class NoteRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(NoteRules $rules): array
    {
        return [
            'body' => ['present', 'array:'.implode(',', array_keys($rules->titles))], 'body.*' => ['nullable', 'string', "max:{$rules->longest}"],
            'closed' => ['boolean'], 'open' => ['boolean'], 'day' => ['nullable', 'date_format:Y-m-d'], 'late' => ['nullable', 'string', 'max:300'], 'why' => ['nullable', 'string', 'max:300'], 'key' => ['nullable', 'uuid'],
            // A draft of the computer that went into it, and the doctor who has to sign too.
            'help' => ['nullable', 'uuid'], 'doctor' => ['nullable', 'uuid'], 'question' => ['nullable', 'string', 'max:500'], 'urgent' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['body.*.max' => 'This part is too long. Write the rest in the next one.', 'day.*' => 'Choose the day of care.'];
    }

    /** @return array<string, string> Only the parts with words */
    public function body(): array
    {
        /** @var array<string, ?string> $body */
        $body = $this->validated('body');

        return array_filter(array_map(fn (?string $words): string => trim((string) $words), $body), fn (string $words): bool => $words !== '');
    }
}
