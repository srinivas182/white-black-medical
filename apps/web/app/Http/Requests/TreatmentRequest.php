<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class TreatmentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'uuid'], 'service' => ['nullable', 'uuid'], 'what' => ['required_without:service', 'nullable', 'string', 'max:300'],
            'items' => ['nullable', 'array', 'max:10'], 'items.*.name' => ['nullable', 'string', 'max:80'], 'items.*.count' => ['nullable', 'integer', 'min:1', 'max:999'], 'items.*.batch' => ['nullable', 'string', 'max:40'], 'items.*.stock' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['what.required_without' => 'Choose what was done, or type it.', 'what.*' => 'Use at most 300 letters.', 'items.*.count.*' => 'Type how many, from 1 to 999.', 'items.*.name.*' => 'Use at most 80 letters.', 'items.*.batch.*' => 'Use at most 40 letters.'];
    }

    public function service(): ?string
    {
        return $this->string('service')->toString() ?: null;
    }

    /** @return list<array{name: string, count: int, batch: string}> */
    public function items(): array
    {
        $items = [];

        foreach ($this->array('items') as $item) {
            $name = is_array($item) ? Str::squish((string) ($item['name'] ?? '')) : '';
            // What came from the shelf is written down by the shelf.
            $name === '' || ($item['stock'] ?? '') !== '' || $items[] = ['name' => $name, 'count' => (int) ($item['count'] ?? 1) ?: 1, 'batch' => Str::squish((string) ($item['batch'] ?? ''))];
        }

        return $items;
    }

    /** @return list<array{stock: string, count: int}> Taken from the shelf */
    public function used(): array
    {
        $used = [];

        foreach ($this->array('items') as $item) {
            is_array($item) && ($item['stock'] ?? '') !== '' && $used[] = ['stock' => (string) $item['stock'], 'count' => (int) ($item['count'] ?? 1) ?: 1];
        }

        return $used;
    }
}
