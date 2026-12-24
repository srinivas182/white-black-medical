<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ConsentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['person' => ['required', 'uuid'], 'purpose' => ['required', 'string', 'max:40'], 'answer' => ['required', 'boolean'], 'asked' => ['sometimes', 'boolean']];
    }

    public function person(): string
    {
        return $this->string('person')->toString();
    }

    public function purpose(): string
    {
        return $this->string('purpose')->toString();
    }

    public function yes(): bool
    {
        return $this->boolean('answer');
    }

    public function asked(): bool
    {
        return $this->boolean('asked');
    }
}
