<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Messages\OwnTexts;
use Illuminate\Foundation\Http\FormRequest;

final class LookRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['name', 'message_name'] as $key) {
            is_string($this->input($key)) && $this->merge([$key => OwnTexts::clean($this->string($key)->toString()) ?: null]);
        }

        is_string($this->input('colour')) && $this->merge(['colour' => strtolower($this->string('colour')->toString()) ?: null]);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        // A name with { } could be read as a blank in a message.
        return ['name' => ['nullable', 'string', 'min:2', 'max:60', 'not_regex:/[{}<>]/'], 'message_name' => ['nullable', 'string', 'min:2', 'max:30', 'not_regex:/[{}<>]/'], 'colour' => ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.*' => 'Use 2 to 60 letters, without { } < >.', 'message_name.*' => 'Use 2 to 30 letters, without { } < >.', 'colour.*' => 'Type a colour like #0b7450.'];
    }

    public function text(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) ? $value : null;
    }
}
