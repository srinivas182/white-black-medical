<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** One message or photo in an online visit, from both sides. */
final class RoomLineRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['words' => ['nullable', 'string', 'max:2000'], 'picture' => ['nullable', 'file', 'max:6144'], 'key' => ['required', 'uuid']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['words.*' => 'This is too long. Send it in two parts.', 'picture.*' => 'This photo is too large. Take it again a bit smaller.', 'key.*' => 'Load the page again.'];
    }

    public function words(): string
    {
        return trim($this->string('words')->toString());
    }

    public function picture(): ?string
    {
        $file = $this->file('picture');

        return $file instanceof UploadedFile ? (string) $file->getContent() : null;
    }
}
