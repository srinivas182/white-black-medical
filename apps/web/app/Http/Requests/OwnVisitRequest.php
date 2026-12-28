<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Country\Country;
use App\Country\IdNumbers;
use App\Diary\BookingWish;
use App\Identity\Account;
use App\Identity\Person;
use App\Patients\PatientDetails;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A visit that the patient books or moves. Name, birth date and phone come from the account, never from the form. */
final class OwnVisitRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $new = $this->isMethod('post') ? 'required' : 'nullable';
        // The doctor is available now: no day and no time.
        $when = $this->isMethod('post') && $this->boolean('now') ? 'nullable' : 'required';

        return [
            'key' => [$new, 'uuid'], 'who' => [$new, 'uuid'], 'service' => [$new, 'uuid'], 'staff' => ['required', 'uuid'], 'day' => [$when, 'date_format:Y-m-d'], 'time' => [$when, 'date_format:H:i'], 'now' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:300'],
            // Only the first time at a centre.
            'sex' => ['nullable', 'required_with:payer,id_kind', Rule::in(['female', 'male', 'other'])],
            'id_kind' => ['nullable', 'required_with:payer', Rule::in($kinds = IdNumbers::kinds(Country::here()))],
            'id_number' => ['nullable', 'required_if:id_kind,'.implode(',', array_diff($kinds, ['none'])), 'string', 'max:30'],
            'payer' => ['nullable', 'required_with:sex,id_kind', Rule::in(['cash', 'medical_aid'])],
            'scheme' => ['nullable', 'required_if:payer,medical_aid', 'string', 'max:80'], 'member' => ['nullable', 'required_if:payer,medical_aid', 'string', 'max:40'],
            'messages' => ['nullable', Rule::in(['yes', 'no'])],
            'plan' => ['nullable', 'string', 'max:80'], 'dependant' => ['nullable', 'string', 'max:5'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'who.*' => 'Choose who the visit is for.', 'service.*' => 'Choose what the visit is for.', 'staff.*' => 'Choose a time.', 'day.*' => 'Choose a day.', 'time.*' => 'Choose a time.', 'reason.*' => 'Keep it under 300 letters.',
            'sex.*' => 'Choose one.', 'id_kind.*' => 'Choose the kind of ID.', 'id_number.*' => 'Type the number, or choose "No ID now".', 'payer.*' => 'Choose who pays.', 'scheme.*' => 'Type the name of the medical aid.', 'member.*' => 'Type the member number from the card.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $v): void {
            $person = $v->errors()->isEmpty() && ! in_array($this->string('id_kind')->toString(), ['', 'none', 'passport'], true) ? $this->whom() : null;

            if ($person === null) {
                return;
            }

            [$kind, $id] = [$this->string('id_kind')->toString(), $this->string('id_number')->toString()];
            $mistake = IdNumbers::mistake(Country::here(), $kind, $id);

            if ($mistake !== null) {
                $v->errors()->add('id_number', $mistake);
            } elseif (! IdNumbers::fitsBirthDate($kind, $id, $person->birth_date)) {
                $v->errors()->add('id_number', "This ID number does not fit the birth date of {$person->first_name}.");
            }
        }];
    }

    public function wish(): BookingWish
    {
        return new BookingWish($this->string('service')->toString(), $this->string('staff')->toString(), $this->string('day')->toString(), $this->string('time')->toString(), null, $this->string('reason')->squish()->toString());
    }

    public function details(): ?PatientDetails
    {
        $person = $this->filled('payer') ? $this->whom() : null;

        if ($person === null) {
            return null;
        }

        $kind = $this->string('id_kind')->toString();
        $aid = $this->string('payer')->toString() === 'medical_aid';

        return new PatientDetails(
            firstName: $person->first_name, lastName: $person->last_name, birthDate: $person->birth_date, sex: $this->string('sex')->toString(),
            idKind: $kind, idNumber: $kind === 'none' ? null : mb_strtoupper(IdNumbers::clean($this->string('id_number')->toString())), phone: $this->owner()->phone, payer: $aid ? 'medical_aid' : 'cash', messages: $this->filled('messages') ? $this->string('messages')->toString() : null,
            medicalAid: $aid ? ['scheme' => $this->string('scheme')->squish()->toString(), 'plan' => $this->string('plan')->squish()->toString(), 'member' => $this->string('member')->squish()->toString(), 'dependant' => $this->string('dependant')->squish()->toString()] : null,
        );
    }

    private function owner(): Account
    {
        $account = $this->user();

        return $account instanceof Account ? $account : abort(401);
    }

    private function whom(): ?Person
    {
        return $this->owner()->people()->whereKey($this->string('who')->toString())->first();
    }
}
