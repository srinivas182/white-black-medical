<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Country\Country;
use App\Identity\Phone;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

/** The company of a vendor, for the first time and for changes. */
final class VendorRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['company_number' => preg_replace('/\s/', '', $this->string('company_number')->toString()), 'vat_number' => preg_replace('/\s/', '', $this->string('vat_number')->toString())]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $country = $this->country();
        $name = ['required', 'string', 'max:120', 'regex:/\p{L}/u'];

        return [
            'name' => $name, 'company' => ['required', 'string', 'max:160', 'regex:/\p{L}/u'], 'company_number' => ['required', 'regex:#'.$country->companyNumber.'#'], 'vat_number' => ['nullable', "regex:/{$country->vatNumber}/"],
            'town' => ['required', 'string', 'max:80', 'regex:/\p{L}/u'],
            'phone' => ['required', 'string', 'max:30', function (string $field, mixed $value, Closure $fail) use ($country): void {
                try {
                    Phone::from((string) $value, $country->code);
                } catch (InvalidArgumentException) {
                    $fail('Check the number. It has 10 digits, for example 082 123 4567.');
                }
            }],
            ...($this->isMethod('post') ? ['person' => $name] : ['about' => ['nullable', 'string', 'max:600'], 'return_days' => ['required', 'integer', 'between:0,60']]),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $country = $this->country();

        return ['name.*' => 'Type the name that centres will see.', 'company.*' => 'Type the name as it is registered.', 'company_number.*' => $country->companyNumberHint, 'vat_number.*' => $country->vatNumberHint, 'town.*' => 'Type the town.',
            'phone.required' => 'Type the phone number of the business.', 'person.*' => 'Type your name.', 'about.*' => 'Use at most 600 letters.', 'return_days.*' => 'Type a number of days from 0 to 60.'];
    }

    public function country(): Country
    {
        return Country::of(config()->string('platform.country'));
    }

    /** @return array{name: string, company: string, company_number: string, vat_number: ?string, town: string, phone: string} */
    public function company(): array
    {
        $text = fn (string $key): string => $this->string($key)->squish()->toString();

        return ['name' => $text('name'), 'company' => $text('company'), 'company_number' => $text('company_number'), 'vat_number' => $text('vat_number') ?: null, 'town' => $text('town'), 'phone' => (string) Phone::from($text('phone'), $this->country()->code)];
    }
}
