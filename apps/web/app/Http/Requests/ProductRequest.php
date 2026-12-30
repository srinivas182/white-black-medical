<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Prices\Money;
use App\Shop\StoreRules;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

final class ProductRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(StoreRules $rules): array
    {
        return [
            'name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'brand' => ['nullable', 'string', 'max:60'], 'code' => ['nullable', 'string', 'max:40'], 'group' => ['required', Rule::in($rules->groups())],
            'about' => ['required', 'string', 'min:20', 'max:2000'], 'words' => ['nullable', 'string', 'max:200'], 'unit' => ['required', 'string', 'max:40'],
            'kind' => ['required', Rule::in(array_column($rules->kinds(), 'key'))], 'radiation' => ['boolean'], 'sterile' => ['boolean'], 'setup' => ['boolean'], 'warranty' => ['nullable', 'integer', 'between:0,240'],
            'facts' => ['array', 'max:10'], 'facts.*.title' => ['nullable', 'string', 'max:40'], 'facts.*.value' => ['nullable', 'string', 'max:120'],
            ...($this->isMethod('post') ? self::offerRules() : []),
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function offerRules(): array
    {
        return [
            'cold' => ['sometimes', 'boolean'],
            'price' => ['bail', 'required', 'string', 'max:20', function (string $field, mixed $value, Closure $fail): void {
                try {
                    Money::parse((string) $value) >= 100 || $fail('The price is at least R1.');
                } catch (InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            }],
            'stock' => ['required', Rule::in(['here', 'order'])], 'days' => ['required', 'integer', 'between:1,120'],
        ];
    }

    /** @return array<string, string> */
    public static function offerMessages(): array
    {
        return ['price.required' => 'Type the price.', 'stock.*' => 'Choose one.', 'days.*' => 'Type a number of days from 1 to 120.'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.*' => 'Type the name of the product.', 'group.*' => 'Choose where it belongs.', 'about.*' => 'Say in 20 to 2,000 letters what it is and what it is for.', 'unit.*' => 'Say what one is. For example: each, or box of 100.',
            'kind.*' => 'Choose the class. It is on the papers of the maker.', 'warranty.*' => 'Type a number of months.', 'facts.*' => 'Use at most 10 facts, and short words.', '*.max' => 'This is too long.', ...self::offerMessages()];
    }

    /** @return array<string, mixed> */
    public function words(): array
    {
        $text = fn (string $key): string => $this->string($key)->squish()->toString();
        $facts = array_map(fn (array $f): array => ['title' => trim((string) ($f['title'] ?? '')), 'value' => trim((string) ($f['value'] ?? ''))], array_values($this->array('facts')));

        return [
            'name' => $text('name'), 'brand' => $text('brand'), 'code' => $text('code'), 'group' => $text('group'), 'about' => $this->string('about')->trim()->toString(), 'words' => $text('words'), 'unit' => $text('unit'), 'kind' => $text('kind'),
            'radiation' => $this->boolean('radiation'), 'sterile' => $this->boolean('sterile'), 'setup' => $this->boolean('setup'), 'warranty' => $this->integer('warranty'),
            'facts' => array_values(array_filter($facts, fn (array $f): bool => $f['title'] !== '' && $f['value'] !== '')),
        ];
    }

    /** @return array{price_cents: int, stock: string, days: int} */
    public function offer(): array
    {
        return ['price_cents' => Money::parse($this->string('price')->toString()), 'stock' => $this->string('stock')->toString(), 'days' => $this->integer('days')];
    }
}
