<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Talks\TalkRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A question to another doctor. The same for website and care app. */
final class TalkRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = app(TalkRules::class);
        // One more doctor for a talk that exists: only who it is.
        $more = $this->route('talk') !== null;
        $outside = $more ? ($this->filled('person') ? 'nullable' : 'required') : 'required_unless:kind,team';

        return [
            ...($more ? [] : ['key' => ['required', 'uuid'], 'kind' => ['required', Rule::in($rules->keys('kinds'))], 'question' => ['required', 'string', 'min:10', 'max:2000'], 'urgent' => ['boolean'], 'sure' => ['boolean'], 'shows' => ['array'], 'shows.*' => [Rule::in($rules->keys('shows'))]]),
            'person' => [$more ? 'nullable' : 'required_if:kind,team', 'nullable', 'uuid'],
            'name' => [$outside, 'nullable', 'string', 'min:3', 'max:80'], 'field' => [$outside, 'nullable', 'string', 'min:2', 'max:80'], 'number' => [$outside, 'nullable', 'string', 'max:20'], 'phone' => [$outside, 'nullable', new PhoneNumber], 'known' => [$outside, 'nullable', Rule::in($rules->keys('known'))],
            'yesBy' => ['required_if:kind,named', 'nullable', Rule::in($rules->keys('yesBy'))], 'yesName' => ['required_if:kind,named', 'nullable', 'string', 'min:2', 'max:120'], 'yesHow' => ['required_if:kind,named', 'nullable', Rule::in($rules->keys('yesHow'))], 'lines' => ['nullable', 'json', 'max:60000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'kind.*' => 'Choose whom you ask.', 'question.*' => 'Write your question, with at least a few words.', 'person.*' => 'Choose a colleague.', 'name.*' => 'Type the name of the doctor.', 'field.*' => 'Type the field, for example skin or heart.', 'number.*' => 'Type the number at the council.',
            'phone.*' => 'Type the mobile phone of the doctor. The code goes there.', 'known.*' => 'Say how you know that this is a doctor.', 'yesBy.*' => 'Say who agreed.', 'yesName.*' => 'Type the name of who agreed.', 'yesHow.*' => 'Say how the person agreed.', 'lines.*' => 'Please sign again.',
        ];
    }

    /** @return array{kind: string, question: string, urgent: bool, person: ?string, outside: ?array{name: string, field: string, number: string, phone: string, known: string}, shows: list<string>, yes: ?array{by: string, name: string, how: string, lines: list<list<array{0: int, 1: int}>>}, sure: bool, key: string} */
    public function said(): array
    {
        $text = fn (string $k): string => $this->string($k)->squish()->toString();

        return [
            'kind' => $text('kind'), 'question' => $this->string('question')->trim()->toString(), 'urgent' => $this->boolean('urgent'), 'person' => $text('person') ?: null, 'outside' => $this->outside(), 'sure' => $this->boolean('sure'), 'key' => $text('key'),
            'shows' => array_values(array_filter((array) $this->input('shows', []), is_string(...))), 'yes' => $this->filled('yesBy') ? ['by' => $text('yesBy'), 'name' => $text('yesName'), 'how' => $text('yesHow'), 'lines' => Strokes::read($this->string('lines')->toString())] : null,
        ];
    }

    /** @return ?array{name: string, field: string, number: string, phone: string, known: string} */
    public function outside(): ?array
    {
        $text = fn (string $k): string => $this->string($k)->squish()->toString();

        return $this->filled('name') ? ['name' => $text('name'), 'field' => $text('field'), 'number' => $text('number'), 'phone' => $text('phone'), 'known' => $text('known')] : null;
    }
}
