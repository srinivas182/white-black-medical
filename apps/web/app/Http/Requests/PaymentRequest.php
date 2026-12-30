<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Bills\PayWay;
use App\Prices\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

final class PaymentRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'uuid'],
            'way' => ['required', Rule::enum(PayWay::class)->except(PayWay::Online)],
            'amount' => ['bail', 'required', 'string', 'max:20', function (string $field, mixed $value, Closure $fail): void {
                try {
                    Money::parse((string) $value);
                } catch (InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['way.*' => 'Choose how the money came in.', 'amount.required' => 'Type the amount.'];
    }

    public function way(): PayWay
    {
        return PayWay::from($this->string('way')->toString());
    }

    public function cents(): int
    {
        return Money::parse($this->string('amount')->toString());
    }
}
