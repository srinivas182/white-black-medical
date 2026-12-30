<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Prices\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

final class RefundRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:200'],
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
        return ['reason.*' => 'Type the reason.', 'amount.required' => 'Type the amount.'];
    }

    public function cents(): int
    {
        return Money::parse($this->string('amount')->toString());
    }
}
