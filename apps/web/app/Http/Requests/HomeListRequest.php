<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Identity\Phone;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

final class HomeListRequest extends FormRequest
{
    public const array TIMES = ['morning', 'noon', 'evening', 'night'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $phone = function (string $field, mixed $value, Closure $fail): void {
            try {
                Phone::from((string) $value, config()->string('platform.country'));
            } catch (InvalidArgumentException) {
                $fail('Check the number. It has 10 digits, for example 082 123 4567.');
            }
        };
        $new = $this->isMethod('post') ? 'required' : 'nullable';

        return [
            'person' => [$new, 'uuid'], 'name' => [$new, 'string', 'max:80', 'regex:/\p{L}/u'], 'phone' => [$new, 'string', 'max:30', $phone], 'call_name' => [$new, 'string', 'max:80', 'regex:/\p{L}/u'], 'call_phone' => [$new, 'string', 'max:30', $phone],
            'until' => ['required', 'date_format:Y-m-d'], 'asked' => ['boolean'], 'tasks' => ['required', 'array', 'max:20'], 'tasks.*.what' => ['required', 'string', 'max:160'], 'tasks.*.medicine' => ['boolean'],
            'tasks.*.times' => ['required', 'array', 'min:1'], 'tasks.*.times.*' => [Rule::in(self::TIMES)], 'tasks.*.days' => ['array'], 'tasks.*.days.*' => ['integer', 'between:1,7'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'person.*' => 'Choose who gets help.', 'name.*' => 'Type the name of who helps.', 'phone.required' => 'Type the phone number of who helps.', 'call_name.*' => 'Type whom to call.', 'call_phone.required' => 'Type a number that somebody answers.', 'until.*' => 'Choose the last day.',
            'tasks.required' => 'Write down at least one thing to do.', 'tasks.max' => 'Twenty things are the most.', 'tasks.*.what.*' => 'Say what to do, in at most 160 letters.', 'tasks.*.times.*' => 'Choose when.',
        ];
    }

    /** @return array{name: string, phone: string} */
    public function helper(): array
    {
        return ['name' => $this->string('name')->squish()->toString(), 'phone' => $this->string('phone')->toString()];
    }

    /** @return array{name: string, phone: string} Whom to call when something is wrong */
    public function whom(): array
    {
        return ['name' => $this->string('call_name')->squish()->toString(), 'phone' => (string) Phone::from($this->string('call_phone')->toString(), config()->string('platform.country'))];
    }

    public function until(): string
    {
        return $this->string('until')->toString();
    }

    /** @return list<array{what: string, medicine: bool, times: list<string>, days: list<int>}> */
    public function tasks(): array
    {
        return array_values(array_map(function (array $t): array {
            $days = array_values(array_unique(array_map(intval(...), $t['days'] ?? [])));
            sort($days);

            return ['what' => str((string) $t['what'])->squish()->toString(), 'medicine' => (bool) ($t['medicine'] ?? false), 'times' => array_values(array_intersect(self::TIMES, $t['times'])), 'days' => count($days) === 7 ? [] : $days];
        }, $this->array('tasks')));
    }
}
