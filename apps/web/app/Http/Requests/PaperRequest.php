<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Passport\Paper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

final class PaperRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'who' => ['required', 'uuid'], 'kind' => ['required', Rule::in(Paper::KINDS)], 'title' => ['required', 'string', 'max:80'],
            'day' => ['required', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:'.self::latest()], 'picture' => ['required', 'file', 'max:6144'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['title.*' => 'Give it a short name, for example "Blood test".', 'day.*' => 'Choose the day on the paper. It cannot be in the future.', 'kind.*' => 'Choose one.', 'picture.required' => 'Take or choose a photo first.', 'picture.*' => 'This photo is too large. Take it again a bit smaller.', 'who.*' => 'Choose the person again.'];
    }

    public function picture(): string
    {
        $file = $this->file('picture');

        return $file instanceof UploadedFile ? (string) $file->getContent() : '';
    }

    /** Today where the day begins first: the phone of the person may already be a day further than our server. */
    private static function latest(): string
    {
        return now('Pacific/Kiritimati')->toDateString();
    }
}
