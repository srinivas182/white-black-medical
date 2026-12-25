<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Identity\Phone;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

/** Why somebody wants to buy, and where it goes. */
final class BuyRequestForm extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'why' => ['nullable', 'string', 'max:300'], 'address' => ['required', 'string', 'min:8', 'max:300'], 'person' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'note' => ['nullable', 'string', 'max:200'],
            'phone' => ['required', 'string', 'max:30', function (string $field, mixed $value, Closure $fail): void {
                try {
                    Phone::from((string) $value, config()->string('platform.country'));
                } catch (InvalidArgumentException) {
                    $fail('Check the number. It has 10 digits, for example 082 123 4567.');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['why.*' => 'Use at most 300 letters.', 'address.*' => 'Type the street, the number and the town.', 'person.*' => 'Type who takes it in.', 'note.*' => 'Use at most 200 letters.', 'phone.required' => 'Type a phone number for the driver.'];
    }

    public function why(): string
    {
        return $this->string('why')->squish()->toString();
    }

    /** @return array{address: string, person: string, phone: string, note: string} */
    public function delivery(): array
    {
        return ['address' => $this->string('address')->trim()->toString(), 'person' => $this->string('person')->squish()->toString(), 'phone' => (string) Phone::from($this->string('phone')->toString(), config()->string('platform.country')), 'note' => $this->string('note')->squish()->toString()];
    }
}
