<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Prices\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

/** An amount of cash for a drawer: the change at the start, or money added or taken out with a reason. */
final class AmountRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $moving = $this->route('drawer') !== null;

        return [
            'amount' => ['bail', 'required', 'string', 'max:20', function (string $field, mixed $value, Closure $fail): void {
                try {
                    Money::parse((string) $value);
                } catch (InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            }],
            ...($moving ? ['key' => ['required', 'uuid'], 'out' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:200']] : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['amount.*' => 'Type the amount. Type 0 when the drawer is empty.', 'out.*' => 'Choose added or taken out.', 'reason.*' => 'Type what it is for.'];
    }

    public function cents(): int
    {
        $cents = Money::parse($this->string('amount')->toString());

        return $this->boolean('out') ? -$cents : $cents;
    }
}
