<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Sharing\ShareRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a patient shares, and for how long. */
final class ShareRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(ShareRules $rules): array
    {
        return [
            'who' => ['required', 'uuid'], 'question' => ['nullable', 'uuid'], 'agreed' => ['boolean'],
            'shows' => ['required', 'array', 'min:1'], 'shows.*' => ['distinct', Rule::in(array_keys($rules->shows))],
            'hides' => ['array', 'max:50'], 'hides.*' => ['distinct', 'uuid'], 'hours' => ['required', 'integer', Rule::in(array_keys($rules->hours))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['shows.*' => 'Choose at least one thing to share.', 'hours.*' => 'Choose for how long.'];
    }

    /** @return array{string, list<string>, list<string>, int, bool, ?string} In the order of Sharing::yes() */
    public function yes(): array
    {
        /** @var array{who: string, shows: array<int, string>, hides?: array<int, string>, hours: int|string, agreed?: bool, question?: ?string} $d */
        $d = $this->validated();

        return [$d['who'], array_values($d['shows']), array_values($d['hides'] ?? []), (int) $d['hours'], (bool) ($d['agreed'] ?? false), $d['question'] ?? null];
    }
}
