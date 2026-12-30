<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Prices\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** A deposit, other cash in or out, or a count of the safe. */
final class SafeRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'what' => ['required', Rule::in(['bank', 'out', 'in', 'count'])], 'key' => ['required', 'uuid'],
            'amount' => ['bail', 'required', 'string', 'max:20', function (string $field, mixed $value, Closure $fail): void {
                try {
                    Money::parse((string) $value);
                } catch (InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            }],
            // Without a reason a count still says how much it differs.
            'note' => ['nullable', 'required_unless:what,count', 'string', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['amount.*' => 'Type the amount.', 'note.*' => $this->string('what')->toString() === 'bank' ? 'Type the number on the deposit slip.' : 'Type what it is for.', 'what.*' => 'Choose one.'];
    }

    public function cents(): int
    {
        return Money::parse($this->string('amount')->toString());
    }

    public function note(): string
    {
        return $this->string('note')->squish()->toString();
    }
}
