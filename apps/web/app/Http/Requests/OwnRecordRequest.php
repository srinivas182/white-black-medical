<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class OwnRecordRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'who' => ['required', 'uuid'], 'kind' => ['required', Rule::in(['medicine', 'allergy'])], 'name' => ['required', 'string', 'max:80'], 'how' => ['nullable', 'string', 'max:120'],
            'since' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:'.self::latest()], 'from' => ['nullable', 'string', 'max:80'], 'what' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.required' => $this->input('kind') === 'allergy' ? 'Type what you must not get.' : 'Type the name of the medicine. It stands on the box.', 'since.*' => 'Choose a day that is not in the future.', '*.max' => 'This is too long. Use fewer words.', 'who.*' => 'Choose the person again.'];
    }

    /** @return array{name: string, how?: string, since?: string, from?: string, what?: string} */
    public function details(): array
    {
        $keys = $this->string('kind')->toString() === 'allergy' ? ['what'] : ['how', 'since', 'from'];
        $details = ['name' => Str::squish($this->string('name')->toString())];

        foreach ($keys as $key) {
            $details[$key] = Str::squish($this->string($key)->toString());
        }

        return $details;
    }

    /** Today where the day begins first: the phone of the person may already be a day further than our server. */
    private static function latest(): string
    {
        return now('Pacific/Kiritimati')->toDateString();
    }
}
