<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** What belongs to a step of a visit. The same for website and care app. */
final class WayStepRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'uuid'], 'answer' => ['nullable', 'string', 'max:20'], 'words' => ['nullable', 'string', 'max:500'], 'witness' => ['nullable', 'string', 'max:120'], 'picture' => ['nullable', 'file', 'max:12288'],
            'signer' => ['nullable', 'string', 'max:120', 'required_with:lines'], 'as' => ['nullable', 'in:patient,parent,carer', 'required_with:lines'], 'lines' => ['nullable', 'json', 'max:60000'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'], 'long' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'], 'within' => ['nullable', 'integer', 'between:0,100000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['words.*' => 'Use at most 500 letters.', 'witness.*' => 'Type the name of who has seen it.', 'picture.*' => 'Take the photo again, at most 12 MB.', 'signer.*' => 'Type the name of who signs.', 'as.*' => 'Say who signs.', 'lines.*' => 'Please sign again.'];
    }

    /** @return array{key: string, answer: ?string, words: string, signature: ?array{name: string, as: string, lines: list<list<array{0: int, 1: int}>>}, picture: ?string, witness: string, spot: ?array{lat: float, long: float, within: int}} */
    public function said(): array
    {
        $file = $this->file('picture');
        $lines = $this->lines();

        return [
            'key' => $this->string('key')->toString(), 'answer' => $this->string('answer')->toString() ?: null, 'words' => $this->string('words')->trim()->toString(), 'witness' => $this->string('witness')->trim()->toString(),
            'signature' => $lines === [] ? null : ['name' => $this->string('signer')->trim()->toString(), 'as' => $this->string('as')->toString(), 'lines' => $lines],
            'picture' => $file instanceof UploadedFile ? (string) $file->get() : null,
            'spot' => $this->filled(['lat', 'long']) ? ['lat' => round($this->float('lat'), 5), 'long' => round($this->float('long'), 5), 'within' => $this->integer('within')] : null,
        ];
    }

    /** @return list<list<array{0: int, 1: int}>> Points on a paper of 600 by 200. Anything else is left out */
    private function lines(): array
    {
        $raw = json_decode($this->string('lines')->toString() ?: '[]', true);
        $lines = [];

        foreach (array_slice(is_array($raw) ? $raw : [], 0, 60) as $line) {
            $points = [];

            foreach (array_slice(is_array($line) ? $line : [], 0, 600) as $p) {
                is_array($p) && is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null) && $points[] = [max(0, min(600, (int) $p[0])), max(0, min(200, (int) $p[1]))];
            }

            $points === [] || $lines[] = $points;
        }

        return $lines;
    }
}
