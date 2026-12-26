<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Centres\Centre;
use App\Identity\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Something that a desk did without internet. These rules are only added to: an old page can send days later.
 *
 * @phpstan-import-type Said from \App\Desk\DeskSync
 */
final class DeskTapRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $new = in_array($this->input('kind'), ['walkin', 'wish'], true) || ($this->input('kind') === 'cash' && ! $this->filled('on'));

        return [
            'person_id' => ['required', 'uuid'], 'key' => ['required', 'uuid'], 'at' => ['required', 'date'],
            'kind' => ['required', Rule::in(['arrive', 'inside', 'done', 'gone', 'walkin', 'cash', 'wish'])],
            'on' => [Rule::requiredIf(in_array($this->input('kind'), ['arrive', 'inside', 'done', 'gone'], true)), 'nullable', 'uuid'],
            'who' => [Rule::requiredIf($new), 'nullable', 'array'], 'who.first' => ['required_with:who', 'string', 'max:80', 'regex:/\p{L}/u'], 'who.last' => ['required_with:who', 'string', 'max:80', 'regex:/\p{L}/u'],
            'who.birth' => ['required_with:who', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'], 'who.sex' => ['required_with:who', Rule::in(['female', 'male', 'other'])], 'who.phone' => ['nullable', 'string', 'max:30'], 'who.file' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'same' => ['nullable', 'uuid'], 'not_same' => ['sometimes', 'array', 'max:200'], 'not_same.*' => ['uuid'],
            'service' => ['nullable', 'required_if:kind,walkin,wish', 'uuid'], 'person' => ['nullable', 'uuid'], 'urgency' => ['nullable', Rule::in(['now', 'soon', 'normal'])], 'because' => ['nullable', 'string', 'max:200'],
            'doctor' => ['nullable', 'uuid'], 'lines' => ['nullable', 'required_if:kind,cash', 'array', 'max:40'], 'lines.*.service' => ['required', 'uuid', 'distinct'], 'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'expected' => ['nullable', 'required_if:kind,cash', 'integer', 'min:1', 'max:100000000'], 'paper' => ['nullable', 'string', 'max:30'],
            'part' => ['nullable', Rule::in(['any', 'morning', 'afternoon'])], 'until' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['who.*' => 'Something in the name or birth date is not right. Write this person down by hand.', '*' => 'This did not arrive as it should. Write it down by hand.'];
    }

    /** @return Said */
    public function said(): array
    {
        $text = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->squish()->toString() : null;

        return [
            'key' => $this->string('key')->toString(), 'kind' => $this->string('kind')->toString(), 'at' => $this->string('at')->toString(), 'on' => $text('on'),
            'who' => $this->filled('who') ? ['first' => (string) $text('who.first'), 'last' => (string) $text('who.last'), 'birth' => (string) $text('who.birth'), 'sex' => (string) $text('who.sex'), 'phone' => $this->phone(), 'file' => $this->filled('who.file') ? $this->integer('who.file') : null] : null,
            'same' => $text('same'), 'notSame' => array_values(array_map(strval(...), $this->array('not_same'))),
            'service' => $text('service'), 'person' => $text('person'), 'urgency' => $text('urgency') ?? 'normal', 'because' => $text('because') ?? '', 'doctor' => $text('doctor'),
            'lines' => array_values(array_map(fn (array $l): array => ['service' => (string) $l['service'], 'quantity' => (int) $l['quantity']], $this->array('lines'))), 'expected' => $this->integer('expected'), 'paper' => $text('paper') ?? '', 'part' => $text('part') ?? 'any', 'until' => $text('until'),
        ];
    }

    /** A number with a mistake does not stop the arrival of a person. */
    private function phone(): ?string
    {
        $centre = $this->attributes->get(Centre::class);

        try {
            return $this->filled('who.phone') ? (string) Phone::from($this->string('who.phone')->toString(), $centre instanceof Centre ? $centre->country : 'ZA') : null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
