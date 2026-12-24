<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Centres\Centre;
use App\Identity\Phone;
use App\Patients\PatientDetails;
use App\Patients\SouthAfricanId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

/** The same checks for the website and the care app. */
final class PatientRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:80', 'regex:/\p{L}/u'],
            'last_name' => ['required', 'string', 'max:80', 'regex:/\p{L}/u'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'sex' => ['required', Rule::in(['female', 'male', 'other'])],
            'id_kind' => ['required', Rule::in(['za', 'passport', 'none'])],
            'id_number' => ['nullable', 'required_unless:id_kind,none', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'payer' => ['required', Rule::in(['cash', 'medical_aid'])],
            'scheme' => ['nullable', 'required_if:payer,medical_aid', 'string', 'max:80'],
            'plan' => ['nullable', 'string', 'max:80'],
            'member' => ['nullable', 'required_if:payer,medical_aid', 'string', 'max:40'],
            'dependant' => ['nullable', 'string', 'max:5'],
            'messages' => ['nullable', Rule::in(['yes', 'no'])],
            'seconds' => ['nullable', 'integer'],
            'not_same' => ['sometimes', 'array', 'max:200'],
            'not_same.*' => ['uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'first_name.*' => 'Type the first name.', 'last_name.*' => 'Type the last name.',
            'birth_date.*' => 'Check the birth date. It must exist and cannot be in the future.',
            'sex.*' => 'Choose one.', 'id_kind.*' => 'Choose the kind of ID.', 'id_number.*' => 'Type the number, or choose "No ID now".',
            'scheme.*' => 'Type the name of the medical aid.', 'member.*' => 'Type the member number from the card.', 'payer.*' => 'Choose who pays.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $v): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            if ($this->string('id_kind')->toString() === 'za') {
                $id = SouthAfricanId::clean($this->string('id_number')->toString());

                if (! SouthAfricanId::isValid($id)) {
                    $v->errors()->add('id_number', 'This ID number has a typing mistake. Check all 13 numbers.');
                } elseif (! SouthAfricanId::matchesBirthDate($id, $this->string('birth_date')->toString())) {
                    $v->errors()->add('birth_date', 'The birth date does not fit the ID number. Check both.');
                }
            }

            if ($this->filled('phone') && $this->phone() === null) {
                $v->errors()->add('phone', 'Check the number. It has 10 digits, for example 082 123 4567.');
            }
        }];
    }

    public function details(): PatientDetails
    {
        $kind = $this->string('id_kind')->toString();
        $clean = mb_strtoupper(SouthAfricanId::clean($this->string('id_number')->toString()));
        $aid = $this->string('payer')->toString() === 'medical_aid';

        return new PatientDetails(
            firstName: $this->string('first_name')->squish()->toString(),
            lastName: $this->string('last_name')->squish()->toString(),
            birthDate: $this->string('birth_date')->toString(),
            sex: $this->string('sex')->toString(),
            idKind: $kind,
            idNumber: $kind === 'none' ? null : $clean,
            phone: $this->phone(),
            messages: $this->filled('messages') ? $this->string('messages')->toString() : null,
            payer: $aid ? 'medical_aid' : 'cash',
            medicalAid: $aid ? ['scheme' => $this->string('scheme')->squish()->toString(), 'plan' => $this->string('plan')->squish()->toString(), 'member' => $this->string('member')->squish()->toString(), 'dependant' => $this->string('dependant')->squish()->toString()] : null,
        );
    }

    /** @return list<string> */
    public function notSame(): array
    {
        return array_values(array_map(strval(...), $this->array('not_same')));
    }

    public function seconds(): ?int
    {
        return $this->filled('seconds') ? $this->integer('seconds') : null;
    }

    private function phone(): ?string
    {
        $centre = $this->attributes->get(Centre::class);

        try {
            return $this->filled('phone') ? (string) Phone::from($this->string('phone')->toString(), $centre instanceof Centre ? $centre->country : 'ZA') : null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
